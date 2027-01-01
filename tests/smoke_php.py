"""End-to-end PHP tests using isolated temporary data and a deliberately failing mail transport.
Requires PHP CLI and Python 3. Does not send email or modify real hosting data."""
from pathlib import Path
from tempfile import TemporaryDirectory
import urllib.request, urllib.parse, urllib.error, http.client
import subprocess, time, shutil, socket, json, re, secrets

ROOT=Path(__file__).resolve().parents[1]
if shutil.which('php') is None: raise SystemExit('PHP CLI is required for the integration test.')
class Client:
    def __init__(self,port):self.port=port;self.cookie=''
    def call(self,path,fields=None):
        con=http.client.HTTPConnection('127.0.0.1',self.port,timeout=10)
        headers={'Accept':'application/json' if path.startswith('/send-partnership') else 'text/html'}
        if self.cookie: headers['Cookie']=self.cookie
        if fields is not None: headers['Content-Type']='application/x-www-form-urlencoded'
        con.request('POST' if fields is not None else 'GET',path,urllib.parse.urlencode(fields) if fields is not None else None,headers)
        res=con.getresponse();body=res.read().decode('utf-8')
        for key,val in res.getheaders():
            if key.lower()=='set-cookie' and val.startswith('risepath_admin='): self.cookie=val.split(';',1)[0]
        code=res.status;con.close()
        return code,body
def csrf(body):
    match=re.search(r'name="csrf" value="([^"]+)"',body); assert match,body[:500];return match.group(1)

