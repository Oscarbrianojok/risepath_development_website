<?php
// Used only by tests/smoke_php.py on an isolated loopback PHP development server.
// Emulates the HTTPS server flag for secure-session tests. Never deploy this file.
if (PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)) { http_response_code(403);exit; }
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(in_array($path,['/admin.php','/updates.php','/content-feed.php','/sitemap.php','/send-partnership.php'],true)){
    $_SERVER['HTTPS']='on';
    require $_SERVER['DOCUMENT_ROOT'].$path;
    return true;
}
return false;
