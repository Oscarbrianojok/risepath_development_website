<?php
// Install outside the document root at ~/rp-deploy/deploy.php. No hosting tokens.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
umask(0077);
const REPO = 'Oscarbrianojok/risepath_development_website';
const MANAGED = '~^(?:public_html/(?:\.htaccess|robots\.txt|sitemap\.xml|[a-z0-9-]+\.(?:html|php)|assets/[a-zA-Z0-9_./-]+\.(?:css|js|png|webp|jpeg|jpg|svg|woff2))|risepath-(?:cms-core|cms-shell|editor|studio|studio-view|team|cms-config\.example|mail-config\.example)\.php|risepath-phpmailer/(?:Exception\.php|PHPMailer\.php|SMTP\.php|LICENSE|README\.md|VERSION))$~D';

function check(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function checkedWrite(string $path,string $bytes): void {
    check(file_put_contents($path,$bytes)===strlen($bytes),'Cannot stage '.$path);
}
function revision(): string {
    $repo='https://github.com/'.REPO.'.git';
    exec('GIT_TERMINAL_PROMPT=0 /usr/bin/git ls-remote --exit-code '.escapeshellarg($repo).' refs/heads/production',$lines,$status);
    check($status===0 && preg_match('/^([a-f0-9]{40})\s+refs\/heads\/production$/',$lines[0]??'',$m)===1,'Cannot read production branch');
    return $m[1];
}
function mergeRules(string $source,string $existing): string {
    // Preserve host-managed blocks only. Never carry stale rewrite rules forward.
    $pattern='~^# (?:php|BEGIN php) -- BEGIN cPanel-generated handler.*?^# php -- END cPanel-generated handler[^\r\n]*~msi';
    preg_match_all($pattern,$existing,$matches);
    $rest=preg_replace($pattern,'',$existing);
    check(!preg_match('~^\s*(?:AddHandler|SetHandler|AddType\s+\S*php)|BEGIN cPanel-generated handler~im',$rest),'Unrecognised PHP handler: review manually');
    return rtrim(preg_replace($pattern,'',$source))."\n".($matches[0]?"\n".implode("\n",$matches[0])."\n":'');
}
function publish(string $sha,string $home): void {
    $archive=__DIR__.'/source.zip';
    $ch=curl_init('https://codeload.github.com/'.REPO.'/zip/'.$sha);
    curl_setopt_array($ch,[CURLOPT_TIMEOUT=>75,CURLOPT_CONNECTTIMEOUT=>12,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FAILONERROR=>true]);
    $bytes=curl_exec($ch);
    check(is_string($bytes)&&curl_getinfo($ch,CURLINFO_RESPONSE_CODE)===200,'Download failed: '.curl_error($ch));
    checkedWrite($archive,$bytes);
    unset($bytes);
    $zip=new ZipArchive();
    check($zip->open($archive)===true,'Invalid archive');
    $prefix='risepath_development_website-'.$sha.'/';
    $manifest=[];$pending=[];
    $run=__DIR__.'/backup-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3));
    for ($i=0;$i<$zip->numFiles;$i++) {
        $name=$zip->getNameIndex($i);
        if (!str_starts_with($name,$prefix)) continue;
        $file=substr($name,strlen($prefix));
        if (!preg_match(MANAGED,$file)||str_contains($file,'..')) continue;
        $target=$home.'/'.$file;
        check(!is_link($target)&&realpath(dirname($target))===dirname($target),'Unexpected path '.$file);
        $source=$zip->getFromIndex($i);
        check(is_string($source)&&$source!=='','Empty source '.$file);
        $old=is_file($target)?file_get_contents($target):null;
        if ($file==='public_html/.htaccess') {
            $source=mergeRules($source,$old??'');
            check(!preg_match('/HTTP_USER_AGENT|HTTP_REFERER/i',$source),'Unexpected bot restrictions');
        }
        if (str_ends_with($file,'.php')) token_get_all($source,TOKEN_PARSE);
        $manifest[$file]=hash('sha256',$source);
        if ($source===$old) continue;
        $pending[$file]=[$source,$old];
    }
    $zip->close();
    foreach (['index.html','robots.txt','sitemap.xml','sitemap.php','.htaccess','page.php','admin.php'] as $file) {
        check(isset($manifest['public_html/'.$file]),'Missing '.$file);
    }
    $last=json_decode(@file_get_contents(__DIR__.'/manifest.json')?:'{}',true,512,JSON_THROW_ON_ERROR);
    // Only retire previously deployed, unmodified public files. Never touch customer uploads.
    foreach (array_diff_key($last['files']??[],$manifest) as $file=>$digest) {
        if (!str_starts_with($file,'public_html/')||!preg_match(MANAGED,$file)||str_contains($file,'..')) continue;
        $path=$home.'/'.$file;
        if (is_file($path)&&!is_link($path)&&realpath($path)===$path&&hash_file('sha256',$path)===$digest) {
            $pending[$file]=[null,file_get_contents($path)];
        }
    }
    check(revision()===$sha,'A newer release is ready; retry next cycle');
    check(mkdir($run,0700),'Cannot create backup');
    $marker='public_html/risepath-version.txt';
    $pending[$marker]=[$sha."\n",@file_get_contents($home.'/'.$marker)?:null];
    foreach ($pending as $file=>[$new,$old]) {
        if ($old!==null) {
            $backup=$run.'/'.$file;
            if (!is_dir(dirname($backup))) mkdir(dirname($backup),0700,true);
            checkedWrite($backup,$old);
        }
        if ($new!==null) {
            $stage=__DIR__.'/next-'.hash('sha256',$file);
            checkedWrite($stage,$new);
            check(chmod($stage,str_starts_with($file,'public_html/')?0644:0600),'Permissions failed');
        }
    }
    checkedWrite($run.'/paths.json',json_encode(array_keys($pending),JSON_THROW_ON_ERROR));
    $done=[];
    try {
        foreach ($pending as $file=>[$new,$old]) {
            $path=$home.'/'.$file;
            check($new===null?unlink($path):rename(__DIR__.'/next-'.hash('sha256',$file),$path),'Install failed '.$file);
            $done[]=$file;
            if ($new!==null) check(hash_file('sha256',$path)===hash('sha256',$new),'Verification failed '.$file);
        }
        checkedWrite(__DIR__.'/manifest.tmp',json_encode(['sha'=>$sha,'files'=>$manifest],JSON_THROW_ON_ERROR));
        check(rename(__DIR__.'/manifest.tmp',__DIR__.'/manifest.json'),'Cannot save manifest');
    } catch (Throwable $e) {
        foreach (array_reverse($done) as $f) {
            if (is_file($run.'/'.$f)) {
                copy($run.'/'.$f,$home.'/'.$f);
                chmod($home.'/'.$f,str_starts_with($f,'public_html/')?0644:0600);
            } else unlink($home.'/'.$f);
        }
        throw $e;
    }
    echo 'Published '.$sha.'; verified '.count($manifest).' managed files'.PHP_EOL;
}
$lock=fopen(__DIR__.'/deploy.lock','c');
if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) exit(0);
$home=dirname(__DIR__);
check(is_dir($home.'/public_html')&&basename(__DIR__)==='rp-deploy','Install in ~/rp-deploy');
$sha=revision();
$state=json_decode(@file_get_contents(__DIR__.'/manifest.json')?:'{}',true,512,JSON_THROW_ON_ERROR);
if (($state['sha']??'')===$sha && trim(@file_get_contents($home.'/public_html/risepath-version.txt')?:'')===$sha) {
    $dirty=false;
    foreach ($state['files'] as $file=>$hash) {
        if (@hash_file('sha256',$home.'/'.$file)!==$hash) {$dirty=true;break;}
    }
    if (!$dirty) {echo 'Current '.$sha.PHP_EOL;exit;}
}
publish($sha,$home);
