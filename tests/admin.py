"""Opens the Admin in a browser: the report, the settings, and pictures of both. admin.py <address> <folder for pictures> <1|2>"""
import sys
from playwright.sync_api import sync_playwright

base, out, grav = sys.argv[1:4]
failed = []


def ok(what, good):
    print('ok  ' if good else 'FAIL', what)
    good or failed.append(what)


with sync_playwright() as p:
    page = p.chromium.launch().new_page(viewport={'width': 1360, 'height': 860}, device_scale_factor=1.5)
    errors = []
    page.on('pageerror', lambda e: errors.append(str(e)))
    page.goto(base + '/admin')
    page.wait_for_selector('input[type=password]', timeout=30000)
    page.wait_for_timeout(1500)
    page.locator('input[type=text], input[name*=username], input[autocomplete=username]').first.fill('owner')
    page.locator('input[type=password]').first.fill('Gr4v-Test-Only')
    page.keyboard.press('Enter')
    page.wait_for_timeout(6000)
    page.screenshot(path=f'{out}/home-{grav}.png')
    page.goto(base + ('/admin/tools/reports' if grav == '1' else '/admin/tools'))
    page.wait_for_timeout(5000)
    if grav == '2':
        page.get_by_text('Reports', exact=True).first.click()
        page.wait_for_timeout(9000)
    text = page.locator('body').inner_text()
    ok('the report is in Tools > Reports', 'Domain and SSL expiry' in text and 'docs.github.com' in text)
    ok('with its summary', 'Look at this one: Domain github.com' in text)
    page.get_by_text('Domain and SSL expiry').first.scroll_into_view_if_needed()
    page.screenshot(path=f'{out}/report-{grav}.png')
    page.goto(base + '/admin/plugins/domain-expiry')
    page.wait_for_timeout(6000)
    text = page.locator('body').inner_text()
    ok('the settings have their texts', 'Addresses to watch' in text and 'PLUGIN_DOMAIN_EXPIRY' not in text)
    page.screenshot(path=f'{out}/settings-{grav}.png', full_page=True)
    ok('no script error: ' + '; '.join(errors)[:300], not errors)
sys.exit(1 if failed else 0)
