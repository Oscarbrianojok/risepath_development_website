<?php
declare(strict_types=1);

// The stylesheet is also the source of truth for the editor's reset values.
function rp_palette(): array {
    static $defaults;
    if (!isset($defaults)) {
        $css=file_get_contents(__DIR__.'/public_html/assets/palette.css');
        preg_match_all('/--([a-z]+):\s*(#[a-f0-9]{6});/i',$css,$pairs);
        $defaults=array_combine($pairs[1],$pairs[2]);
    }
    return $defaults;
}
function rp_theme_css(array $values): string {
    $css='';
    foreach (rp_palette() as $name=>$default) {
        $v=$values['shared:color:'.$name]??null;
        if (is_string($v) && preg_match('/^#[a-f0-9]{6}$/iD',$v)) $css.='--'.$name.':'.$v.';';
    }
    return $css===''?'':':root{'.$css.'}';
}
function rp_pages(): array {
    return array_map('basename', glob(__DIR__.'/public_html/*.html'));
}
function rp_design(array $data, string $page, bool $draft=false): array {
    $site=$data['design']??[];
    $result=[];
    foreach (['shared',$page] as $scope) {
        $row=$site[$scope]??[];
        $result+=($draft?$row['draft']??null:null)??$row['live']??[];
    }
    return $result;
}
// Only trusted source templates define elements. Editors supply plain values, never HTML.
function rp_render(string $html,string $page,array $values,array &$fields,bool $preview=false): string {
    $surface=$values['shared:color:surface']??rp_palette()['surface'];
    $html=str_replace('</head>','<meta name="theme-color" content="'.rp_e($surface).'"></head>',$html);
    if (!$values && !$preview) return $html;
    $doc=new DOMDocument();
    if (!$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)) {
        throw new RuntimeException('Invalid template');
    }
    $doc->removeChild($doc->firstChild);
    $xp=new DOMXPath($doc);
    $labels=['forest'=>'Heading and button text','green'=>'Green accents and buttons','surface'=>'Background and content',
        'slate'=>'Body text','muted'=>'Secondary text','emerald'=>'Links','gold'=>'Focus and highlights','line'=>'Borders','error'=>'Error text'];
    foreach (rp_palette() as $name=>$default) {
        $fields['shared:color:'.$name]=['color',$labels[$name]??ucfirst($name),$default];
    }
    $css=rp_theme_css($values);
    if ($css) $doc->getElementsByTagName('head')->item(0)->appendChild($doc->createElement('style',$css));
    $counts=[];
    $nodes=$xp->query('//body//text()[normalize-space() and not(ancestor::script or ancestor::style or ancestor::option or ancestor::textarea or ancestor::svg or ancestor::noscript)] | //body//img | //body//a[@href] | //main/section | //head/title | //head/meta[@name="description"]');
    foreach (iterator_to_array($nodes) as $node) {
        $area=$xp->evaluate('boolean(ancestor-or-self::header)',$node)?'header':($xp->evaluate('boolean(ancestor-or-self::footer)',$node)?'footer':'page');
        if ($area==='page' && $page==='updates.php') continue;
        $scope=$area==='page'||$page==='404.html'?$page:'shared';
        $kind=match($node->nodeName){'img'=>'image','a'=>'link','section'=>'section','title','meta'=>'seo',default=>'text'};
        $original=match($kind){
            'image'=>$node->getAttribute('src'),'link'=>$node->getAttribute('href'),
            'section'=>'show','seo'=>$node->nodeName==='meta'?$node->getAttribute('content'):$node->textContent,
            default=>trim($node->nodeValue)
        };
        if ($original==='' || ($kind==='link' && str_starts_with($original,'#'))) continue;
        $base=$scope.':'.$area.':'.$kind.':'.substr(hash('sha256',$kind==='section'?$node->getAttribute('class').$node->getAttribute('id'):$original),0,16);
        $counts[$base]=($counts[$base]??0)+1;
        $key=$base.':'.$counts[$base];
        $label=match($kind){
            'image'=>$node->getAttribute('alt')?:basename($original),
            'section'=>trim($node->getElementsByTagName('h2')->item(0)?->textContent??$node->getAttribute('class')),
            'seo'=>$node->nodeName==='title'?'Page title':'Search description',
            default=>$original
        };
        $fields[$key]=[$kind,ucfirst($area).' · '.$label,$original];
        $value=$values[$key]??$original;
        if ($kind==='text') {
            $node->nodeValue=str_replace($original,$value,$node->nodeValue);
            if ($preview) {
                $span=$doc->createElement('span');
                $span->setAttribute('data-field',$key);
                $node->parentNode->replaceChild($span,$node);
                $span->appendChild($node);
            }
        } elseif ($kind==='image') {
            $alt=$node->getAttribute('alt');
            $fields[$key.':alt']=['alt','Image description · '.$label,$alt];
            $node->setAttribute('alt',$values[$key.':alt']??$alt);
            if ($preview) $node->setAttribute('data-field',$key);
            if ($preview || $value!==$original) {
                $node->removeAttribute('srcset');
                if ($node->parentNode->nodeName==='picture') {
                    foreach(iterator_to_array($node->parentNode->getElementsByTagName('source')) as $src) $src->parentNode->removeChild($src);
                }
                $node->setAttribute('src',$value);
            }
        } elseif ($kind==='link') {
            $node->setAttribute('href',$value);
            if ($preview) $node->setAttribute('data-link',$key);
        } elseif ($kind==='section') {
            $fields[$key.':background']=['background','Background - '.$label,''];
            $style=$node->getAttribute('style');
            if (!empty($values[$key.':background'])) $style.=';background-color:'.$values[$key.':background'].'!important;--hero-paper:'.$values[$key.':background'];
            if ($value==='hide') $style.=';display:none!important';
            if ($style!=='') $node->setAttribute('style',$style);
            if ($preview) $node->setAttribute('data-section',$key);
        } elseif ($node->nodeName==='meta') $node->setAttribute('content',$value);
        else $node->firstChild->nodeValue=$value;
    }
    // Stable profile IDs keep portraits attached when a name or role is edited.
    foreach ($xp->query('//article[@class="team-card"]') as $card) {
        $person=trim($card->getElementsByTagName('h3')->item(0)->textContent);
        $key=$page.':portrait:'.$card->getAttribute('id');
        $fields[$key]=['image','Team photo - '.$person,''];
        $fields[$key.':alt']=['alt','Image description - '.$person,$person];
        $url=$values[$key]??'';
        if (!$preview && !$url) continue;
        $img=$doc->createElement('img');
        $img->setAttribute('class','team-portrait');
        $img->setAttribute('alt',$values[$key.':alt']??$person);
        $img->setAttribute('width','112');
        $img->setAttribute('height','112');
        $img->setAttribute('loading','lazy');
        if ($preview) $img->setAttribute('data-field',$key);
        if ($url) $img->setAttribute('src',$url);
        else $img->setAttribute('hidden','');
        $card->insertBefore($img,$card->firstChild);
    }
    if (!$preview && $page!=='updates.php') {
        $title=$doc->getElementsByTagName('title')->item(0);
        $name=trim(str_replace('|',',',$title->textContent));
        if (!str_contains($name,'RisePath Development Limited')) $name.=', RisePath Development Limited';
        $title->textContent=$name;
        $description=$xp->evaluate('string(//meta[@name="description"]/@content)');
        foreach ($xp->query('//meta[@property="og:title" or @name="twitter:title"]') as $tag) $tag->setAttribute('content',$name);
        foreach ($xp->query('//meta[@property="og:description" or @name="twitter:description"]') as $tag) $tag->setAttribute('content',$description);
        foreach ($xp->query('//script[@type="application/ld+json"]') as $script) {
            $schema=json_decode($script->textContent,true,512,JSON_THROW_ON_ERROR);
            $sync=static function(array &$item) use($name,$description) {
                if (in_array($item['@type']??'',['WebPage','AboutPage','ContactPage','CollectionPage'],true)) {
                    $item['name']=$name;
                    $item['description']=$description;
                }
            };
            if (isset($schema['@graph'])) {
                foreach ($schema['@graph'] as &$item) $sync($item);
                unset($item);
            } else $sync($schema);
            $script->textContent=rp_json($schema);
        }
    }
    if ($preview) {
        foreach(iterator_to_array($doc->getElementsByTagName('script')) as $script) $script->parentNode->removeChild($script);
    }
    return $doc->saveHTML();
}
function rp_public_html(string $html,string $page): string {
    try {
        $fields=[];
        return rp_render($html,$page,rp_design(rp_store(),$page),$fields);
    } catch(Throwable $e) {
        error_log('RisePath page rendering failed: '.$e->getMessage());
        return $html;
    }
}
