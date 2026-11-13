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
    assert all(value == '' for value in page.locator('.return-qty').evaluate_all('(inputs) => inputs.map(input => input.value)'))
    page.locator('#exchangeAll').check()
    assert page.locator('.return-qty').evaluate_all('(inputs) => inputs.every(input => input.value === input.max)')
    assert page.locator('.select-return').evaluate_all('(inputs) => inputs.every(input => input.checked)')
    page.locator('#exchangeAll').uncheck()
    assert page.locator('.return-qty').evaluate_all('(inputs) => inputs.every(input => input.value === "")')
    section.locator('.select-return').check()
    assert section.locator('.return-qty').input_value() == '1'
    section.locator('.select-return').uncheck()
    assert section.locator('.return-qty').input_value() == ''

    line_credit = int(section.get_attribute('data-credit'))
    previous = int(section.get_attribute('data-previous'))
    original_qty = int(section.get_attribute('data-original-qty'))
    from math import floor
    paid = floor(line_credit * (previous + 1) / original_qty + 0.5) - floor(line_credit * previous / original_qty + 0.5)
    eligible = next(product for product in data['products'] if product['stock'] > 0 and
                    round(product['price'] * 100) >= paid)
    card = page.locator(f'#replacementGrid button[data-product="{eligible["id"]}"]')
    assert card.is_disabled()
    section.locator('.return-qty').fill('1')
    # Clicking immediately after typing must not lose the click on input blur.
    card.click()
    assert page.locator('#replacementCart .replacement-row').count() == 1
    assert page.locator('#replacementCart .replacement-product').input_value() == str(eligible['id'])
    assert page.locator('#replacementCart .replacement-qty').input_value() == '1'
    if page.locator('#exchangePayment').is_visible():
        page.locator('#exchangeExact').click()
    assert page.locator('#submitBtn').is_enabled()
    page.locator('#replacementSearch').fill('NO-EXACT-SKU-FOR-QA')
    page.locator('#replacementSearch').press('Enter')
    assert not posts, 'Searching must not submit an exchange'
    page.locator('#replacementSearch').fill('')
    section.locator('.return-qty').fill('0')
    assert page.locator('#submitBtn').is_disabled()
    section.locator('.return-qty').fill('1')
    if page.locator('#exchangePayment').is_visible():
        page.locator('#exchangeExact').click()
    assert page.locator('#submitBtn').is_enabled()
    page.locator('#replacementCart .remove-replacement').click()
    assert page.locator('#submitBtn').is_disabled()
    page.set_viewport_size({'width': 390, 'height': 844})
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
    assert not errors, errors
    assert not posts, posts
    print('PASS grid selection after quantity blur, field mapping, remove/restore, safe search, mobile layout')
    browser.close()
