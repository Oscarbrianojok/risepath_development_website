<?php
declare(strict_types=1);
require_once __DIR__.'/risepath-editor.php';
function studio_json(array $result,int $status=200): never {
    header('Content-Type: application/json');
    http_response_code($status);
    echo rp_json($result);
    exit;
}
function studio_upload(): string {
    $photo=$_FILES['photo']??[];
    if (($photo['error']??1)!==0 || $photo['size']>5242880 || !is_uploaded_file($photo['tmp_name'])) {
        studio_json(['error'=>'Choose a JPEG, PNG or WebP up to 5 MB.'],422);
    }
    $path=$photo['tmp_name'];
    $size=@getimagesize($path);
    if (!$size || !in_array($size[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true) || $size[0]*$size[1]>12000000) {
        studio_json(['error'=>'Use a valid image up to 12 megapixels.'],422);
    }
    if (!function_exists('imagecreatefromstring')) studio_json(['error'=>'Enable PHP GD for image resizing.'],503);
    $img=@imagecreatefromstring(file_get_contents($path));
    if (!$img) studio_json(['error'=>'Unable to read image.'],422);
    $scale=min(1,2000/max($size[0],$size[1]));
    $w=max(1,(int)round($size[0]*$scale)); $h=max(1,(int)round($size[1]*$scale));
    $out=imagecreatetruecolor($w,$h);
    imagefill($out,0,0,0xffffff);
    imagecopyresampled($out,$img,0,0,0,0,$w,$h,$size[0],$size[1]);
    $id=bin2hex(random_bytes(16)).'.jpg';
    $dest=rp_config()['data_directory'].'/'.$id;
    if (!imagejpeg($out,$dest,88)) throw new RuntimeException('Photo storage unavailable');
    chmod($dest,0600);
    return 'photo.php?id='.$id;
}
function studio_run(array $data): never {
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; frame-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    $id=$_GET['photo']??null;
    if ($id!==null) {
        if (!is_string($id)||!preg_match('/^[a-f0-9]{32}\.jpg$/D',$id)) {http_response_code(404);exit;}
        header('Content-Type: image/jpeg');
        readfile(rp_config()['data_directory'].'/'.$id);exit;
    }
    $pages=rp_pages();
    $page=$_GET['page']??'index.html';
    if (!in_array($page,$pages,true)) {http_response_code(404);exit;}
    $fields=[];
    $super=rp_super($data);
    $key=hash('sha256',rp_user().'|page|'.$page);
    $proposal=$data['reviews'][$key]??null;
    if (!$super) {
        foreach (['shared',$page] as $scope) {
            unset($data['design'][$scope]['draft']);
            if (isset($proposal['payload'][$scope])) $data['design'][$scope]['draft']=$proposal['payload'][$scope];
        }
    }
    $values=rp_design($data,$page,true);
    $preview=rp_render(file_get_contents(__DIR__.'/public_html/'.$page),$page,$values,$fields,true);
    $revision=static fn($d)=>!$super?hash('sha256',rp_base($d,'page',$page).($d['reviews'][$key]['version']??'')):hash('sha256',rp_json([$d['design']['shared']??[],$d['design'][$page]??[]]));
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!hash_equals($_SESSION['csrf'],rp_input('csrf'))) studio_json(['error'=>'Session expired. Sign in again.'],403);
        $action=rp_input('action');
        if ($action==='upload') studio_json(['url'=>studio_upload()]);
        if (!in_array($action,$super?['draft','publish','discard','restore']:['draft','submit','discard'],true)) studio_json(['error'=>'Action not permitted.'],403);
        $changes=json_decode(rp_input('changes'),true);
        if (!is_array($changes)) studio_json(['error'=>'Invalid changes'],422);
        foreach ($changes as $key=>$v) {
            if (!isset($fields[$key])||!is_string($v)||!rp_valid_text($v,0,10000)) studio_json(['error'=>'Invalid field'],422);
            $kind=$fields[$key][0];
            $ok=match($kind){
                'background'=>$v==='' || preg_match('/^#[a-f0-9]{6}$/iD',$v),
                'color'=>preg_match('/^#[a-f0-9]{6}$/iD',$v),
                'section'=>in_array($v,['show','hide'],true),
                'image'=>$v===$fields[$key][2] || (preg_match('/^photo\.php\?id=([a-f0-9]{32}\.jpg)$/D',$v,$m)&&is_file(rp_config()['data_directory'].'/'.$m[1])),
                'link'=>$v===$fields[$key][2] || (str_starts_with($v,'https://') && filter_var($v,FILTER_VALIDATE_URL)) || (str_starts_with($v,'mailto:') && filter_var(substr($v,7),FILTER_VALIDATE_EMAIL)) || preg_match('~^(?:tel:\+?[0-9 -]+|[a-z0-9-]+\.(?:html|php)(?:[?#][^\s]*)?|#[a-z0-9_-]+)$~iD',$v),
                default=>true
            };
            if (!$ok) studio_json(['error'=>'Check the value for '.$fields[$key][1]],422);
        }
        $saved=rp_store(function($d)use($revision,$page,$action,$changes,$fields,$super,$key) {
            rp_check_user($d,$super);
            if (!hash_equals($revision($d),rp_input('revision'))) throw new InvalidArgumentException('Another edit was saved. Reload before continuing.');
            if (!$super && $action==='discard') {unset($d['reviews'][$key]);return $d;}
            $payload=[];
            foreach (['shared',$page] as $scope) {
                $row=$d['design'][$scope]??[];
                $next=($super?$row['draft']??null:$d['reviews'][$key]['payload'][$scope]??null)??$row['live']??[];
                foreach ($changes as $key=>$v) {
                    if (!str_starts_with($key,$scope.':')) continue;
                    if ($v===$fields[$key][2]) unset($next[$key]); else $next[$key]=$v;
                }
                if (!$super) {
                    if ($next!==($row['live']??[])) $payload[$scope]=$next;
                    continue;
                }
                if ($action==='discard') unset($row['draft']);
                elseif ($action==='restore') {
                    if (isset($row['previous'])) $row['draft']=$row['previous'];
                } elseif ($action==='publish') {
                    if ($next!==($row['live']??[])) {
                        $row['previous']=$row['live']??[];
                        $row['live']=$next;
                    }
                    unset($row['draft']);
                } elseif ($next!==($row['live']??[])) $row['draft']=$next;
                else unset($row['draft']);
                $d['design'][$scope]=$row;
            }
            if (!$super) {
                if (!$payload) throw new InvalidArgumentException('Make a change before submitting.');
                rp_propose($d,'page',$page,$payload,$action==='submit');
            }
            return $d;
        });
        studio_json(['revision'=>$revision($saved)]);
    }
    $draft=isset($data['design'][$page]['draft'])||isset($data['design']['shared']['draft']);
    $previous=isset($data['design'][$page]['previous'])||isset($data['design']['shared']['previous']);
    if (!$super) $previous=false;
    $portraits=[];
    if ($page==='about.html') {
        $dir=rp_config()['data_directory'];
        $manifest=$dir.'/portraits.json';
        if (is_file($manifest)) {
            foreach (json_decode(file_get_contents($manifest),true)??[] as $photo) {
                if (preg_match('/^[a-f0-9]{32}\.jpg$/D',$photo)&&is_file($dir.'/'.$photo)) $portraits[]='photo.php?id='.$photo;
            }
        }
    }
    $token=$_SESSION['csrf'];
    $version=$revision($data);
    require __DIR__.'/risepath-studio-view.php';
    exit;
}
try {studio_run($data);}
catch(InvalidArgumentException $e) {studio_json(['error'=>$e->getMessage()],409);}
catch(Throwable $e) {error_log('Studio: '.$e->getMessage());studio_json(['error'=>'Unable to load or save the website.'],503);}