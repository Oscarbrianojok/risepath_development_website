<?php
declare(strict_types=1);
ini_set('display_errors','0');
require dirname(__DIR__).'/risepath-cms-core.php';
$id=$_GET['id']??'';
if (!is_string($id)||!preg_match('/^[a-f0-9]{32}\.jpg$/D',$id)) {http_response_code(404);exit;}
foreach (rp_store()['design']??[] as $row) {
    if (in_array('photo.php?id='.$id,$row['live']??[],true)) {
        header('Content-Type: image/jpeg');
        header('Cache-Control: no-cache');
        header('X-Content-Type-Options: nosniff');
        readfile(rp_config()['data_directory'].'/'.$id);
        exit;
    }
}
http_response_code(404);
