"""Integration checks against a disposable copy, never the real site or credentials.
Python 3.10+: python tests/security_regression.py --php /path/to/php --ini /path/to/php.ini
"""
from pathlib import Path
import argparse, http.client, json, os, re, shutil, subprocess, tempfile, time
from urllib.parse import urlencode

parser = argparse.ArgumentParser()
parser.add_argument('--php', default='php')
parser.add_argument('--ini')
parser.add_argument('--port', type=int, default=8765)
args = parser.parse_args()
php = [str(Path(args.php).resolve())] if Path(args.php).is_file() else [args.php]
if args.ini: php += ['-c', str(Path(args.ini).resolve())]
repo = Path(__file__).resolve().parents[1]
password = 'local-fixture-password-42'
checks = 0

def check(condition, label):
    global checks
    assert condition, label
    checks += 1
    print('PASS', label)

class Browser:
    def __init__(self): self.cookie = ''
    def request(self, path='/', fields=None, headers=None):
        connection = http.client.HTTPConnection('127.0.0.1', args.port, timeout=10)
        request_headers = {'User-Agent':'CMS regression', 'Cookie':self.cookie}
        request_headers.update(headers or {})
        data = None
        if fields is not None:
            data = urlencode(fields)
            request_headers['Content-Type'] = 'application/x-www-form-urlencoded'
        connection.request('POST' if fields is not None else 'GET', path, data, request_headers)
        response = connection.getresponse()
        result = (response.status, dict(response.getheaders()), response.read())
        if 'Set-Cookie' in result[1]: self.cookie = result[1]['Set-Cookie'].split(';',1)[0]
        connection.close()
        return result
    def csrf(self):
        status, headers, body = self.request('/admin')
        assert status == 200, body
        return re.search(rb'data-csrf="([a-f0-9]+)"', body)[1].decode()