with TemporaryDirectory(prefix='risepath-tests-') as td:
    root=Path(td);shutil.copytree(ROOT/'public_html',root/'public_html')
    for file in ['risepath-cms-core.php','risepath-cms-shell.php','risepath-team.php','risepath-editor.php','risepath-studio.php','risepath-studio-view.php','risepath-cms-config.example.php','risepath-mail-config.example.php']:
        shutil.copy2(ROOT/file,root/file)
    # Replace only the external transport in the isolated copy. Never send an SMS.
    core=root/'risepath-cms-core.php'
    core.write_text(core.read_text(encoding='utf8').replace('function rp_send_login_sms(', 'function rp_unused_sms(')
                    + "\nfunction rp_send_login_sms(array $config,string $code): void { file_put_contents(__DIR__.'/test-code', $code); }\n", encoding='utf8')
    secret=secrets.token_hex(24)
    cfg=(root/'risepath-cms-config.example.php').read_text().replace("'setup_token' => ''","'setup_token' => '"+secret+"'")
    (root/'risepath-cms-config.php').write_text(cfg)
    with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
    log=(root/'php.log').open('w+')
    process=subprocess.Popen(['php','-d','disable_functions=mail','-d','opcache.enable_cli=0','-d','display_errors=0','-S',f'127.0.0.1:{port}','-t',str(root/'public_html'),str(ROOT/'tests/router.php')],stdout=log,stderr=log)
    try:
        client=Client(port);public=Client(port)
        for _ in range(50):
            try:
                if public.call('/index.html')[0]==200:break
            except OSError:time.sleep(.1)
        else:raise AssertionError('PHP test server did not start')
        assert public.call('/risepath-cms-config.php')[0]==404
        assert public.call('/send-partnership.php')[0]==405
        assert public.call('/content-feed.php')[0]==200
        assert 'No published updates yet' in public.call('/updates.php')[1]
        code,body=client.call('/admin.php');assert code==200 and 'Set up your administrator' in body
        password='LocalTest-'+secrets.token_hex(10)
        code,_=client.call('/admin.php',dict(action='setup',csrf=csrf(body),setup_token=secret,username='release_test',password=password));assert code==303
        code,body=client.call('/admin.php');assert 'Content dashboard' in body
        token=csrf(body)
        assert client.call('/admin.php',dict(action='save',csrf='wrong'))[0]==403
        post=dict(action='save',csrf=token,title='Temporary test project',summary='A temporary test entry for release validation.',body='This temporary test validates private draft and publication states.',type='project',area='environment-climate',status='draft',resource='')
        assert client.call('/admin.php',post)[0]==303
        state=json.loads((root/'risepath-private-data/content.json').read_text());pid=next(iter(state['posts']))
        assert public.call('/updates.php?post='+pid)[0]==404
        assert 'Temporary test project' not in public.call('/content-feed.php')[1]
        post.update(id=pid,status='published')
        assert client.call('/admin.php',post)[0]==303
        code,body=public.call('/updates.php?post='+pid);assert code==200 and 'Temporary test project' in body
        assert pid in public.call('/content-feed.php')[1]
        assert pid in public.call('/sitemap.php')[1]
        assert pid in public.call('/sitemap.xml')[1]
        def submit(who,**fields):
            token=csrf(who.call('/admin.php')[1])
            return who.call('/admin.php',dict(csrf=token,**fields))[0]
        def state_now():
            return json.loads((root/'risepath-private-data/content.json').read_text())
        second=Client(port);editor=Client(port)
        pw=secrets.token_hex(15)
        assert submit(client,action='create_user',role='super',username='second',password=pw)==303
        assert submit(second,action='login',username='second',password=pw)==303
        assert submit(second,action='create_user',role='admin',username='writer',password=pw)==303
        assert submit(editor,action='login',username='writer',password=pw)==303
        assert submit(editor,action='create_user',role='super',username='blocked',password=pw)==403
        assert submit(editor,action='delete',id=pid,confirm='yes')==403
        proposed=dict(post,title='Revised title for review')
        proposed.pop('csrf')
        assert submit(editor,**proposed)==403
        proposed['status']='submit'
        assert submit(editor,**proposed)==303
        assert 'Revised title' not in public.call('/updates.php?post='+pid)[1]
        key,r=next(iter(state_now()['reviews'].items()))
        assert submit(editor,action='approve',review=key,version=r['version'])==403
        assert submit(second,action='return_work',review=key,version=r['version'],note='Improve the title')==303
        assert 'Improve the title' in editor.call('/admin.php')[1]
        assert submit(editor,**proposed)==303
        assert submit(second,action='approve',review=key,version=r['version'])!=303
        assert submit(second,action='approve',review=key,version=state_now()['reviews'][key]['version'])==303
        assert 'Revised title' in public.call('/updates.php?post='+pid)[1]
        url='/admin.php?view=studio'
        view=editor.call(url)[1]
        info=json.loads(re.search(r'id="state">(.*?)</script>',view,re.S)[1])
        params=dict(csrf=info['token'],revision=info['version'],changes=json.dumps({'shared:color:forest':'#234abc'}))
        assert editor.call(url,dict(params,action='publish'))[0]==403
        assert editor.call(url,dict(params,action='submit'))[0]==200
        assert '#234abc' not in public.call('/')[1]
        key,r=next(iter(state_now()['reviews'].items()))
        assert 'Approve and publish' in client.call('/admin.php')[1]
        assert submit(client,action='approve',review=key,version=r['version'])==303
        assert '#234abc' in public.call('/')[1]
        print('PASS: delegated super admin, blocked escalation, post and visual approvals, feedback and stale reviews.')
        post['status']='draft';assert client.call('/admin.php',post)[0]==303
        assert pid not in public.call('/content-feed.php')[1]
        assert public.call('/updates.php?post='+pid)[0]==404
        assert pid not in public.call('/sitemap.xml')[1]
        # Privacy and failure handling: mail intentionally rejects, record remains private.
        valid=dict(full_name='Release Test',work_email='test@example.com',organisation_name='Test Organisation',partner_category='Research Institutions & Universities',thematic_area='Environment and Climate Action',proposal_summary='Temporary integration test of the inquiry inbox.',website_url='')
        assert public.call('/send-partnership.php',{'website_url':'spam'})[0]==200
        assert public.call('/send-partnership.php',dict(valid,work_email='bad'))[0]==422
        code,body=public.call('/send-partnership.php',valid);assert code==200 and json.loads(body)['success']
        state=json.loads((root/'risepath-private-data/content.json').read_text());inquiry=next(iter(state['inquiries'].values()))
        assert inquiry['mail_status']=='failed' and inquiry['organisation_name']=='Test Organisation'
        assert 'Test Organisation' not in public.call('/content-feed.php')[1]
        assert 'Test Organisation' not in public.call('/admin.php?view=inquiries')[1]
        code,body=client.call('/admin.php?view=inquiries');assert code==200 and 'Test Organisation' in body
        assert client.call('/admin.php?view=inquiries',dict(action='inquiry-review',id=inquiry['id'],csrf=csrf(body)))[0]==303
        assert 'Reviewed' in client.call('/admin.php?view=inquiries')[1]
        assert client.call('/admin.php?view=inquiries',dict(action='inquiry-delete',id=inquiry['id'],csrf=csrf(body),confirm='yes'))[0]==303
        assert 'Test Organisation' not in client.call('/admin.php?view=inquiries')[1]
        for _ in range(4):
            assert public.call('/send-partnership.php',valid)[0]==200
        assert public.call('/send-partnership.php',valid)[0]==429
        assert len(json.loads((root/'risepath-private-data/content.json').read_text())['inquiries'])==4
        assert client.call('/admin.php',dict(action='logout',csrf=csrf(body)))[0]==303
        assert 'Sign in' in client.call('/admin.php')[1]
        (root/'risepath-cms-config.php').write_text(cfg.replace("'brevo_sms_enabled' => false","'brevo_sms_enabled' => true"))
        _,body=client.call('/admin.php')
        assert client.call('/admin.php',dict(action='login',csrf=csrf(body),username='release_test',password=password))[0]==303
        _,body=client.call('/admin.php')
        assert 'SMS verification code' in body and 'Content dashboard' not in body
        challenge=csrf(body)
        assert 'Incorrect code' in client.call('/admin.php',dict(action='verify_sms',csrf=challenge,code='000000'))[1]
        code=(root/'test-code').read_text()
        assert client.call('/admin.php',dict(action='verify_sms',csrf=challenge,code=code))[0]==303
        assert 'Content dashboard' in client.call('/admin.php')[1]
        print('PASS: simulated SMS verification and incorrect-code rejection.')
        print('PASS: PHP setup, CSRF, draft/publish/unpublish, public API and sitemap, private inquiry storage despite mail failure, review/delete and logout.')
    except Exception:
        log.flush();log.seek(0);print(log.read());raise
    finally:
        process.terminate();process.wait(timeout=5);log.close()
