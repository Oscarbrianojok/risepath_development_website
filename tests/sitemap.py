"""Generate the tracked fallback from the public HTML inventory."""
from pathlib import Path
from xml.etree import ElementTree as ET

WEB = Path(__file__).resolve().parents[1] / 'public_html'
BASE = 'https://risepathdevelopment.org/'
def generate():
    routes = sorted(p.name for p in WEB.glob('*.html') if p.name not in {'404.html','index.html'})
    root = ET.Element('urlset', xmlns='http://www.sitemaps.org/schemas/sitemap/0.9')
    for route in ['', *routes, 'updates.php']:
        ET.SubElement(ET.SubElement(root,'url'),'loc').text = BASE + route
    ET.indent(root, space='  ')
    return ET.tostring(root,encoding='unicode',xml_declaration=True)+'\n'

if __name__ == '__main__':
    (WEB/'sitemap.xml').write_text(generate(),encoding='utf-8')
