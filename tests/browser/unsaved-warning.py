import os
import shutil
from playwright.sync_api import sync_playwright
base=os.environ.get('POS_QA_URL', 'http://127.0.0.1:8000').rstrip('/')
username=os.environ['POS_QA_USERNAME']
password=os.environ['POS_QA_PASSWORD']
receipt=os.environ['POS_QA_RECEIPT']
with sync_playwright() as p:
 b=p.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN') or shutil.which('chromium'),headless=True,args=['--no-sandbox'])
 page=b.new_page(ignore_https_errors=True,viewport={'width':1280,'height':1000});page.set_default_timeout(20000)
 errors=[];native=[];page.on('pageerror',lambda e:errors.append(str(e)));page.on('dialog',lambda d:(native.append(d.type),d.accept()))
 page.goto(base + '/login');page.locator('[name=username]').fill(username);page.locator('[name=password]').fill(password);page.locator('button[type=submit]').click();page.wait_for_url('**/dashboard')
 def ready():page.wait_for_function('!!window.UnsavedChanges')
 def nav(name):page.locator('.navbar-nav').get_by_role('link',name=name,exact=True).click()
 def leave():page.locator('#unsavedDialog').wait_for(state='visible');page.locator('#unsavedLeave').click()
 page.goto(base + '/pos');ready();nav('Receipts');page.wait_for_url('**/receipts');assert not page.locator('#unsavedDialog').is_visible()
 page.goto(base + '/pos');ready();page.locator('.product-card').first.click();nav('Exchange')
 page.locator('#unsavedDialog').wait_for(state='visible');assert page.evaluate("document.activeElement.id")=='unsavedStay'
 page.locator('#unsavedStay').click();assert page.url.endswith('/pos');assert page.locator('#count').inner_text()=='1 items'
 nav('Exchange');leave();page.wait_for_url('**/exchange');assert not native,native
 # Restored values survive Keep editing; receipt lookup also warns.
 page.goto(base + '/exchange?receipt='+receipt);ready();page.locator('.return-qty').first.fill('1')
 nav('Receipts');page.locator('#unsavedStay').click();assert page.locator('.return-qty').first.input_value()=='1'
 page.locator('#lookupForm button[type=submit],#lookupForm button:not([type])').click();leave();page.wait_for_load_state('networkidle');assert page.locator('.return-qty').first.input_value()==''
 # Product form: untouched upload controls must not cause false warnings.
 page.goto(base + '/products/create');ready();page.get_by_role('link',name='Cancel',exact=True).click();page.wait_for_url('**/products')
 page.goto(base + '/products/create');ready();page.locator('[name=p_name]').fill('UNSAVED QA PRODUCT');nav('Dashboard')
 page.locator('#unsavedStay').click();assert page.locator('[name=p_name]').input_value()=='UNSAVED QA PRODUCT'
 page.locator('[name=p_name]').fill('');nav('Dashboard');page.wait_for_url('**/dashboard')
 # Modal cancel must protect a typed restock quantity; Discard allows closing.
 page.goto(base + '/products');ready();page.locator('#listView').get_by_role('button',name='Restock',exact=True).first.click();page.locator('#restockModal').wait_for(state='visible')
 page.locator('#restockForm [name=quantity]').fill('7');page.locator('#restockModal').get_by_role('button',name='Cancel',exact=True).click()
 page.locator('#unsavedStay').click();assert page.locator('#restockModal').is_visible();assert page.locator('#restockForm [name=quantity]').input_value()=='7'
 page.locator('#restockModal').get_by_role('button',name='Cancel',exact=True).click();leave();page.locator('#restockModal').wait_for(state='hidden')
 nav('Dashboard');page.wait_for_url('**/dashboard')
 # Saving the form itself must not prompt or lose its posted data (mock response).
 page.goto(base + '/products/create');ready();page.locator('[name=p_name]').fill('QA save form');page.locator('[name=cost_price]').fill('10');page.locator('[name=selling_price]').fill('20');page.locator('[name=p_quantity]').fill('1')
 posts=[]
 def save(route):
  posts.append(route.request.post_data or '');route.fulfill(status=303,headers={'location':'/products'},body='')
 page.route('**/products',lambda route:save(route) if route.request.method=='POST' else route.continue_())
 page.get_by_role('button',name='Save',exact=True).click();page.wait_for_url('**/products');assert len(posts)==1 and 'QA save form' in posts[0]
 assert not native,native
 # A pending AJAX checkout blocks leaving; a successful save clears the guard.
 page.goto(base + '/pos');ready();page.locator('.product-card').first.click();page.locator('#charge').click();page.locator('#payModal').wait_for(state='visible');page.locator('#payExact').click()
 pending=[];page.route('**/pos/checkout',lambda route:pending.append(route));page.evaluate('window.printSilently=()=>{}');page.locator('#proceed').click();page.wait_for_function('checkoutPending')
 page.evaluate('document.querySelector(\'.navbar-nav a[href$="/exchange"]\').click()')
 page.locator('#unsavedDialog').wait_for(state='visible');assert page.locator('#unsavedTitle').inner_text()=='Saving in progress';assert page.locator('#unsavedLeave').is_hidden();page.locator('#unsavedStay').click()
 pending[0].fulfill(status=200,json={'receipt_url':'/unused-test-receipt'})
 page.wait_for_function('!checkoutPending && cart.length===0');page.locator('#cfmOk').click();page.locator('#confirmModal').wait_for(state='hidden');nav('Receipts');page.wait_for_url('**/receipts');assert not native,native
 # Leaving a draft before an existing destructive-action confirmation must not
 # execute either action on Keep editing or cause a second browser warning.
 page.goto(base + '/events');ready();page.locator('form[data-unsaved] [name=name]').fill('QA unsaved event')
 delete=page.get_by_role('button',name='Delete',exact=True).first
 delete.click();page.locator('#unsavedStay').click();assert not page.locator('#confirmModal').is_visible()
 delete.click();leave();page.locator('#confirmModal').wait_for(state='visible');page.locator('#cfmCancel').click();page.locator('#confirmModal').wait_for(state='hidden')
 delete.click();leave();page.locator('#confirmModal').wait_for(state='visible')
 deleted=[]
 def remove(route):deleted.append(route.request.url);route.fulfill(status=303,headers={'location':'/events'},body='')
 page.route('**/events/*',lambda route:remove(route) if route.request.method=='POST' else route.continue_())
 page.locator('#cfmOk').click();page.wait_for_url('**/events');page.wait_for_selector('form[data-unsaved] [name=name]');assert page.locator('form[data-unsaved] [name=name]').input_value()=='';assert len(deleted)==1;assert not native,native
 # Explicit logout asks first and preserves the draft when canceled.
 page.goto(base + '/pos');ready();page.locator('.product-card').first.click();page.locator('button[title=Account]').click();page.get_by_role('button',name='Log out',exact=True).click();page.locator('#unsavedStay').click();assert page.locator('#count').inner_text()=='1 items'
 page.locator('button[title=Account]').click();page.get_by_role('button',name='Log out',exact=True).click();leave();page.wait_for_url(base + '/');assert not native,native
 page.goto(base + '/login');page.locator('[name=username]').fill(username);page.locator('[name=password]').fill(password);page.locator('button[type=submit]').click();page.wait_for_url('**/dashboard')
 # Browser-controlled refresh uses the native protection once; it clears the cart.
 page.goto(base + '/pos');ready();page.locator('.product-card').first.click();page.reload();page.wait_for_selector('#count');assert native==['beforeunload'],native
 assert page.locator('#count').inner_text()=='0 items'
 # Forced expiry must be able to redirect without a draft warning.
 page.wait_for_load_state('networkidle')
 page.locator('.product-card').first.click();page.context.clear_cookies();page.evaluate("() => {window.invenSessionExpired=true;location.assign('/login');}");page.wait_for_url('**/login');assert native==['beforeunload']
 # A real lost session may return a followed 302/login page with HTTP 200.
 # Fetches without an Accept header must still redirect and bypass the draft warning.
 page.locator('[name=username]').fill(username);page.locator('[name=password]').fill(password);page.locator('button[type=submit]').click();page.wait_for_url('**/dashboard')
 page.goto(base + '/pos');ready();page.wait_for_load_state('networkidle');page.locator('.product-card').first.click()
 page.context.clear_cookies();page.evaluate("void fetch('/products/lookup?id=1')")
 page.wait_for_url('**/login');assert native==['beforeunload'],native
 assert not errors,errors
 print('PASS clean/dirty POS navigation, Keep editing, Discard and leave, exchange lookup, file-input clean state, form reset, restock close, normal save, pending and completed checkout, destructive confirmations, logout, native refresh, expiry bypass')
 b.close()