with tempfile.TemporaryDirectory(prefix='cms-security-') as temporary:
    base = Path(temporary)
    site = base/'site'; private = base/'private'
    shutil.copytree(repo, site, ignore=shutil.ignore_patterns('.git','config.ini','__pycache__'))
    env = dict(os.environ, CMS_DATA_DIR=str(private), CMS_CONFIG=str(site/'config.ini'))
    subprocess.run(php+[str(site/'tools/setup.php')], input=password+'\n', text=True, env=env, check=True, capture_output=True)
    check('adminpass=' not in (site/'config.ini').read_text() and password not in (site/'config.ini').read_text(), 'configuration contains no plaintext password')
    shutil.copy2(site/'img/me.jpg', site/'_thoughts/picture.jpg')
    (site/'_thoughts/secret.php').write_text('<?php echo "not-public";')
    (site/'_thoughts/welcome.post.meta').write_text('title="Welcome"\n[comments]\n0="author=Old+reader&text=Legacy+comment&ts=1700000000&ip=192.0.2.1"\n')
    log = (base/'server.log').open('w')
    server = subprocess.Popen(php+['-d','display_errors=0','-S',f'127.0.0.1:{args.port}','-t',str(site),str(site/'router.php')], cwd=site, env=env, stdout=log, stderr=log)
    try:
        browser = Browser()
        for attempt in range(30):
            if server.poll() is not None: raise RuntimeError((base/'server.log').read_text())
            try: status, headers, body = browser.request(); break
            except OSError: time.sleep(.1)
        check(status==200 and b'Welcome' in body, 'homepage works')
        check('HttpOnly' in headers.get('Set-Cookie','') and 'SameSite=Strict' in headers.get('Set-Cookie',''), 'session cookie flags')
        check("script-src 'self'" in headers.get('Content-Security-Policy','') and "object-src 'none'" in headers.get('Content-Security-Policy',''), 'CSP blocks inline scripts and plugins')
        check(b'http://' not in body and b'jquery' not in body, 'page has no remote HTTP dependencies')
        token = browser.csrf()
        for path in ['/config.ini','/config.example.ini','/.git/config','/security.php','/tools/setup.php','/_thoughts/welcome.post','/thoughts/secret.php','/thoughts/section.ini','/thoughts/..%2fconfig.ini','/thoughts/%2e%2e%5cconfig.ini','/thoughts/%252e%252e%252fconfig.ini']:
            check(browser.request(path)[0] == 404, 'blocked '+path)
        check(browser.request('/',headers={'Host':'untrusted.example'})[0]==403, 'non-local HTTP host denied')
        check(browser.request('/admin?adminLogin[password]=anything')[0]==405, 'GET login denied')
        check(browser.request('/admin', {'adminLogin[password]':password})[0]==403, 'login without CSRF denied')
        check(browser.request('/admin', {'adminLogin[password]':password,'csrf':'wrong'})[0]==403, 'wrong CSRF denied')
        check(browser.request('/thoughts/welcome.post', {'addComment[text]':'hello','csrf':token})[0]==403, 'anonymous comments denied server-side')
        fake = Browser(); fake.cookie='admin=fake; username=Injected; captcha_current=fake; captcha_response=fake'
        check(b'data-authenticated="0"' in fake.request()[2], 'legacy cookies do not grant authentication')
        check(browser.request('/thoughts/picture.jpg?width=9999999&height=9999999')[0]==400, 'oversized thumbnail rejected before allocation')
        s,h,b=browser.request('/thoughts/picture.jpg?width=200&height=150')
        check(s==200 and h['Content-Type']=='image/jpeg' and b[:2]==b'\xff\xd8', 'allowed thumbnail works')
        check(browser.request('/thoughts?redirect[url]=http://example.com')[0]==400, 'external redirect operation removed')
        s,h,b=browser.request('/thoughts/welcome.post?getComments=1')
        check(s==200 and h['Content-Type'].startswith('application/json') and 'ip' not in json.loads(b)[0], 'legacy comments preserved without IP disclosure')

        def challenge(identifier):
            status, headers, image = browser.request('/captcha?challenge='+identifier)
            check(status == 200 and image.startswith(b'\x89PNG'), 'CAPTCHA image loads')
            fixture = private/'sessions'/('sess_'+browser.cookie.split('=',1)[1])
            return re.search(identifier + r'";a:2:\{s:6:"answer";s:6:"([a-z0-9]+)"',fixture.read_text())[1]

        first, second = 'a'*32, 'b'*32
        answer = challenge(first)
        challenge(second)
        check(browser.request('/auth', {'csrf':token,'challenge':second,'username':'Reader','captcha':'wrong'})[0]==403, 'wrong answer rejected independently')
        username = '<b>Reader</b>'
        fields = {'csrf':token,'username':username,'captcha':' '.join(answer.upper()),'challenge':first}
        check(browser.request('/auth', dict(fields, username='Admin'))[0]==400, 'reserved name rejected separately')
        check(browser.request('/auth', fields)[0]==200, 'earlier tab accepts spaced uppercase answer after another challenge')
        check(browser.request('/auth', fields)[0]==403, 'CAPTCHA cannot be replayed')
        markup = '<b>plain comment text</b>'
        check(browser.request('/thoughts/welcome.post', {'csrf':token,'addComment[text]':markup,'addComment[author]':'Admin'})[0]==200, 'authenticated comment succeeds on PHP 8')
        s,h,b=browser.request('/thoughts/welcome.post?getComments=1')
        rows=json.loads(b)
        check(rows[-1]['text']==markup and rows[-1]['author']==username and b'<b>' not in b, 'JSON encodes markup and author comes from session')
        check(b'data-username="&lt;b&gt;Reader&lt;/b&gt;"' in browser.request()[2], 'username safely escaped in page')
        check(browser.request('/thoughts/welcome.post', {'csrf':token,'addComment[text]':'x'*4001})[0]==400, 'comment length bounded')
        check(browser.request('/thoughts/welcome.post', {'csrf':'wrong','addComment[text]':'x'})[0]==403, 'comment CSRF enforced')
        for _ in range(4): check(browser.request('/thoughts/welcome.post', {'csrf':token,'addComment[text]':'rate fixture'})[0]==200, 'comment accepted within rate limit')
        check(browser.request('/thoughts/welcome.post', {'csrf':token,'addComment[text]':'too many'})[0]==429, 'comment rate limit enforced')
        session_file = private/'sessions'/('sess_'+browser.cookie.split('=',1)[1])
        session_file.write_text(re.sub(r'seen\|i:\d+;', 'seen|i:1;', session_file.read_text()))
        check(b'data-authenticated="0"' in browser.request()[2], 'idle visitor session expires')
        check(browser.request('/thoughts/welcome.post', {'csrf':token,'addComment[text]':'expired'})[0]==403, 'expired session cannot reuse its old CSRF token')

        worker = base/'storage-worker.php'
        worker.write_text('<?php require $argv[1]; for ($i=0; $i<10; $i++) { updateJson($argv[2], function (&$rows) { $rows[] = "entry"; }); }')
        storage_path=private/'concurrent-fixture.json'
        workers=[subprocess.Popen(php+[str(worker),str(site/'security.php'),str(storage_path)],stdout=subprocess.PIPE,stderr=subprocess.PIPE) for _ in range(4)]
        for worker_process in workers:
            out,err=worker_process.communicate(timeout=20)
            assert worker_process.returncode==0,err
        check(len(json.loads(storage_path.read_text()))==40, 'concurrent atomic storage updates preserve all entries')

        admin = Browser(); admin_token=admin.csrf(); before=admin.cookie
        check(admin.request('/admin', {'csrf':admin_token,'adminLogin[password]':password})[0]==303, 'administrator login works')
        check(admin.cookie!=before, 'session ID rotates at login')
        token2=admin.csrf(); authenticated_cookie=admin.cookie
        check(b'Signed in as administrator' in admin.request('/admin')[2], 'administrator authorization')
        check(admin.request('/admin?adminLogout=1')[0]==405, 'GET logout denied')
        check(admin.request('/admin', {'csrf':token2,'adminLogout':'1'})[0]==303, 'POST logout works')
        replay = Browser(); replay.cookie=authenticated_cookie
        check(b'Signed in as administrator' not in replay.request('/admin')[2], 'logged-out session is revoked')
        old = Browser(); old.cookie=before
        check(b'Signed in as administrator' not in old.request('/admin')[2], 'pre-login session cannot become admin')
        token2=admin.csrf()
        check(admin.request('/admin', {'csrf':token2,'adminLogin[password]':password})[0]==303, 'second administrator login')
        subprocess.run(php+[str(site/'tools/setup.php')], input='changed-fixture-password-42\n', text=True, env=env, check=True, capture_output=True)
        check(b'Signed in as administrator' not in admin.request('/admin')[2], 'password change revokes old administrator sessions')
        for _ in range(3): check(admin.request('/admin', {'csrf':admin.csrf(),'adminLogin[password]':'incorrect'})[0]==401, 'incorrect password denied')
        check(admin.request('/admin', {'csrf':admin.csrf(),'adminLogin[password]':'incorrect'})[0]==429, 'login throttling survives session changes')
        check('innerHTML' not in (site/'site.js').read_text() and 'eval(' not in (site/'site.js').read_text(), 'frontend does not parse visitor HTML or eval JSON')
        print(f'Completed {checks} checks.')
    finally:
        server.terminate(); server.wait(timeout=10); log.close()
