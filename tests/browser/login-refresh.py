import os
import shutil
from playwright.sync_api import sync_playwright
base = os.environ.get('POS_QA_URL', 'http://127.0.0.1:8000').rstrip('/')
username = os.environ['POS_QA_USERNAME']
password = os.environ['POS_QA_PASSWORD']
wrong = password + '-incorrect'
with sync_playwright() as p:
 b=p.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN') or shutil.which('chromium'),headless=True,args=['--no-sandbox'])
 def setup(js=True):
  c=b.new_context(ignore_https_errors=True,java_script_enabled=js);page=c.new_page();page.set_default_timeout(20000)
  page.goto(base + '/login',wait_until='networkidle');return c,page
 # Reproduce the original failure, now repaired: stale form / lost session cookie.
 c,page=setup();errors=[];page.on('pageerror',lambda e:errors.append(str(e)));posts=[];page.on('request',lambda r:posts.append(r.url) if r.method=='POST' and r.url.endswith('/login') else None)
 c.clear_cookies();page.locator('[name=username]').fill(username);page.locator('[name=password]').fill(password)
 page.evaluate("() => {const form=document.getElementById('loginForm');form.requestSubmit();form.requestSubmit();}")
 page.wait_for_url('**/dashboard');assert len(posts)==1,posts;assert not errors,errors
 print('PASS expired login form: one credential submission reaches dashboard; duplicate clicks blocked')
 c.close()
 # Invalid credentials continue to be rejected visibly.
 c,page=setup();page.locator('[name=username]').fill(username);page.locator('[name=password]').fill(wrong);page.locator('button[type=submit]').click()
 page.wait_for_function("document.body.textContent.includes('These credentials do not match')")
 assert page.url.endswith('/login');assert page.locator('[name=password]').input_value()==''
 print('PASS incorrect password still shows validation error')
 c.close()
 # Failed token refresh must not submit credentials or erase typed fields.
 c,page=setup();posts=[];page.on('request',lambda r:posts.append(r.url) if r.method=='POST' and r.url.endswith('/login') else None)
 page.route('**/login/session',lambda route:route.abort())
 page.locator('[name=username]').fill(username);page.locator('[name=password]').fill(password);page.locator('button[type=submit]').click()
 page.locator('#loginConnectionError').wait_for(state='visible');assert not posts
 assert page.locator('[name=username]').input_value()==username;assert page.locator('[name=password]').input_value()==password;assert page.locator('button[type=submit]').is_enabled()
 page.unroute('**/login/session');page.locator('button[type=submit]').click();page.wait_for_url('**/dashboard');assert len(posts)==1
 print('PASS refresh network failure retains typed credentials and supports retry')
 c.close()
 # Even with JavaScript disabled, the former hidden session error is visible.
 c,page=setup(False);c.clear_cookies();page.locator('[name=username]').fill(username);page.locator('[name=password]').fill(password);page.locator('button[type=submit]').click()
 page.get_by_role('alert').filter(has_text='Your session has expired').wait_for(state='visible')
 print('PASS expiry message is visible for non-JavaScript fallback')
 c.close();b.close()
