"""Read-only production smoke checks. Optional argument: release SHA to await."""
from pathlib import Path
from urllib.request import Request, urlopen
from urllib.error import URLError
from xml.etree import ElementTree as ET
from concurrent.futures import ThreadPoolExecutor
import re, sys, time

BASE='https://risepathdevelopment.org/'
def get(path, agent='Googlebot', method='GET'):
    req=Request(BASE+path,headers={'User-Agent':agent,'Cache-Control':'no-cache'},method=method)
    with urlopen(req,timeout=15) as res:
        assert res.status==200 and res.url==BASE+path,(path,res.status,res.url)
        assert 'noindex' not in res.headers.get('X-Robots-Tag','').lower(),path
        assert not res.headers.get('Set-Cookie'),path
        return res.read()

def check_page(path):
    page=get(path).decode()
    assert 'RisePath Development Limited' in page and '<h1' in page,path
    assert not re.search(r'<meta[^>]+noindex',page,re.I),path

if len(sys.argv)>1:
    end=time.monotonic()+660
    while time.monotonic()<end:
        try:
            if get('risepath-version.txt?check='+str(time.time_ns())).decode().strip()==sys.argv[1]:break
        except URLError:pass
        time.sleep(15)
    else:raise RuntimeError('Namecheap did not serve the expected release within 11 minutes')

assert get('robots.txt').decode().splitlines()==['User-agent: *','Allow: /','Sitemap: '+BASE+'sitemap.xml']
def urls(xml):
    return {e.text for e in ET.fromstring(xml).findall('.//{http://www.sitemaps.org/schemas/sitemap/0.9}loc')}
fallback=urls((Path(__file__).resolve().parents[1]/'public_html/sitemap.xml').read_bytes())
live=urls(get('sitemap.xml'))
assert fallback<=live and all(u.startswith(BASE) and '/admin.php' not in u for u in live)
assert live==urls(get('sitemap.php'))
for agent in ['curl/8.0','Googlebot','Bingbot','facebookexternalhit/1.1','Twitterbot','WhatsApp','LinkedInBot','']:
    get('',agent,'HEAD')
    page=get('',agent)
    assert b'property="og:title"' in page and b'property="og:image"' in page,agent
assert get('assets/social-share.jpg','facebookexternalhit/1.1').startswith(b'\xff\xd8')
with ThreadPoolExecutor(max_workers=3) as pool:
    list(pool.map(check_page,[u[len(BASE):] for u in sorted(live)]))
print('PASS: verified HTTPS, crawler headers, previews, robots and',len(live),'public pages')
