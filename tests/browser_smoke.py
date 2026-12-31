"""Offline browser regression checks. Requires playwright and its Chromium browser.
Run from any directory. All API responses are mocked; no real enquiry is sent."""
from functools import partial
from http.server import ThreadingHTTPServer, SimpleHTTPRequestHandler
from pathlib import Path
from threading import Thread
from playwright.sync_api import sync_playwright

ROOT=Path(__file__).resolve().parents[1]
server=ThreadingHTTPServer(('127.0.0.1',0),partial(SimpleHTTPRequestHandler,directory=str(ROOT/'public_html')))
Thread(target=server.serve_forever,daemon=True).start()
base=f'http://127.0.0.1:{server.server_port}'
try:
    with sync_playwright() as p:
        browser=p.chromium.launch()
        page=browser.new_page(viewport={'width':1440,'height':900},reduced_motion='reduce')
        errors=[]
        page.on('pageerror',lambda e:errors.append(str(e)))
        page.route('**/content-feed.php',lambda r:r.fulfill(content_type='application/json',body='{"entries":[]}'))
        page.route('https://fonts.googleapis.com/**',lambda r:r.abort())
        page.route('https://fonts.gstatic.com/**',lambda r:r.abort())
        for width in [320,375,768,1024,1440]:
            page.set_viewport_size({'width':width,'height':900})
            for name in sorted(path.name for path in (ROOT/'public_html').glob('*.html') if path.name!='404.html'):
                page.goto(base+'/'+name,wait_until='domcontentloaded')
                page.wait_for_function("document.documentElement.classList.contains('js')")
                overflow=page.evaluate('({viewport:document.documentElement.clientWidth,scroll:document.documentElement.scrollWidth})')
                assert overflow['scroll']<=overflow['viewport']+1,(name,width,overflow)
            print(f'PASS: responsive layout at {width}px')
        page.set_viewport_size({'width':1440,'height':900});page.goto(base+'/index.html')
        page.locator('#home-focus').select_option('economy')
        assert page.locator('#home-topic-grid article:not([hidden])').count()==2
        page.locator('#home-focus').select_option('all')
        assert page.locator('#home-topic-grid article:not([hidden])').count()==6
        page.locator('.search-trigger').click();page.locator('#site-query').fill('RisePath')
        assert page.locator('.search-result strong').first.inner_text()=='RisePath Development Limited'
        page.locator('#site-query').fill('solar')
        assert page.locator('.search-result').count()>=1
        page.keyboard.press('Escape')
        assert not page.locator('#site-search').evaluate('(element)=>element.open')
        page.goto(base+'/work.html?category=community')
        page.wait_for_function("document.documentElement.classList.contains('js')")
        assert page.locator('#topic-grid article:not([hidden])').count()==2
        page.goto(base+'/partnerships.html?area=Green%20Economy%20and%20Renewable%20Energy#inquiry')
        page.wait_for_function("document.documentElement.classList.contains('js')")
        assert page.locator('#thematic-area').input_value()=='Green Economy and Renewable Energy'
        page.route('**/send-partnership.php',lambda r:r.fulfill(status=200,content_type='application/json',body='{"success":true,"message":"Test inquiry received."}'))
        page.locator('#full-name').fill('Test Person')
        page.locator('#work-email').fill('test@example.com')
        page.locator('#organisation').fill('Test Organisation')
        page.locator('#partner-category').select_option('Research Institutions & Universities')
        page.locator('#proposal').fill('This is a mocked browser test of the partnership form.')
        page.locator('#submit-button').click()
        page.wait_for_function("document.querySelector('#form-status').textContent.includes('Test inquiry received')")
        assert page.locator('#full-name').input_value()==''
        assert page.locator('#thematic-area').input_value()=='Green Economy and Renewable Energy'
        page.set_viewport_size({'width':375,'height':812});page.goto(base+'/index.html')
        page.locator('.menu-toggle').click()
        assert page.locator('.menu-toggle').get_attribute('aria-expanded')=='true'
        page.keyboard.press('Escape')
        assert page.locator('.menu-toggle').get_attribute('aria-expanded')=='false'
        assert not errors,errors
        browser.close()
        print('PASS: thematic filters, site search, inquiry selection and mocked submission, mobile menu, no uncaught JS errors.')
finally:
    server.shutdown()
