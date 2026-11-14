"""Read-page smoke checks and local timing samples on an isolated QA server.

Requires POS_QA_USERNAME/POS_QA_PASSWORD. No sale, exchange or stock mutation is
submitted. Authentication still creates a session. Metrics are observations,
not a performance budget or a substitute for a production-sized load test.
"""
import json
import os
import shutil
from pathlib import Path
from playwright.sync_api import sync_playwright

base = os.environ.get('POS_QA_URL', 'http://127.0.0.1:8000').rstrip('/')
paths = ['/dashboard', '/pos', '/products', '/exchange', '/receipts', '/activity', '/reports', '/notifications',
         '/categories', '/low-stock', '/stock-requests', '/damaged', '/expenses', '/discounts', '/events',
         '/admin/users', '/account', '/products/create', '/categories/create', '/admin/users/create']
with sync_playwright() as p:
    browser = p.chromium.launch(
        executable_path=os.environ.get('CHROMIUM_BIN') or shutil.which('chromium'),
        headless=True, args=['--no-sandbox'])
    page = browser.new_page(ignore_https_errors=True)
    # Main pages must render and work even if the external Bootstrap CDN is unavailable.
    page.route('https://cdn.jsdelivr.net/npm/bootstrap@*/**', lambda route: route.abort())
    page.route('https://cdn.jsdelivr.net/npm/chart.js@*/**', lambda route: route.abort())
    page.set_default_timeout(20000)
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto(base + '/login')
    page.locator('[name=username]').fill(os.environ['POS_QA_USERNAME'])
    page.locator('[name=password]').fill(os.environ['POS_QA_PASSWORD'])
    page.locator('button[type=submit]').click()
    page.wait_for_url('**/dashboard')
    results = []
    for path in paths:
        samples = []
        for _ in range(3):
            response = page.goto(base + path, wait_until='load')
            assert response.status == 200, (path, response.status)
            assert page.url.split('?')[0] == base + path, page.url
            if path == '/notifications':
                payload = response.json()
                assert isinstance(payload['items'], list) and isinstance(payload['unread'], int), payload
            else:
                assert page.locator('main h1, main h2, main h3, main h4, main h5').first.is_visible(), path
                if path in ['/dashboard', '/reports']:
                    assert page.evaluate("[...document.querySelectorAll('main canvas')].some(c => Chart.getChart(c))"), path
            samples.append(page.evaluate("""() => {
                const n=performance.getEntriesByType('navigation')[0];
                return {
                    ttfb_ms:Math.round((n.responseStart-n.requestStart)*100)/100,
                    dom_ready_ms:Math.round(n.domContentLoadedEventEnd*100)/100,
                    load_ms:Math.round(n.loadEventEnd*100)/100,
                    response_bytes:n.decodedBodySize
                };
            }"""))
        results.append({'path': path, 'samples': samples})
        print('PASS', path, flush=True)
    assert not errors, errors
    if os.environ.get('POS_QA_OUTPUT'):
        Path(os.environ['POS_QA_OUTPUT']).write_text(json.dumps(results, indent=2) + '\n')
    print(f'PASS {len(paths)} read pages: correct responses, visible headings, no JavaScript errors')
    browser.close()
