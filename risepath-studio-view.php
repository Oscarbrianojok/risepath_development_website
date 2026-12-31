<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Website editor, RisePath Development Limited</title><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&amp;display=swap"><link rel="stylesheet" href="assets/studio.css?v=9"><link rel="stylesheet" href="theme.php"><link rel="icon" href="assets/risepath-emblem.png"></head>
<body>
<header><a href="admin.php">&larr; Dashboard</a><strong>Website editor</strong>
<span id="status" role="status"><?=!$super&&$proposal?rp_e($proposal['status']):($draft?'Draft saved':'Published version')?></span>
<button data-action="draft">Save draft</button><?php if($super): ?><button data-action="publish" class="primary">Publish</button><?php else: ?><button data-action="submit" class="primary">Submit for approval</button><?php endif; ?></header>
<main><aside>
<label>Website page<select id="page"><?php foreach ($pages as $name): ?>
<option value="<?=$name?>" <?=$name===$page?'selected':''?>><?=rp_e($name==='index.html'?'Home':ucwords(str_replace('-',' ',basename($name,'.html'))))?><?=($super?isset($data['design'][$name]['draft']):isset($data['reviews'][hash('sha256',rp_user().'|page|'.$name)]))?' - Draft':''?></option>
<?php endforeach; ?></select></label>
<p>Click text or a photo in the preview, or choose a field below. Header, footer and palette changes apply across the site.</p>
<label>Edit<select id="kind"><option value="text">Text &amp; headings</option><option value="image">Photos &amp; logos</option><option value="link">Links &amp; buttons</option><option value="section">Section visibility</option><option value="color">Site colours</option><option value="seo">Page title &amp; description</option></select></label>
<label>Field<select id="field"></select></label>
<div id="controls"></div>
<button id="reset">Reset field to original</button>
<hr>
<button data-action="discard">Discard draft</button>
<?php if($previous): ?><button data-action="restore">Load previous version as draft</button><?php endif; ?>
<p><?=$super?'Publish updates this page and any shared draft. Other page drafts remain private.':'Your draft is private. Submit it for a super admin to review. Saving again withdraws it from review.'?></p>
</aside>
<section><nav><button id="desktop" aria-pressed="true">Desktop</button><button id="mobile" aria-pressed="false">Mobile</button><a href="<?=rp_e($page)?>" target="_blank" rel="noopener">View live &nearr;</a></nav>
<iframe title="Page preview" sandbox="allow-same-origin"></iframe></section></main>
<script type="application/json" id="state"><?=rp_json(compact('portraits','fields','values','preview','token','version'))?></script>
<script src="assets/studio.js?v=9"></script></body></html>