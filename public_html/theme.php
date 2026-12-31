<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: text/css; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
require dirname(__DIR__).'/risepath-cms-core.php';
require dirname(__DIR__).'/risepath-editor.php';
try {
    echo rp_theme_css(rp_store()['design']['shared']['live']??[]);
} catch (Throwable $e) {
    error_log('RisePath: using default palette');
}
