<?php
declare(strict_types=1);

const RP_COLORS = ['forest'=>'#0a2520','emerald'=>'#0f5132','green'=>'#198754','gold'=>'#d97706','surface'=>'#f4f7f6','slate'=>'#1e293b','muted'=>'#53645f','line'=>'#d5ded9'];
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
    if (!$values && !$preview) return $html;
    $doc=new DOMDocument();
    if (!$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)) {
        throw new RuntimeException('Invalid template');
    }
    $doc->removeChild($doc->firstChild);
    $xp=new DOMXPath($doc);
    $css='';
    foreach (RP_COLORS as $name=>$default) {
        $key='shared:color:'.$name;
        $fields[$key]=['color',ucfirst($name),$default];
        if (isset($values[$key])) $css.='--'.$name.':'.$values[$key].';';
    }
    if ($css) $doc->getElementsByTagName('head')->item(0)->appendChild($doc->createElement('style',':root{'.$css.'}'));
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
            if (!empty($values[$key.':background'])) $style.=';background-color:'.$values[$key.':background'].'!important';
            if ($value==='hide') $style.=';display:none!important';
            if ($style!=='') $node->setAttribute('style',$style);
            if ($preview) $node->setAttribute('data-section',$key);
        } elseif ($node->nodeName==='meta') $node->setAttribute('content',$value);
        else $node->firstChild->nodeValue=$value;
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
