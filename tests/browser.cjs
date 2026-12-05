const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const base = 'http://127.0.0.1:8080';
const sourceForm = '/plugins/advanceddashboard/front/source.form.php';
const ajax = '/plugins/advanceddashboard/front/ajax.php';

async function login(page, username, password) {
    await page.goto(base + '/', { waitUntil: 'domcontentloaded' });
    await page.locator('#login_name').fill(username);
    await page.locator('#login_password').fill(password);
    await page.locator('button[name=submit]').click();
    await page.waitForLoadState('domcontentloaded');
}

async function post(page, fields) {
    return await page.evaluate(async ({ ajax, fields }) => {
        const response = await fetch(ajax, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: new URLSearchParams(fields),
        });
        let result;
        try { result = await response.json(); } catch { result = null; }
        return { status: response.status, result };
    }, { ajax, fields });
}

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--no-sandbox'] });
    try {
        const page = await browser.newPage();
        await login(page, 'glpi', 'glpi');
        await page.goto(base + sourceForm, { waitUntil: 'domcontentloaded' });
        const token = await page.locator('input[name=advdash_csrf]').first().getAttribute('value');
        assert.ok(token && token.length === 64, 'administrator can open source form');
        const query = 'SELECT name,id FROM glpi_report_computers ORDER BY id';
        const noToken = await post(page, { action: 'preview_source', source_type: 'sql', query });
        assert.notEqual(noToken.result?.ok, true, 'missing CSRF token cannot execute SQL');
        const invalidToken = await post(page, { action: 'preview_source', source_type: 'sql', query, advdash_csrf: 'bad' });
        assert.notEqual(invalidToken.result?.ok, true, 'invalid CSRF token cannot execute SQL');
        const good = await post(page, { action: 'preview_source', source_type: 'sql', query, advdash_csrf: token, preview_widget: 'bar' });
        assert.equal(good.result?.ok, true, JSON.stringify(good));
        assert.equal(good.result.count, 2);
        assert.ok(good.result.table_html.includes('&lt;img'));
        assert.ok(!good.result.chart_html.includes('<img src=x onerror='));
        const denied = await post(page, { action: 'preview_source', source_type: 'sql', query: 'SELECT id FROM glpi_ci.glpi_users', advdash_csrf: token });
        assert.notEqual(denied.result?.ok, true, 'main DB is inaccessible');
        // Use the real UI button as well: verifies token propagation and rendering.
        await page.evaluate(() => {
            const select = document.querySelector('select[name=source_type]');
            select.value = 'sql';
            if (window.jQuery) window.jQuery(select).trigger('change');
            else select.dispatchEvent(new Event('change', { bubbles: true }));
        });
        await page.locator('#advdash-sql-editor').fill(query);
        await page.locator('#advdash-preview-widget').selectOption('bar');
        const response = page.waitForResponse(r => r.url().endsWith(ajax) && (r.request().postData() || '').includes('action=preview_source'));
        await page.locator('#advdash-preview-btn').click();
        const body = await (await response).json();
        assert.equal(body.ok, true, JSON.stringify(body));
        await page.locator('#advdash-preview-result table').waitFor();
        assert.equal(await page.locator('#advdash-preview-result tbody tr').count(), 2);
        assert.equal(await page.evaluate(() => window.__advdashXss), undefined);
        await page.close();

        const restricted = await browser.newPage();
        await login(restricted, 'tech', 'tech');
        await restricted.goto(base + sourceForm, { waitUntil: 'domcontentloaded' });
        assert.equal(await restricted.locator('input[name=advdash_csrf]').count(), 0, 'restricted profile cannot access source form');
        const restrictedResult = await post(restricted, { action: 'preview_source', source_type: 'sql', query, advdash_csrf: token });
        assert.notEqual(restrictedResult.result?.ok, true, 'restricted profile cannot execute SQL');
        await restricted.close();
        const anonymous = await browser.newPage();
        await anonymous.goto(base + '/', { waitUntil: 'domcontentloaded' });
        const anon = await post(anonymous, { action: 'preview_source', source_type: 'sql', query, advdash_csrf: token });
        assert.notEqual(anon.result?.ok, true, 'anonymous profile cannot execute SQL');
        console.log('Real GLPI browser preview and access checks passed');
    } finally {
        await browser.close();
    }
})().catch(err => { console.error(err); process.exitCode = 1; });
