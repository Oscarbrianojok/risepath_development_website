"""Use a disposable website and real Chromium. No production credentials or mail."""
from pathlib import Path
from tempfile import TemporaryDirectory
from playwright.sync_api import sync_playwright
import secrets, shutil, socket, subprocess, time

root=Path(__file__).resolve().parents[1]
with TemporaryDirectory() as folder, sync_playwright() as pw:
    site=Path(folder)
    shutil.copytree(root/'public_html',site/'public_html')
    for f in root.glob('risepath-*.php'):
        if not f.name.endswith('-config.php'):
            shutil.copy(f,site)
    token=secrets.token_hex(24)
    (site/'risepath-cms-config.php').write_text((site/'risepath-cms-config.example.php').read_text().replace("'setup_token' => ''","'setup_token' => '"+token+"'"))
    with socket.socket() as s:
        s.bind(('127.0.0.1',0))
        host='127.0.0.1:'+str(s.getsockname()[1])
    server=subprocess.Popen(['php','-S',host,'-t',str(site/'public_html'),str(root/'tests/router.php')],stderr=subprocess.DEVNULL)
    try:
        browser=pw.chromium.launch()
        page=browser.new_page(reduced_motion='reduce')
        page.set_default_timeout(20000)
        page.route('https://**',lambda r:r.abort())
        page.on('pageerror',lambda e:print('Browser error',e))
        base='http://'+host
        page.goto(base+'/admin.php')
        for name,v in [('setup_token',token),('username','studio_test'),('password',secrets.token_hex(16))]:
            page.locator('[name='+name+']').fill(v)
        page.locator('button[type=submit]').last.click()
        page.locator('a[href*="view=studio"]').first.click()
        page.on('dialog',lambda d:d.accept())
        frame=page.frame_locator('iframe')
        # Wait for the iframe load handler to attach editing controls before clicking.
        page.locator('#field option').first.wait_for(state='attached')
        heading=frame.locator('h1 [data-field]').first
        heading.click()
        assert page.locator('#field').input_value()==heading.get_attribute('data-field')
        page.locator('#controls textarea').fill('New heading & <safe>')
        page.locator('#kind').select_option('section')
        page.locator('input[type=color]').fill('#f3f4f5')
        page.locator('#kind').select_option('color')
        page.locator('input[type=color]').fill('#123456')
        page.locator('#kind').select_option('image')
        page.locator('#field').select_option(index=1)
        page.locator('input[type=file]').set_input_files(str(root/'public_html/assets/hero-640.webp'))
        page.get_by_text('Unsaved changes',exact=True).wait_for()
        def save(action):
            with page.expect_navigation():
                page.locator('[data-action='+action+']').click()
            page.locator('#field option').first.wait_for(state='attached')
        save('draft')
        assert 'New heading' not in page.request.get(base+'/').text()
        assert 'New heading' in frame.locator('h1').inner_text()
        save('publish')
        html=page.request.get(base+'/').text()
        assert 'New heading &amp; &lt;safe&gt;' in html and '--forest:#123456' in html
        assert 'photo.php?id=' in html and 'background-color:#f3f4f5' in html
        url=html.split('photo.php?id=')[1].split('"')[0]
        assert page.request.get(base+'/photo.php?id='+url).headers['content-type']=='image/jpeg'
        for f in (root/'public_html').glob('*.html'):
            response=page.request.get(base+'/'+f.name)
            assert '--forest:#123456' in response.text(),f.name
        assert '--forest:#123456' in page.request.get(base+'/updates.php').text()
        save('restore')
        save('publish')
        assert 'New heading' not in page.request.get(base+'/').text()
        assert page.request.get(base+'/photo.php?id='+url).status==404
        print('PASS: visual editing, draft isolation, image, palette, publishing and restore.')
    finally:
        server.terminate()
        server.wait()
