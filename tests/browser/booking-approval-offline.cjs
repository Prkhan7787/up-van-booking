const { chromium } = require('playwright-core');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const origin = 'https://approval-fixture.invalid';
function markup(mode) {
  return execFileSync(process.env.UPVAN_TEST_PHP || path.join(root, '.runtime/php84/php.exe'), ['-n', path.join(__dirname, 'render-booking-approval-fixture.php'), mode], { cwd: root, encoding: 'utf8' });
}

(async () => {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 960 } });
    const errors = [];
    const posts = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', async route => {
      const url = new URL(route.request().url());
      if (url.origin !== origin) return route.abort();
      if (url.pathname.startsWith('/assets/')) {
        return route.fulfill({ path: path.join(root, 'public', url.pathname) });
      }
      if (route.request().method() === 'POST') {
        posts.push([url.pathname, route.request().postData()]);
        return route.fulfill({ json: { status: 'saved' } });
      }
      const mode = url.pathname === '/director/approval-requests' ? 'queue' : url.pathname.slice(1);
      return route.fulfill({ body: markup(mode), contentType: 'text/html; charset=UTF-8', headers: { 'Content-Security-Policy': "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'" } });
    });

    for (const width of [360,1440]) {
      await page.setViewportSize({width,height:960});
      await page.goto(origin+'/queue');
      assert.match(await page.locator('h1').innerText(), /เอกสารคำร้อง/);
      assert.equal(await page.locator('a[href="/bookings/travel-estimate"]').count(),0);
      assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1));
    }
    await page.goto(origin+'/officer');
    assert(await page.locator('#requester_name').isEditable());
    assert(await page.locator('#booking-forward').getByRole('button',{name:'บันทึกและส่งผล'}).isVisible());
    assert.equal(await page.getByRole('button',{name:'ส่งต่อเพื่อลงนาม'}).count(),0);
    assert.equal(await page.locator('#booking-forward').getAttribute('action'),'/officer/booking-requests/result');
    await page.goto(origin+'/owner');
    assert(await page.locator('[name=signer_name]').isEditable());
    assert(await page.getByRole('button',{name:'ส่งเอกสารไป UP-DMS'}).isDisabled());
    await page.goto(origin+'/signed');
    assert.equal(await page.locator('.signature-record').count(),0);
    assert.equal(await page.locator('[data-sign-document]').count(),0);
    await page.emulateMedia({media:'print'});
    assert((await page.pdf({preferCSSPageSize:true})).subarray(0,5).equals(Buffer.from('%PDF-')));
    await page.emulateMedia({media:'screen'});
    const transfer=page.waitForEvent('download',{timeout:20000});
    await page.locator('#download-document').click();
    const download=await transfer;
    const file=require('node:fs').readFileSync(await download.path());
    assert.equal(file.subarray(0,5).toString(),'%PDF-');
    assert(file.length>10000);
    assert.deepEqual(posts,[]);
    assert.deepEqual(errors,[]);
    console.log('PASS: 18 offline browser checks including A4 print and PDF download');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
