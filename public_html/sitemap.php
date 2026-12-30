<?php
declare(strict_types=1);
ini_set('display_errors','0');
require dirname(__DIR__).'/risepath-cms-core.php';
header('Content-Type: application/xml; charset=utf-8'); header('Cache-Control: public, max-age=300');
try {$base=rp_config()['site_url'];$posts=rp_public();} catch(Throwable $e){http_response_code(503);exit;}
function xml_escape(string $s):string{return htmlspecialchars($s,ENT_XML1|ENT_QUOTES,'UTF-8');}
echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
foreach(['','about.html','work.html','partnerships.html','updates.php','contact.html','privacy.html',...array_map(fn($p)=>$p.'.html',array_keys(rp_areas()))] as $path) echo '<url><loc>'.xml_escape($base.'/'.$path).'</loc></url>';
foreach($posts as $p) echo '<url><loc>'.xml_escape($base.'/'.rp_url($p)).'</loc><lastmod>'.xml_escape($p['updated_at']).'</lastmod></url>';
echo '</urlset>';
