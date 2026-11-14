"""Decode real label/receipt SVGs using the shipped jsQR decoder on an isolated QA server.
Requires QA credentials plus an existing product and sale ID. No store data is changed.
"""
import os
import re
import shutil
from playwright.sync_api import sync_playwright

base = os.environ.get('POS_QA_URL', 'http://127.0.0.1:8000').rstrip('/')
product = int(os.environ['POS_QA_PRODUCT_ID'])
sale = int(os.environ['POS_QA_SALE_ID'])
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN') or shutil.which('chromium'),
                                headless=True, args=['--no-sandbox'])
    page = browser.new_page(ignore_https_errors=True)
    page.set_default_timeout(20000)
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto(base + '/login')
    page.locator('[name=username]').fill(os.environ['POS_QA_USERNAME'])
    page.locator('[name=password]').fill(os.environ['POS_QA_PASSWORD'])
    page.locator('button[type=submit]').click()
    page.wait_for_url('**/dashboard')

    def decode(svg):
        page.add_script_tag(url=base + '/vendor/jsqr/jsQR.js')
        return page.evaluate('''async svg => {
            const image = new Image();
            image.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
            await image.decode();
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 400;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = 'white'; ctx.fillRect(0, 0, 400, 400);
            ctx.imageSmoothingEnabled = false; ctx.drawImage(image, 50, 50, 300, 300);
            const pixels = ctx.getImageData(0, 0, 400, 400);
            return jsQR(pixels.data, 400, 400)?.data;
        }''', svg)

    page.goto(base + '/products')
    response = page.request.get(base + '/products/' + str(product) + '/label')
    assert response.status == 200, (response.status, response.text()[:1400])
    page.evaluate('(id) => openLabelModal(id)', product)
    page.locator('#labelModal').wait_for(state='visible')
    copies = page.locator('#labelCopies')
    assert copies.input_value() == '1'
    copies.fill('0')
    assert not copies.evaluate('(input) => input.checkValidity()')
    copies.fill('1.5')
    assert not copies.evaluate('(input) => input.checkValidity()')
    copies.fill('2')
    assert copies.evaluate('(input) => input.checkValidity()')
    label = page.locator('#lblSvg svg')
    assert label.get_attribute('width') == '140'
    assert decode(label.evaluate('(svg) => svg.outerHTML')) == page.locator('#lblSku').inner_text()
    print('PASS real product-label SVG decodes to its SKU', flush=True)
    # Exercise the restored copy count and print markup without a real printer.
    copies.fill('0')
    page.evaluate('printLabel()')
    assert page.locator('iframe').count() == 0
    copies.fill('2')
    count = page.evaluate('''() => {
        window.testPrintCalls = 0;
        printLabel();
        const frame = document.querySelector('iframe');
        frame.contentWindow.print = () => {window.testPrintCalls++;};
        return frame.contentDocument.querySelectorAll('.label-item svg').length;
    }''')
    assert count == 2
    page.wait_for_function('testPrintCalls === 1 && !document.querySelector("iframe")')
    print('PASS label copies validation and two-label print markup; physical printing not exercised', flush=True)

    # QA probe: valid stored product names must not become executable print markup.
    source = response.json()
    for name in ["Vintage `90s ${1+1}", "</script><script>parent.qaLabelInjected=true</script>"]:
        page.locator('#labelModal .btn-close').click()
        page.locator('#labelModal').wait_for(state='hidden')
        payload = dict(source, name=name)
        page.route('**/products/' + str(product) + '/label', lambda route, request, payload=payload: route.fulfill(json=payload))
        page.evaluate('qaLabelInjected=false')
        page.evaluate('(id) => openLabelModal(id)', product)
        page.locator('#labelModal').wait_for(state='visible')
        rendered = page.evaluate('''() => {
            printLabel();
            const frame = document.querySelector('iframe');
            frame.contentWindow.print = () => {};
            return frame.contentDocument.querySelector('.label-item .name')?.textContent;
        }''')
        assert rendered == name, (name, rendered, errors)
        assert page.evaluate('qaLabelInjected') is False
        page.wait_for_function('!document.querySelector("iframe")')
        page.unroute('**/products/' + str(product) + '/label')
    print('PASS printed names stay literal; scripts do not execute', flush=True)
    page.goto(base + '/pos/receipts/' + str(sale))
    receipt = page.locator('.receipt')
    number = re.search(r'Receipt:\s*(\S+)', receipt.inner_text()).group(1)
    svg = receipt.locator('svg')
    assert svg.get_attribute('width') == '130'
    assert decode(svg.evaluate('(element) => element.outerHTML')) == number
    assert not errors, errors
    print('PASS real receipt SVG decodes to its receipt number; no page JavaScript errors')
    browser.close()
