"""Read-only browser regression: requires a returnable receipt and QA login.
No exchange is submitted; POSTs to /exchange are blocked by the test.
"""
import json
import os
import shutil
from urllib.parse import urlencode
from playwright.sync_api import sync_playwright

base = os.environ.get('POS_QA_URL', 'http://127.0.0.1:8000').rstrip('/')
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN') or shutil.which('chromium'),
                                headless=True, args=['--no-sandbox'])
    page = browser.new_page(ignore_https_errors=True)
    page.set_default_timeout(20000)
    errors, posts = [], []
    page.on('pageerror', lambda error: errors.append(str(error)))

    def guard(route):
        if route.request.method == 'POST':
            posts.append(route.request.url)
            route.abort()
        else:
            route.continue_()

    page.route('**/exchange*', guard)
    page.goto(base + '/login')
    page.locator('[name=username]').fill(os.environ['POS_QA_USERNAME'])
    page.locator('[name=password]').fill(os.environ['POS_QA_PASSWORD'])
    page.locator('button[type=submit]').click()
    page.wait_for_url('**/dashboard')
    page.goto(base + '/exchange?' + urlencode({'receipt': os.environ['POS_QA_RECEIPT']}))
    page.wait_for_selector('#replacementGrid button')
    data = json.loads(page.locator('#exchangeGridData').text_content())
    section = page.locator('.exchange-line').first
    original = section.get_attribute('data-product')
    paid = int(section.get_attribute('data-paid'))
    eligible = next(product for product in data['products'] if product['stock'] > 0 and
                    (str(product['id']) == original or round(product['price'] * 100) == paid))
    card = page.locator(f'#replacementGrid button[data-product="{eligible["id"]}"]')
    assert card.is_disabled()
    section.locator('.return-qty').fill('1')
    # Clicking immediately after typing must not lose the click on input blur.
    card.click()
    assert section.locator('.replacement-row').count() == 1
    assert section.locator('.replacement-product').input_value() == str(eligible['id'])
    assert section.locator('.replacement-qty').input_value() == '1'
    assert page.locator('#submitBtn').is_enabled()
    page.locator('#replacementSearch').fill('NO-EXACT-SKU-FOR-QA')
    page.locator('#replacementSearch').press('Enter')
    assert not posts, 'Searching must not submit an exchange'
    page.locator('#replacementSearch').fill('')
    section.locator('.return-qty').fill('0')
    assert page.locator('#submitBtn').is_disabled()
    section.locator('.return-qty').fill('1')
    assert page.locator('#submitBtn').is_enabled()
    section.locator('.remove-replacement').click()
    assert page.locator('#submitBtn').is_disabled()
    page.set_viewport_size({'width': 390, 'height': 844})
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
    assert not errors, errors
    assert not posts, posts
    print('PASS grid selection after quantity blur, field mapping, remove/restore, safe search, mobile layout')
    browser.close()
