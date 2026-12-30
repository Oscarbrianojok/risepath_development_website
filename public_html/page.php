<?php
declare(strict_types=1);
ini_set('display_errors','0');
require dirname(__DIR__).'/risepath-cms-core.php';
require dirname(__DIR__).'/risepath-editor.php';
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$page=$path==='/'?'index.html':ltrim((string)$path,'/');
if (!in_array($page,rp_pages(),true) || isset($_SERVER['REDIRECT_STATUS']) && $_SERVER['REDIRECT_STATUS']==404) {
    http_response_code(404);
    $page='404.html';
}
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-cache, must-revalidate');
echo rp_public_html(file_get_contents(__DIR__.'/'.$page),$page);
