<?php
declare(strict_types=1);
ini_set('display_errors','0');
require dirname(__DIR__).'/risepath-cms-core.php';
require dirname(__DIR__).'/risepath-team.php';
header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'self'; style-src 'self' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$studio=($_GET['view']??'')==='studio';
if ((int)($_SERVER['CONTENT_LENGTH']??0)>($studio?6000000:200000)) { http_response_code(413); exit('Request is too large.'); }
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off') { http_response_code(403); exit('The administrator requires HTTPS.'); }
ini_set('session.use_strict_mode','1'); ini_set('session.use_only_cookies','1');
session_name('risepath_admin');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
session_start();
if (isset($_SESSION['auth']) && time()-($_SESSION['last']??0)>1800) { $_SESSION=[]; session_regenerate_id(true); }
$_SESSION['last']=time(); $_SESSION['csrf']??=bin2hex(random_bytes(32));
function rp_redirect(string $path='admin.php'): never { header('Location: '.$path,true,303); exit; }
function rp_auth(): bool { return ($_SESSION['auth']??false)===true; }
$error=''; $notice=$_SESSION['notice']??''; unset($_SESSION['notice']);
$edit=[]; $editing=false; $action='';
try {
    $data=rp_store(); $config=rp_config();
    $account=rp_account($data,rp_user());
    if(rp_auth()&&(!$account||!hash_equals(hash('sha256',$account['hash']), (string)($_SESSION['credential']??'')))) {
        $_SESSION=[];session_regenerate_id(true);$_SESSION['last']=time();$_SESSION['csrf']=bin2hex(random_bytes(32));
    }
    if (isset($_SESSION['otp']) && $_SESSION['otp']['expires'] <= time()) unset($_SESSION['otp']);
    if ($studio && rp_auth()) require dirname(__DIR__).'/risepath-studio.php';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!hash_equals($_SESSION['csrf'],rp_input('csrf'))) { http_response_code(403); throw new InvalidArgumentException('Your session has expired. Reload and try again.'); }
        $action=rp_input('action');
        if ($action==='verify_sms') {
            $otp = $_SESSION['otp'] ?? null;
            $candidate=rp_account($data,$otp['user']??'');
            if (!$otp || !$candidate || !hash_equals($otp['credential'], hash('sha256', $candidate['hash']))) {
                unset($_SESSION['otp']);
                throw new InvalidArgumentException('Sign in again to request a new code.');
            }
            if (!password_verify(rp_input('code'), $otp['hash'])) {
                if (--$_SESSION['otp']['remaining'] <= 0) unset($_SESSION['otp']);
                throw new InvalidArgumentException('Incorrect code. If the prompt has closed, sign in again.');
            }
            unset($_SESSION['otp']);
            session_regenerate_id(true);
            $_SESSION['auth'] = true;
            $_SESSION['user']=$otp['user'];
            $_SESSION['credential'] = $otp['credential'];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            rp_redirect();
        }
        if ($action==='setup'||$action==='login') {
            // Persist throttling outside the web root across sessions, including setup attempts.
            $ip=hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown');
            $credential = ''; $allowed=false; $success=false; $setup=$action==='setup';
            rp_store(function($d) use($ip,$setup,$config,&$allowed,&$success,&$credential) {
                $now=time();
                $d['attempts']=array_filter($d['attempts'],fn($v)=>$v['until']>$now);
                $rate=$d['attempts'][$ip]??['count'=>0,'until'=>$now+900];
                if ($rate['count']>=8||count($d['attempts'])>=3000&&!isset($d['attempts'][$ip])) return $d;
                $allowed=true; $rate['count']++; $d['attempts'][$ip]=$rate;
                $password=rp_password('password');
                $username=rp_input('username');
                $candidate=rp_account($d,$username);
                if ($setup) {
                    $token=$config['setup_token']; $username=rp_input('username');
                    if ($d['admin']===null&&strlen($token)>=32&&hash_equals($token,rp_input('setup_token'))&&preg_match('/^[A-Za-z0-9._-]{3,64}$/D',$username)&&strlen($password)>=14&&strlen($password)<=72&&!str_contains($password,chr(0))) {
                        $d['admin']=['username'=>$username,'hash'=>password_hash($password,PASSWORD_DEFAULT)];$success=true;
                    }
                } elseif ($candidate&&strlen($password)<=72&&!str_contains($password,chr(0))&&password_verify($password,$candidate['hash'])) {
                    $success=true;
                    if (password_needs_rehash($candidate['hash'],PASSWORD_DEFAULT)) {
                        $newHash=password_hash($password,PASSWORD_DEFAULT);
                        if ($username===$d['admin']['username']) $d['admin']['hash']=$newHash;
                        else $d['team'][$username]['hash']=$newHash;
                    }
                }
                if ($success) {
                    $credential = hash('sha256',rp_account($d,$username)['hash']);
                    if (empty($config['brevo_sms_enabled'])) unset($d['attempts'][$ip]);
                }
                return $d;
            });
            if (!$allowed) { http_response_code(429); throw new InvalidArgumentException('Too many attempts. Try again in 15 minutes.'); }
            if (!$success) throw new InvalidArgumentException($setup?'Setup could not be completed. Check the setup token, username and password requirements.':'Invalid sign-in details.');
            session_regenerate_id(true);
            unset($_SESSION['user'],$_SESSION['auth'], $_SESSION['credential'], $_SESSION['otp']);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            if (!empty($config['brevo_sms_enabled'])) {
                $code = (string)random_int(100000, 999999);
                rp_send_login_sms($config, $code);
                $_SESSION['otp'] = [
                    'user'=>rp_input('username'),'hash' => password_hash($code, PASSWORD_DEFAULT), 'expires' => time()+300,
                    'remaining' => 5, 'credential' => $credential,
                ];
            } else {
                $_SESSION['auth'] = true;
                $_SESSION['user']=rp_input('username');
                $_SESSION['credential'] = $credential;
            }
            rp_redirect();
        }
        if (!rp_auth()) { http_response_code(403); throw new InvalidArgumentException('Sign in to continue.'); }
        if ($action==='logout') { $_SESSION=[]; setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);session_destroy();rp_redirect(); }
        if (in_array($action,['approve','return_work','withdraw','create_user'],true)) rp_team_action($action);
        if (!rp_super($data) && !in_array($action,['save','password'],true)) {
            http_response_code(403);throw new InvalidArgumentException('Super admin access required.');
        }
        if ($action==='save') {
            $id=rp_input('id');
            rp_store(function($d) use($id) {
                rp_check_user($d);
                if (!rp_super($d)) {
                    $existing=$d['reviews'][hash('sha256',rp_user().'|post|'.$id)]['payload']??$d['posts'][$id]??null;
                    if ($id!==''&&!$existing) throw new InvalidArgumentException('Entry unavailable.');
                    if (!in_array(rp_input('status'),['draft','submit'],true)) {
                        http_response_code(403);throw new InvalidArgumentException('Submit your changes for approval.');
                    }
                    $submit=rp_input('status')==='submit';
                    $_POST['status']='draft';
                    $proposal=rp_post($existing??[]);
                    rp_propose($d,'post',$proposal['id'],$proposal,$submit);
                    return $d;
                }
                if ($id!==''&&!isset($d['posts'][$id])) throw new InvalidArgumentException('This entry no longer exists.');
                $post=rp_post($id!==''?$d['posts'][$id]:[]);
                $d['posts'][$post['id']]=$post;return $d;
            });
            $_SESSION['notice']=rp_super($data)?'Content saved.':'Work saved. Check My drafts and submissions for status.';rp_redirect();
        }
        if ($action==='delete') {
            if (rp_input('confirm')!=='yes') throw new InvalidArgumentException('Confirm deletion before continuing.');
            $id=rp_input('id');
            rp_store(function($d) use($id){unset($d['posts'][$id]);return $d;});
            $_SESSION['notice']='Content deleted.';rp_redirect();
        }
        if ($action==='inquiry-review'||$action==='inquiry-delete') {
            $id=rp_input('id');
            if ($action==='inquiry-delete'&&rp_input('confirm')!=='yes') throw new InvalidArgumentException('Confirm removal before continuing.');
            rp_store(function(array $d) use($id,$action):array {
                if(!isset($d['inquiries'][$id])) throw new InvalidArgumentException('This inquiry is no longer available.');
                if($action==='inquiry-delete') unset($d['inquiries'][$id]);
                else $d['inquiries'][$id]['status']='reviewed';
                return $d;
            });
            $_SESSION['notice']=$action==='inquiry-delete'?'Inquiry deleted.':'Inquiry marked as reviewed.';
            rp_redirect('admin.php?view=inquiries');
        }
        if ($action==='password') {
            $next=rp_password('new_password');
            if (strlen($next)<14||strlen($next)>72||str_contains($next,chr(0))) throw new InvalidArgumentException('Use a new password of 14 to 72 bytes.');
            rp_store(function($d) use($next){
                rp_check_user($d);
                if (!password_verify(rp_password('current_password'),rp_account($d,rp_user())['hash'])) throw new InvalidArgumentException('Current password is incorrect.');
                $hash=password_hash($next,PASSWORD_DEFAULT);
                if (rp_user()===$d['admin']['username']) $d['admin']['hash']=$hash;
                else $d['team'][rp_user()]['hash']=$hash;
                return $d;
            });
            $updated=rp_store();session_regenerate_id(true);$_SESSION['credential']=hash('sha256',rp_account($updated,rp_user())['hash']);$_SESSION['csrf']=bin2hex(random_bytes(32));$_SESSION['notice']='Password changed.';rp_redirect();
        }
        throw new InvalidArgumentException('Unknown action.');
    }
} catch (InvalidArgumentException $e) { $error=$e->getMessage(); }
catch (Throwable $e) { error_log('RisePath CMS: '.$e->getMessage()); http_response_code(503); exit('Content management is temporarily unavailable. Check private configuration and storage permissions.'); }
$super=rp_auth()&&rp_super($data);
$inbox=$super&&($_GET['view']??'')==='inquiries';
if (rp_auth()) {
    $id=is_string($_GET['edit']??null)?$_GET['edit']:'';
    $proposal=$data['reviews'][hash('sha256',rp_user().'|post|'.$id)]['payload']??null;
    $editing=$proposal!==null||isset($_GET['new'])||($id!==''&&isset($data['posts'][$id]))||$action==='save';
    $edit=$proposal??$data['posts'][$id]??[];
    if ($action==='save'&&$error) foreach(['id','title','summary','body','type','area','status','resource'] as $field) $edit[$field]=rp_input($field);
}
function rp_hidden(string $action): void { echo '<input type="hidden" name="csrf" value="'.rp_e($_SESSION['csrf']).'"><input type="hidden" name="action" value="'.rp_e($action).'">'; }
?><!doctype html><html lang="en-UG"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Content management, RisePath Development Limited</title><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&amp;display=swap"><link rel="stylesheet" href="assets/site.css?v=9"><link rel="stylesheet" href="assets/admin.css?v=9"><link rel="stylesheet" href="theme.php"><link rel="icon" href="assets/risepath-emblem.png"></head><body class="admin-body"><header class="admin-header"><a href="index.html" class="brand"><span class="brand-mark"><img src="assets/risepath-emblem.png" width="42" height="42" alt=""></span><span><strong>RisePath</strong> <small>Development Limited</small></span></a><div class="admin-actions"><a href="updates.php">View public updates</a><?php if(rp_auth()): ?><a href="admin.php?view=studio">Edit website</a><a href="admin.php">Content</a><?php if($super): ?><a href="admin.php?view=inquiries">Partnership inbox</a><?php endif; ?><form method="post"><?php rp_hidden('logout'); ?><button class="admin-link" type="submit">Sign out</button></form><?php endif; ?></div></header>
<main class="admin-main"><?php if($error): ?><p class="admin-alert error" role="alert"><?=rp_e($error)?></p><?php endif; ?><?php if($notice): ?><p class="admin-alert" role="status"><?=rp_e($notice)?></p><?php endif; ?>
<?php if(!rp_auth()): ?><section class="admin-panel login-panel"><h1><?=$data['admin']===null?'Set up your administrator':'Sign in'?></h1>
<?php if(isset($_SESSION['otp'])): ?>
<form method="post" class="admin-form"><?php rp_hidden('verify_sms'); ?>
<label>SMS verification code<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>
<p>Enter the six digits sent to the administrator phone within five minutes.</p>
<button class="button" type="submit">Verify and sign in</button></form>
<?php elseif($data['admin']===null&&strlen($config['setup_token'])<32): ?><p>First set a secure setup token in the private CMS configuration file using cPanel, then reload this page.</p><?php else: ?><form method="post" class="admin-form"><?php rp_hidden($data['admin']===null?'setup':'login'); ?><?php if($data['admin']===null): ?><label>Private setup token<input name="setup_token" type="password" required autocomplete="off"></label><p>Choose a unique username and a password of at least 14 characters (maximum 72 bytes).</p><?php endif; ?><label>Username<input name="username" required autocomplete="username" maxlength="64"></label><label>Password<input type="password" name="password" required autocomplete="<?=$data['admin']===null?'new-password':'current-password'?>" maxlength="72"></label><button class="button" type="submit"><?=$data['admin']===null?'Create administrator':'Sign in'?></button></form><?php endif; ?></section>
<?php elseif($inbox): ?><div class="admin-heading"><div><h1>Partnership inbox</h1><p>Private inquiries received from the public form. Email acceptance is not confirmation of delivery.</p></div><a class="button" href="admin.php">Content dashboard</a></div><section class="admin-panel"><?php if(!$data['inquiries']): ?><p>No inquiries have been received.</p><?php else: ?><?php foreach(array_reverse($data['inquiries'],true) as $entry): ?><article class="inbox-entry"><div class="inbox-heading"><div><span class="admin-status"><?=rp_e(ucfirst($entry['status']))?> · <?=rp_e(rp_date($entry['received_at']))?></span><h2><?=rp_e($entry['organisation_name'])?></h2></div><span class="inbox-mail">Notification: <?=rp_e($entry['mail_status'])?></span></div><dl class="inbox-fields"><div><dt>Name</dt><dd><?=rp_e($entry['full_name'])?></dd></div><div><dt>Email</dt><dd><a href="mailto:<?=rp_e($entry['work_email'])?>"><?=rp_e($entry['work_email'])?></a></dd></div><div><dt>Category</dt><dd><?=rp_e($entry['partner_category'])?></dd></div><div><dt>Thematic area</dt><dd><?=rp_e($entry['thematic_area'])?></dd></div></dl><h3>Proposal</h3><p class="inbox-proposal"><?=nl2br(rp_e($entry['proposal_summary']))?></p><div class="admin-actions"><?php if($entry['status']==='new'): ?><form method="post"><?php rp_hidden('inquiry-review'); ?><input type="hidden" name="id" value="<?=rp_e($entry['id'])?>"><button class="admin-link" type="submit">Mark reviewed</button></form><?php endif; ?><details><summary>Delete inquiry</summary><form method="post"><?php rp_hidden('inquiry-delete'); ?><input type="hidden" name="id" value="<?=rp_e($entry['id'])?>"><label><input type="checkbox" name="confirm" value="yes" required> Confirm permanent deletion</label><button class="admin-danger" type="submit">Delete</button></form></details></div></article><?php endforeach; ?><?php endif; ?></section>
<?php elseif($editing): ?><a class="text-link" href="admin.php">← Back to content</a><section class="admin-panel"><h1><?=empty($edit['id'])?'Create content':'Edit content'?></h1><form class="admin-form" method="post"><?php rp_hidden('save'); ?><input type="hidden" name="id" value="<?=rp_e($edit['id']??'')?>"><label>Title<input name="title" maxlength="180" required value="<?=rp_e($edit['title']??'')?>"></label><div class="admin-fields"><label>Content type<select name="type"><?php foreach(rp_types() as $key=>$name): ?><option value="<?=rp_e($key)?>" <?=($edit['type']??'')===$key?'selected':''?>><?=rp_e($name)?></option><?php endforeach; ?></select></label><label>Thematic area<select name="area"><option value="">General</option><?php foreach(rp_areas() as $key=>$name): ?><option value="<?=rp_e($key)?>" <?=($edit['area']??'')===$key?'selected':''?>><?=rp_e($name)?></option><?php endforeach; ?></select></label></div><label>Summary (10–500 bytes)<textarea name="summary" rows="3" maxlength="500" required><?=rp_e($edit['summary']??'')?></textarea></label><label>Full text (20–40,000 bytes)<textarea name="body" rows="12" maxlength="40000" required><?=rp_e($edit['body']??'')?></textarea></label><label>Optional resource link (HTTPS)<input name="resource" type="url" maxlength="1500" value="<?=rp_e($edit['resource']??'')?>"></label><label>Status<select name="status"><option value="draft">Draft (private)</option><?php if($super): ?><option value="published" <?=($edit['status']??'')==='published'?'selected':''?>>Published (public)</option><?php else: ?><option value="submit">Submit for approval</option><?php endif; ?></select></label><button class="button" type="submit">Save content</button></form></section>
<?php else: ?><div class="admin-heading"><div><h1>Content dashboard</h1><a class="button" href="admin.php?view=studio">Edit website</a><p>Manage projects, news and publications.</p></div><a href="admin.php?new=1" class="button">Create content</a></div><?php rp_team_panel($data); ?><div class="admin-stats"><?php foreach(rp_types() as $key=>$name): ?><div><span><?=rp_e($name)?></span><strong><?=count(array_filter($data['posts'],fn($p)=>$p['type']===$key))?></strong></div><?php endforeach; ?></div><section class="admin-panel"><h2>All content</h2><?php if(!$data['posts']): ?><p>No content yet. Create your first entry and save it as a draft.</p><?php else: ?><div class="admin-table-wrap"><table><thead><tr><th>Title</th><th>Type</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach(array_reverse($data['posts'],true) as $p): ?><tr><td><?=rp_e($p['title'])?></td><td><?=rp_e(rp_types()[$p['type']])?></td><td><span class="admin-status"><?=rp_e(ucfirst($p['status']))?></span></td><td><div class="admin-actions"><a href="admin.php?edit=<?=rp_e($p['id'])?>">Edit</a><?php if($p['status']==='published'): ?><a href="<?=rp_e(rp_url($p))?>">View</a><?php endif; ?><?php if($super): ?><details><summary>Delete</summary><form method="post"><?php rp_hidden('delete'); ?><input type="hidden" name="id" value="<?=rp_e($p['id'])?>"><label><input type="checkbox" name="confirm" value="yes" required> Confirm permanent deletion</label><button type="submit" class="admin-danger">Delete entry</button></form></details><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section><section class="admin-panel"><details><summary>Change administrator password</summary><form class="admin-form" method="post"><?php rp_hidden('password'); ?><label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label><label>New password<input type="password" name="new_password" autocomplete="new-password" minlength="14" maxlength="72" required></label><button type="submit" class="button">Change password</button></form></details></section><?php endif; ?></main></body></html>
