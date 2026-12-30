<?php
declare(strict_types=1);

function rp_account(array $d,string $name): ?array {
    if ($name==='' || !$d['admin']) return null;
    if ($name===$d['admin']['username']) return ['role'=>'super']+$d['admin'];
    return $d['team'][$name]??null;
}
function rp_user(): string {return $_SESSION['user']??'';}
function rp_super(array $d): bool {return (rp_account($d,rp_user())['role']??'')==='super';}
function rp_check_user(array $d,bool $super=false): void {
    $account=rp_account($d,rp_user());
    if (!$account || !hash_equals(hash('sha256',$account['hash']),$_SESSION['credential']??'') || ($super&&!rp_super($d))) {
        http_response_code(403);
        throw new InvalidArgumentException('You do not have permission for this action.');
    }
}
function rp_base(array $d,string $type,string $id): string {
    $live=$type==='page'?[$d['design']['shared']['live']??[],$d['design'][$id]['live']??[]]:($d['posts'][$id]??null);
    return hash('sha256',rp_json($live));
}
function rp_propose(array &$d,string $type,string $id,array $payload,bool $submit): void {
    $key=hash('sha256',rp_user().'|'.$type.'|'.$id);
    $base=rp_base($d,$type,$id);
    if (isset($d['reviews'][$key]) && $d['reviews'][$key]['base']!==$base) {
        throw new InvalidArgumentException('The published version changed. Discard your outdated proposal and start again.');
    }
    $d['reviews'][$key]=['author'=>rp_user(),'type'=>$type,'id'=>$id,'base'=>$base,'payload'=>$payload,
        'status'=>$submit?'Pending':'Draft','version'=>bin2hex(random_bytes(16)),'time'=>gmdate('c')];
}
function rp_team_action(string $action): void {
    rp_store(function($d)use($action){
        rp_check_user($d,$action!=='withdraw');
        if ($action==='create_user') {
            $name=rp_input('username');$role=rp_input('role');$pw=rp_password('password');
            if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/D',$name)||!in_array($role,['admin','super'],true)
                ||strlen($pw)<14||strlen($pw)>72||str_contains($pw,chr(0))) throw new InvalidArgumentException('Check the new username, role and password.');
            foreach ([$d['admin'],...array_values($d['team']??[])] as $a) {
                if (!strcasecmp($name,$a['username'])) throw new InvalidArgumentException('That username is already taken.');
            }
            $d['team'][$name]=['username'=>$name,'hash'=>password_hash($pw,PASSWORD_DEFAULT),'role'=>$role];
            return $d;
        }
        $key=rp_input('review');
        $r=$d['reviews'][$key]??null;
        if (!$r||!hash_equals($r['version'],rp_input('version'))) throw new InvalidArgumentException('This submission changed. Reload and review again.');
        if ($action==='withdraw') {
            if ($r['author']!==rp_user()) throw new InvalidArgumentException('Only the author can discard this proposal.');
            unset($d['reviews'][$key]);return $d;
        }
        if ($r['status']!=='Pending') throw new InvalidArgumentException('This is not awaiting approval.');
        if ($action==='return_work') {
            $d['reviews'][$key]['status']='Returned';
            $d['reviews'][$key]['version']=bin2hex(random_bytes(16));
            if (!rp_valid_text(rp_input('note'),0,2000)) throw new InvalidArgumentException('Shorten your feedback.');
            $d['reviews'][$key]['note']=rp_input('note');
            return $d;
        }
        $id=$r['id'];
        if ($action!=='approve'||!hash_equals($r['base'],rp_base($d,$r['type'],$id))) throw new InvalidArgumentException('The original changed. Return this submission for revision.');
        if ($r['type']==='post') {
            $p=$r['payload'];$p['status']='published';$p['updated_at']=gmdate('c');
            $p['published_at']=$d['posts'][$id]['published_at']??$p['updated_at'];
            $d['posts'][$id]=$p;
        } else {
            foreach ($r['payload'] as $scope=>$values) {
                $row=$d['design'][$scope]??[];
                if (isset($row['draft'])) throw new InvalidArgumentException('Resolve your website draft for this page or shared settings first.');
                $row['previous']=$row['live']??[];
                $row['live']=$values;
                $d['design'][$scope]=$row;
            }
        }
        unset($d['reviews'][$key]);
        return $d;
    });
    $_SESSION['notice']=match($action){'create_user'=>'Account created.','approve'=>'Approved and published.','withdraw'=>'Proposal discarded.',default=>'Returned to the author.'};
    rp_redirect();
}
function rp_team_panel(array $data): void {
    $super=rp_super($data);
    $mine=array_filter($data['reviews']??[],fn($r)=>$super?$r['status']==='Pending':$r['author']===rp_user());
    ?>
    <section class="admin-panel">
    <p><strong><?=rp_e(rp_user())?></strong> &middot; <?=$super?'Super admin':'Admin - publication requires approval'?></p>
    <?php if ($super): ?>
    <details><summary>Manage administrators</summary>
    <ul><?php foreach ([$data['admin'],...array_values($data['team']??[])] as $a): ?>
    <li><?=rp_e($a['username'])?> &middot; <?=($a['role']??'super')==='super'?'Super admin':'Admin'?></li>
    <?php endforeach; ?></ul>
    <form class="admin-form" method="post"><?php rp_hidden('create_user'); ?>
    <label>Username<input name="username" required pattern="[A-Za-z0-9._\-]{3,64}" autocomplete="off"></label>
    <label>Initial password (14-72 bytes)<input type="password" name="password" minlength="14" maxlength="72" autocomplete="new-password" required></label>
    <label>Access<select name="role"><option value="admin">Admin - submits work for approval</option><option value="super">Super admin - full access, including account creation</option></select></label>
    <button class="button" type="submit">Create account</button></form></details>
    <?php endif; ?>
    <h2><?=$super?'Awaiting approval':'My drafts and submissions'?> (<?=count($mine)?>)</h2>
    <?php foreach ($mine as $key=>$r): $p=$r['payload'];$post=$r['type']==='post'; ?>
    <details class="inbox-entry"><summary><?=rp_e($post?$p['title']:$r['id'])?> &middot; <?=rp_e($r['author'])?> &middot; <?=rp_e($r['status'])?></summary>
    <p><?=rp_e($r['time'])?> <?=rp_e($r['note']??'')?></p>
    <?php if ($post): ?>
    <p><?=rp_e($p['type'].' / '.$p['area'])?></p><strong><?=rp_e($p['summary'])?></strong>
    <p><?=nl2br(rp_e($p['body']))?></p><p><?=rp_e($p['resource'])?></p>
    <?php else:
        require_once __DIR__.'/risepath-editor.php';
        $fields=[];rp_render(file_get_contents(__DIR__.'/public_html/'.$r['id']),$r['id'],[],$fields,true);
        foreach ($p as $scope=>$next):
            $live=$data['design'][$scope]['live']??[];
            foreach (array_keys($next+$live) as $k):
                if (($next[$k]??null)===($live[$k]??null)) continue;
                $v=$next[$k]??$fields[$k][2]??'Original';
    ?>
    <p><strong><?=rp_e($fields[$k][1]??$k)?></strong><br>Before: <?=rp_e($live[$k]??$fields[$k][2]??'Original')?><br>After: <?=rp_e($v)?></p>
    <?php if (preg_match('/^photo\.php\?id=([a-f0-9]{32}\.jpg)$/D',$v,$m)): ?>
    <img width="240" alt="Proposed image" src="admin.php?view=studio&amp;photo=<?=$m[1]?>">
    <?php endif;endforeach;endforeach;endif; ?>
    <?php if (!$super): ?><a href="admin.php?<?=$post?'edit=':'view=studio&amp;page='?><?=rawurlencode($r['id'])?>">Continue editing</a><?php endif; ?>
    <form method="post" class="admin-form">
    <input type="hidden" name="csrf" value="<?=rp_e($_SESSION['csrf'])?>">
    <input type="hidden" name="review" value="<?=$key?>"><input type="hidden" name="version" value="<?=$r['version']?>">
    <?php if ($super): ?><label>Feedback if returning<input name="note" maxlength="500"></label>
    <button name="action" value="return_work" class="admin-link">Return for changes</button>
    <button name="action" value="approve" class="button">Approve and publish</button>
    <?php else: ?><button class="admin-danger" name="action" value="withdraw">Discard proposal</button><?php endif; ?>
    </form></details><?php endforeach; ?></section>
    <?php
}
