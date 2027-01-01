"""Offline release validation: run from any directory with Python 3."""
from html.parser import HTMLParser
from pathlib import Path
from urllib.parse import urlsplit, unquote
import json
import re
import xml.etree.ElementTree as ET

ROOT=Path(__file__).resolve().parents[1]
WEB=ROOT/'public_html'
class Page(HTMLParser):
    def __init__(self,text):
        super().__init__(convert_charrefs=True)
        self.ids=[];self.links=[];self.assets=[];self.h1=0;self.jsonld=[];self.ld=False;self.buf=''
        self.feed(text)
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if a.get('id'): self.ids.append(a['id'])
        if tag=='h1': self.h1+=1
        if tag in ('a','link') and a.get('href'):self.links.append(a['href'])
        if tag in ('img','script') and a.get('src'):self.assets.append(a['src'])
        if tag=='source' and a.get('srcset'):
            self.assets.extend(part.strip().split()[0] for part in a['srcset'].split(','))
        if tag=='form' and a.get('action'):self.links.append(a['action'])
        if tag=='script' and a.get('type')=='application/ld+json': self.ld=True;self.buf=''
    def handle_endtag(self,tag):
        if tag=='script' and self.ld: self.jsonld.append(json.loads(self.buf));self.ld=False
    def handle_data(self,data):
        if self.ld:self.buf+=data

pages={f.name:Page(f.read_text(encoding='utf-8')) for f in WEB.glob('*.html')}
for name,page in pages.items():
    assert page.h1==1,(name,'heading count',page.h1)
    assert len(page.ids)==len(set(page.ids)),(name,'duplicate ids')
    for value in page.links+page.assets:
        path=urlsplit(value)
        if path.scheme or path.netloc:continue
        file=unquote(path.path).lstrip('/') or name
        if file=='/': file='index.html'
        assert (WEB/file).is_file() or (WEB/file).is_dir(),(name,value,'missing local target')
        if path.fragment and file in pages:
            assert unquote(path.fragment) in pages[file].ids,(name,value,'missing anchor')
    if name!='404.html': assert page.jsonld,(name,'missing schema')
index=(WEB/'assets/search-index.js').read_text()
entries=json.loads(index.split('=',1)[1].strip().rstrip(';'))
for entry in entries:
    path=urlsplit(entry['url'])
    assert (WEB/path.path).is_file(),entry
    if path.fragment:assert path.fragment in pages[path.path].ids,entry
sitemap=ET.parse(WEB/'sitemap.xml')
urls=[e.text for e in sitemap.findall('.//{http://www.sitemaps.org/schemas/sitemap/0.9}loc')]
for url in urls:
    assert (WEB/(urlsplit(url).path.lstrip('/') or 'index.html')).is_file(),url
assert not any('admin.php' in u or '404.html' in u for u in urls)
for name in ('risepath-cms-config.example.php','risepath-mail-config.example.php','risepath-cms-core.php','risepath-cms-shell.php'):
    assert (ROOT/name).is_file() and not (WEB/name).exists()
assert "'setup_token' => ''" in (ROOT/'risepath-cms-config.example.php').read_text()
about=(WEB/'about.html').read_text(encoding='utf8')
assert about.count('class="team-card"')==4 and 'id="team"' in about
for name in pages:
    source=(WEB/name).read_text(encoding='utf8')
    title=re.search('<title>(.*?)</title>',source).group(1)
    assert '|' not in title and 'RisePath Development Limited' in title,name
    assert 'risepath-emblem.png' in source and 'Montserrat:wght@400;500;600;700' in source,name
    if name!='404.html':
        assert f'property="og:title" content="{title}"' in source,name
        assert 'RisePath Development Limited' in re.search(r'name="description" content="([^"]+)',source)[1],name
assert len(re.findall(r'data-topic="', (WEB/'index.html').read_text()))==6
print(f'PASS: {len(pages)} HTML pages, {len(entries)} search entries, {len(urls)} sitemap routes; local links, IDs, assets, private file placement and JSON-LD all valid.')

from sitemap import generate, BASE
assert (WEB/'sitemap.xml').read_text(encoding='utf-8')==generate(), 'Run python tests/sitemap.py'
assert (WEB/'robots.txt').read_text().splitlines()==['User-agent: *','Allow: /','Sitemap: '+BASE+'sitemap.xml']
rules=(WEB/'.htaccess').read_text()
assert rules.index(r'RewriteRule ^\.well-known/ - [END]') < rules.index('RewriteCond %{HTTPS}')
assert r'RewriteRule ^sitemap\.xml$ sitemap.php [END]' in rules
assert not re.search(r'HTTP_USER_AGENT|HTTP_REFERER|X-Robots-Tag.*noindex',rules,re.I)
for file in [*WEB.glob('*.html'),*WEB.glob('*.php'),*(WEB/'assets').glob('*.js')]:
    if file.name in {'admin.php','404.html','send-partnership.php'}: continue
    source=file.read_text(encoding='utf8')
    if file.name=='updates.php':
        source=source.replace("$id!==''&&!$post?'noindex,follow':","")
    assert not re.search(r'noindex|session_start\s*\(|HTTP_USER_AGENT|HTTP_REFERER',source,re.I),file.name
print('PASS: crawler access, certificate exception and sitemap coverage.')
