import os
from playwright.sync_api import sync_playwright
# Runs against a local throwaway WordPress test site.
B = os.environ.get('LSC_TEST_SITE', 'http://localhost:8099')
USER = os.environ.get('LSC_TEST_USER', 'admin')
PASS = os.environ['LSC_TEST_PASS']
def submit(page, name, email):
    page.fill('input[name="your-name"]', name)
    page.fill('input[name="your-email"]', email)
    page.fill('input[name="your-subject"]', 'Quote request')
    page.fill('textarea[name="your-message"]', 'Hi, I need a quote.')
    page.click('input[type="submit"]')
    page.wait_for_selector('form.sent, form.failed, form.invalid', timeout=15000)
    return page.inner_text('.wpcf7-response-output')
with sync_playwright() as p:
    br = p.chromium.launch(args=['--no-sandbox'])
    # 1. Google Ads click -> lands on Sample Page -> browses to Contact -> submits
    c = br.new_context(); pg = c.new_page()
    pg.goto(B+'/?page_id=2&gclid=EAIaIQobChMI_test123&utm_source=google&utm_medium=cpc&utm_campaign=Roofing+-+Phoenix&utm_term=roof+repair+near+me', referer='https://www.google.com/')
    pg.click('text=Contact') if pg.locator('a:has-text("Contact")').count() else pg.goto(B+'/?page_id=6', referer=B+'/?page_id=2')
    pg.wait_for_load_state()
    print('1 url:', pg.url)
    print('1 hidden lsc_last on form:', pg.eval_on_selector('form.wpcf7-form', 'f=>{const i=f.querySelector("[name=lsc_last]");return i?i.value:null}'))
    pg.screenshot(path=os.environ.get('LSC_SHOTS', '.') + '/1-contact-page.png', full_page=True)
    print('1 result:', submit(pg, 'Jane Ad-Clicker', 'jane@example.com'))
    # 2. Direct visitor
    c2 = br.new_context(); pg = c2.new_page(); pg.goto(B+'/?page_id=6')
    print('2 result:', submit(pg, 'Dan Direct', 'dan@example.com'))
    # 3. Organic Bing first, comes back days later via Microsoft Ads
    c3 = br.new_context(); pg = c3.new_page()
    pg.goto(B+'/?page_id=2', referer='https://www.bing.com/search?q=roofers')
    pg.goto(B+'/?page_id=6&msclkid=ms_abc789&utm_source=bing&utm_medium=cpc&utm_campaign=Brand', referer='https://www.bing.com/')
    print('3 result:', submit(pg, 'Maria Returning', 'maria@example.com'))
    # 4. Facebook organic share
    c4 = br.new_context(); pg = c4.new_page()
    pg.goto(B+'/?page_id=6&fbclid=IwAR_test', referer='https://l.facebook.com/')
    print('4 result:', submit(pg, 'Sam Social', 'sam@example.com'))
    # Admin
    a = br.new_context(viewport={'width':1400,'height':900}); pg = a.new_page()
    pg.goto(B+'/wp-login.php'); pg.fill('#user_login', USER); pg.fill('#user_pass', PASS); pg.click('#wp-submit'); pg.wait_for_load_state()
    pg.goto(B+'/wp-admin/admin.php?page=lead-sources'); pg.wait_for_load_state()
    pg.screenshot(path=os.environ.get('LSC_SHOTS', '.') + '/2-lead-sources-admin.png', full_page=True)
    print('admin rows:', pg.locator('table.widefat.striped tbody tr').count())
    print('filters:', pg.inner_text('ul.subsubsub').replace('\n',' '))
    href = pg.get_attribute('a.page-title-action','href')
    with pg.expect_download() as d: pg.evaluate('h=>{location.href=h}', href)
    d.value.save_as(os.environ.get('LSC_SHOTS', '.') + '/lead-sources.csv'); print('csv saved')
    pg.goto(B+'/wp-admin/admin.php?page=lead-sources'); pg.wait_for_load_state()
    print('gads box:', pg.inner_text('.card').replace('\n',' | '))
    pg.locator('.card').screenshot(path=os.environ.get('LSC_SHOTS', '.') + '/3-google-ads-export.png')
    for fmt in ('ecl','gclid'):
        href = pg.get_attribute(f'.card a[href*="format={fmt}"]','href')
        with pg.expect_download() as d: pg.evaluate('h=>{location.href=h}', href)
        d.value.save_as(fos.environ.get('LSC_SHOTS', '.') + '/google-ads-{fmt}.csv')
    br.close()
