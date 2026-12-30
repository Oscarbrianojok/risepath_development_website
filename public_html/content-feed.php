<?php
declare(strict_types=1);
ini_set('display_errors','0');
require dirname(__DIR__).'/risepath-cms-core.php';
header('Content-Type: application/json; charset=utf-8');header('X-Robots-Tag: noindex');header('Cache-Control: no-cache, must-revalidate');
if ($_SERVER['REQUEST_METHOD']!=='GET') {http_response_code(405);header('Allow: GET');echo '{"entries":[]}';exit;}
try {
    $entries=[];
    foreach(array_slice(rp_public(),0,200) as $p) $entries[]=['title'=>$p['title'],'summary'=>$p['summary'],'label'=>rp_types()[$p['type']],'keywords'=>$p['area']!==''?rp_areas()[$p['area']]:'','url'=>rp_url($p),'date'=>rp_date($p['published_at'])];
    echo rp_json(['entries'=>$entries]);
} catch(Throwable $e){error_log('RisePath feed: '.$e->getMessage());http_response_code(503);echo '{"entries":[]}';}
