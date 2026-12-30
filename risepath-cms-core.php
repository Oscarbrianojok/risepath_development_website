<?php
declare(strict_types=1);
function rp_config(): array {
    static $config;
    if (!$config) {
        $path=__DIR__.'/risepath-cms-config.php';
        $config = require (is_file($path)?$path:__DIR__.'/risepath-cms-config.example.php');
        $root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        $dir = $config['data_directory'];
        $parent=realpath(dirname($dir));
        if (!$root||!$parent||$parent===$root||str_starts_with($parent,$root.DIRECTORY_SEPARATOR)) throw new RuntimeException('Private storage required');
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Storage unavailable');
        $real = realpath($dir);
        if (!$real || !$root || $real === $root || str_starts_with($real, $root.DIRECTORY_SEPARATOR)) throw new RuntimeException('Private storage required');
        $config['data_directory'] = $real;
    }
    return $config;
}
function rp_e(string $v): string { return htmlspecialchars($v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function rp_json($v): string { return json_encode($v, JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); }
function rp_read_file(string $file): array {
    if (!is_file($file)) return ['admin'=>null,'posts'=>[],'attempts'=>[],'inquiries'=>[],'inquiry_attempts'=>[]];
    $raw = file_get_contents($file);
    if ($raw === false) throw new RuntimeException('Read failure');
    $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data) || !isset($data['posts'], $data['attempts'])) throw new RuntimeException('Invalid storage');
    return $data+['inquiries'=>[],'inquiry_attempts'=>[]];
}
// The lock is on a separate permanent file; atomic replacement never changes the lock inode.
function rp_store(?callable $change=null): array {
    $dir=rp_config()['data_directory']; $file=$dir.'/content.json';
    $lock=fopen($dir.'/content.lock','c');
    if (!$lock) throw new RuntimeException('Lock unavailable');
    chmod($dir.'/content.lock',0600);
    try {
        if (!flock($lock,$change?LOCK_EX:LOCK_SH)) throw new RuntimeException('Lock failure');
        $data=rp_read_file($file);
        if ($change) {
            $data=$change($data);
            $tmp=tempnam($dir,'write-');
            if (!$tmp) throw new RuntimeException('Storage unavailable');
            try {
                chmod($tmp,0600);
                $payload=rp_json($data);
                if (file_put_contents($tmp,$payload)!==strlen($payload) || !rename($tmp,$file)) throw new RuntimeException('Write failure');
            } finally { if (is_file($tmp)) unlink($tmp); }
        }
        return $data;
    } finally { flock($lock,LOCK_UN); fclose($lock); }
}
function rp_types(): array { return ['project'=>'Projects','news'=>'News','publication'=>'Publications']; }
function rp_areas(): array { return [
    'environment-climate'=>'Environment and Climate Action','green-economy-energy'=>'Green Economy and Renewable Energy','circular-economy-waste'=>'Circular Economy and Sustainable Waste Management','research-innovation'=>'Research, Innovation and Technology','youth-economic-development'=>'Youth Empowerment and Economic Development','public-health-community'=>'Public Health and Integrated Community Development'
]; }
function rp_public(): array {
    $posts=array_values(array_filter(rp_store()['posts'],fn($p)=>$p['status']==='published'));
    usort($posts,fn($a,$b)=>strcmp($b['published_at'],$a['published_at']));
    return $posts;
}
function rp_url(array $p): string { return 'updates.php?post='.rawurlencode($p['id']); }
function rp_date(string $date): string { return gmdate('j M Y',strtotime($date)); }
function rp_input(string $key): string { return is_string($_POST[$key]??null)?trim($_POST[$key]):''; }
function rp_password(string $key): string { return is_string($_POST[$key]??null)?$_POST[$key]:''; }
function rp_valid_text(string $v,int $min,int $max): bool { return preg_match('//u',$v)===1 && strlen($v)>=$min && strlen($v)<=$max && !preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v); }
function rp_post(array $old=[]): array {
    $title=rp_input('title');$summary=rp_input('summary');$body=rp_input('body');$type=rp_input('type');$area=rp_input('area');$status=rp_input('status');$resource=rp_input('resource');
    if (!rp_valid_text($title,3,180)||!rp_valid_text($summary,10,500)||!rp_valid_text($body,20,40000)) throw new InvalidArgumentException('Please enter a title, summary and full text within the stated limits.');
    if (!isset(rp_types()[$type])||($area!==''&&!isset(rp_areas()[$area]))||!in_array($status,['draft','published'],true)) throw new InvalidArgumentException('Choose a valid type, thematic area and status.');
    if ($resource!==''&&(strlen($resource)>1500||!filter_var($resource,FILTER_VALIDATE_URL)||parse_url($resource,PHP_URL_SCHEME)!=='https')) throw new InvalidArgumentException('The optional resource link must be a valid HTTPS URL.');
    $now=gmdate('c');
    return ['id'=>$old['id']??bin2hex(random_bytes(12)),'title'=>$title,'summary'=>$summary,'body'=>$body,'type'=>$type,'area'=>$area,'status'=>$status,'resource'=>$resource,'published_at'=>$status==='published'?($old['published_at']??$now):null,'updated_at'=>$now];
}

// Durable partnership inbox, with per-client throttling in the same atomic store.
function rp_receive_inquiry(array $entry): string {
    $id=bin2hex(random_bytes(12));
    $key=hash('sha256', (string)($_SERVER['REMOTE_ADDR']??'unknown'));
    $now=time();
    rp_store(function(array $d) use($entry,$id,$key,$now): array {
        $d['inquiry_attempts']=array_filter($d['inquiry_attempts'],fn($row)=>($row['until']??0)>$now);
        $rate=$d['inquiry_attempts'][$key]??['count'=>0,'until'=>$now+900];
        if ($rate['count']>=5||(!isset($d['inquiry_attempts'][$key])&&count($d['inquiry_attempts'])>=2000)) throw new OverflowException('rate-limit');
        if(count($d['inquiries'])>=500) throw new OverflowException('inbox-full');
        $rate['count']++;$d['inquiry_attempts'][$key]=$rate;
        $d['inquiries'][$id]=$entry+['id'=>$id,'received_at'=>gmdate('c'),'status'=>'new','mail_status'=>'pending'];
        return $d;
    });
    return $id;
}
function rp_inquiry_mail_status(string $id,string $status): void {
    if(!in_array($status,['accepted','failed'],true)) return;
    rp_store(function(array $d) use($id,$status): array {
        if(isset($d['inquiries'][$id])) $d['inquiries'][$id]['mail_status']=$status;
        return $d;
    });
}

function rp_send_login_sms(array $config, string $code): void {
    $key = $config['brevo_api_key'] ?? '';
    $phone = $config['brevo_admin_phone'] ?? '';
    $sender = $config['brevo_sender'] ?? '';
    if (!$key || !preg_match('/^[1-9][0-9]{7,14}$/D', $phone) || !$sender || !function_exists('curl_init')) {
        throw new RuntimeException('SMS verification configuration unavailable');
    }
    $request = curl_init('https://api.brevo.com/v3/transactionalSMS/send');
    curl_setopt_array($request, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'api-key: '.$key],
        CURLOPT_POSTFIELDS => rp_json([
            'sender' => $sender, 'recipient' => $phone, 'type' => 'transactional',
            'content' => "RisePath admin sign-in code: $code. Expires in 5 minutes. Never share this code.",
        ]),
    ]);
    $result = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    if ($result === false || $status < 200 || $status >= 300) {
        throw new RuntimeException('Brevo SMS delivery unavailable');
    }
}
