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
        const query = 'SELECT name,id FROM glpi_computers ORDER BY id';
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
        assert.notEqual(denied.result?.ok, true, 'user table is inaccessible');
        const deniedColumn = await post(page, {action:'preview_source',source_type:'sql',query:'SELECT serial FROM glpi_computers',advdash_csrf:token});
        assert.notEqual(deniedColumn.result?.ok,true,'unapproved column inaccessible');
        const deniedStar = await post(page,{action:'preview_source',source_type:'sql',query:'SELECT * FROM glpi_computers',advdash_csrf:token});
        assert.notEqual(deniedStar.result?.ok,true,'wildcard cannot expose unapproved columns');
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
        await page.goto(base + '/plugins/advanceddashboard/front/disks.php', { waitUntil: 'domcontentloaded' });
        assert.ok(await page.getByRole('heading', {name:'Мониторинг дисков'}).count());
        assert.match(await page.locator('.container-xl').last().innerText(), /98%/, 'disk monitoring should show 98% occupancy');
        await page.locator('select[name=severity]').selectOption('95');
        await page.getByRole('button',{name:'Показать',exact:true}).click();
        await page.getByRole('link',{name:'CI test PC',exact:true}).first().waitFor();
        assert.match(await page.locator('.container-xl').last().innerText(), /CI test PC/);
        const csv = await page.request.get(base+'/plugins/advanceddashboard/front/disks.php?export=csv&severity=95');
        assert.ok(csv.ok());
        assert.match(await csv.text(), /CI test PC/);
        assert.ok(await page.getByRole('link', {name:'CI test PC',exact:true}).count(), await page.locator('body').innerText());
        await page.getByRole('link', {name:'CI test PC',exact:true}).first().click();
        await page.locator('[data-disk-chart]').first().waitFor({state:'attached'});
        await page.waitForFunction(()=>{const el=document.querySelector('[data-disk-chart]');return el&&window.echarts?.getInstanceByDom(el)?.getOption().series[0].data.length===1;});
        await page.getByRole('link',{name:'ГиБ',exact:true}).first().click();
        await page.waitForFunction(()=>{const el=document.querySelector('[data-disk-chart]');return el&&JSON.parse(el.dataset.diskChart).unit==='gib';});
        assert.ok(await page.getByRole('link',{name:'365 дн.',exact:true}).count());
        const manage = '/plugins/advanceddashboard/front/manage.php';
        await page.goto(base + manage, { waitUntil: 'domcontentloaded' });
        assert.ok(await page.locator('#advdash-connection-status').textContent());
        assert.equal(await page.locator('#advdash-password').inputValue(), '');
        assert.ok(!(await page.content()).includes('test-only-ci-password'), 'password not disclosed');
        await page.locator('button[value=test]').click();
        await page.locator('#advdash-manage-result.alert-success').waitFor();
        await page.locator('#advdash-password').fill('wrong-password');
        await page.locator('button[value=save]').click();
        await page.locator('#advdash-manage-result.alert-danger').waitFor();
        // Failed candidate did not replace working configuration.
        await page.locator('button[value=save]').click();
        await page.locator('#advdash-manage-result.alert-success').waitFor();
        assert.equal(await page.locator('#advdash-password').inputValue(), '');
        await page.locator('#advdash-username').fill('advdash_excess');
        await page.locator('#advdash-password').fill('test-only-ci-password');
        await page.locator('button[value=save]').click();
        await page.locator('#advdash-manage-result.alert-danger').waitFor();
        assert.equal(await page.locator('#advdash-username').inputValue(),'advdash_direct','excess column grant rejected and config unchanged');
        for (const key of ['disks','computers','inventory','printers','tickets']) {
            await page.locator('form').filter({has: page.locator('input[name=template][value='+key+']')}).locator('button[value=template]').click();
            await page.waitForURL('**/dashboard.view.php*');
            assert.ok(await page.locator('.advdash-card').count() > 0, 'template created '+key);
            assert.equal(await page.locator('.advdash-error').count(), 0, 'template renders '+key+': '+(await page.locator('.advdash-error').allTextContents()).join('; '));
            if (key === 'disks') {
                assert.equal(await page.locator('.advdash-card table tbody tr').count(),1,'low disk row');
                assert.ok((await page.locator('.advdash-card table tbody').textContent()).includes('CI test PC'));
            }
            if (key === 'inventory') {
                assert.equal(await page.locator('.advdash-card table tbody tr').count(),1,'stale computer row');
            }
            await page.goto(base + manage, {waitUntil:'domcontentloaded'});
        }
        // Test the actual native assets page, including the asynchronous ECharts init.
        await page.goto(base + '/front/dashboard_assets.php', {waitUntil:'domcontentloaded'});
        await page.waitForFunction(() => window.echarts && window.GLPI?.Dashboard?.getActiveDashboard?.(),{},{timeout:30000});
        await page.waitForFunction(() => Array.from(document.scripts).some(s => s.src.includes('native-dashboards.js')));
        await page.waitForFunction(() => window.GLPI.Dashboard.getActiveDashboard()?.all_cards?.advdash_builtin_critical);
        const catalog=await page.evaluate(()=>window.GLPI.Dashboard.getActiveDashboard().all_cards);
        assert.deepEqual(catalog.advdash_builtin_critical.widgettype,['bigNumber']);
        assert.deepEqual(catalog.advdash_builtin_ranking.widgettype,['hbar','multipleNumber']);
        assert.ok(catalog.advdash_builtin_printers && catalog.advdash_builtin_ticket_days);
        const results=await page.evaluate(async()=>{
            const d=window.GLPI.Dashboard.getActiveDashboard();
            const result={};
            for(const [id,spec] of Object.entries(d.all_cards)){
                if(!id.startsWith('advdash_builtin_'))continue;
                const url=new URL('/ajax/dashboard.php',location.origin);
                for(const [k,v] of Object.entries({action:'get_card',dashboard:d.current_name,card_id:id,'args[widgettype]':spec.widgettype[0],'args[color]':'#FAFAFA','args[force]':'1','args[limit]':'30'}))url.searchParams.set(k,v);
                const res=await fetch(url,{headers:{'X-Requested-With':'XMLHttpRequest'}});
                result[id]={status:res.status,html:await res.text()};
            }
            return result;
        });
        for(const [id,res] of Object.entries(results)){
            assert.equal(res.status,200,id);
            assert.ok(res.html.includes('dashboard-widget'),id+': '+res.html.slice(0,500));
            assert.ok(!res.html.includes('card-error'),id);
        }
        assert.match(results.advdash_builtin_ranking.html,/CI test PC/);
        assert.match(results.advdash_builtin_ranking.html,/computer=|computer\\u003D/);
        assert.match(results.advdash_builtin_printers.html,/printer\.form\.php/);
        const legacy=await page.evaluate(async()=>{
            const d=window.GLPI.Dashboard.getActiveDashboard();
            const id=Object.keys(d.all_cards).find(k=>k.startsWith('advdash_source_series_')&&d.all_cards[k].widgettype.length===1&&d.all_cards[k].widgettype[0]==='hBars'&&/10.*(?:GiB|ГиБ)/i.test(d.all_cards[k].label));
            if(!id)return null;
            const u=new URL('/ajax/dashboard.php',location.origin);
            for(const [k,v] of Object.entries({action:'get_card',dashboard:d.current_name,card_id:id,'args[widgettype]':'hBars','args[color]':'#FAFAFA','args[force]':'1','args[limit]':'10'}))u.searchParams.set(k,v);
            return await (await fetch(u,{headers:{'X-Requested-With':'XMLHttpRequest'}})).text();
        });
        assert.ok(legacy,'legacy disk ranking source');
        assert.match(legacy,/computer\.form\.php/);
        // Isolated plugin-originated grid item in the real page: no edits to the saved dashboard.
        await page.evaluate(() => {
            const item = document.createElement('div');
            item.className='grid-stack-item';
            item.setAttribute('gs-id','advdash_ci_resize');
            item.innerHTML='<div class="g-chart"><span class="main-label">CI chart</span><div class="chart" style="width:240px;height:150px;flex:none"></div></div>';
            document.querySelector('.dashboard').appendChild(item);
            const chart = item.querySelector('.chart');
            const instance = window.echarts.init(chart);
            instance.setOption({xAxis:{type:'value'},yAxis:{type:'category',data:['CI test PC'],axisLabel:{rotate:30}},series:[{type:'bar',data:[8],label:{show:true}}]});
        });
        await page.waitForFunction(() => {
            const el=document.querySelector('[gs-id="advdash_ci_resize"] .chart');
            const chart=window.echarts.getInstanceByDom(el);
            return chart?.getOption().yAxis[0].axisLabel.rotate===0 && chart.getOption().series[0].label.show===false;
        });
        await page.evaluate(() => {
            const el=document.querySelector('[gs-id="advdash_ci_resize"] .chart');
            el.style.width='480px'; el.style.height='260px';
        });
        await page.waitForFunction(() => {
            const el=document.querySelector('[gs-id="advdash_ci_resize"] .chart');
            const chart=window.echarts.getInstanceByDom(el);
            return chart?.getWidth()===el.clientWidth && chart.getHeight()===el.clientHeight && chart.getOption().series[0].label.show===true;
        });
        await page.evaluate(() => {
            const el=document.querySelector('[gs-id="advdash_ci_resize"]');
            window.echarts.getInstanceByDom(el.querySelector('.chart')).dispose(); el.remove();
        });
        // Reproduce legacy horizontal multi-series chart: GLPI renders the last
        // values at the top. The plugin must not invert that order a second time.
        await page.evaluate(()=>{
            const item=document.createElement('div');
            item.className='grid-stack-item';
            item.setAttribute('gs-id','advdash_source_series_123_test');
            item.innerHTML='<div class="g-chart"><span class="main-label">Свободное место системных дисков, ГиБ</span><div class="chart" style="width:480px;height:300px;flex:none"></div></div>';
            document.querySelector('.dashboard').appendChild(item);
            const chart=window.echarts.init(item.querySelector('.chart'));
            chart.setOption({xAxis:{type:'value'},yAxis:{type:'category',data:['PC-9','PC-0.08'],axisLabel:{rotate:30}},series:[{type:'bar',data:[9,0.08]}]});
        });
        await page.waitForFunction(()=>{
            const el=document.querySelector('[gs-id="advdash_source_series_123_test"] .chart');
            const axis=window.echarts.getInstanceByDom(el)?.getOption().yAxis[0];
            return axis?.axisLabel.rotate===0 && axis.inverse===false;
        });
        await page.evaluate(()=>{const el=document.querySelector('[gs-id="advdash_source_series_123_test"]');window.echarts.getInstanceByDom(el.querySelector('.chart')).dispose();el.remove();});
        await page.goto(base + manage, {waitUntil:'domcontentloaded'});
        const definition = JSON.stringify({format:'advdash/1',name:'CI portable',cards:[{title:'CI computer total',type:'bignumber',sql:'SELECT COUNT(*) AS total FROM glpi_computers'}]});
        await page.locator('textarea[name=definition]').fill('not-json');
        await page.locator('button[value=import]').click();
        await page.locator('#advdash-manage-result.alert-danger').waitFor();
        const badDefinition = JSON.stringify({format:'advdash/1',name:'CI rejected',cards:[{title:'bad query',type:'table',sql:'DELETE FROM glpi_computers'}]});
        await page.locator('textarea[name=definition]').fill(badDefinition);
        await page.locator('button[value=import]').click();
        await page.locator('#advdash-manage-result.alert-danger').waitFor();
        await page.locator('textarea[name=definition]').fill(definition);
        await page.locator('button[value=import]').click();
        await page.waitForURL('**/dashboard.form.php*');
        await page.goto(base + manage, {waitUntil:'domcontentloaded'});
        await page.locator('select[name=dashboard_id]').selectOption({label:'CI portable'});
        const downloadPromise = page.waitForEvent('download');
        await page.locator('button[value=export]').click();
        const download = await downloadPromise;
        const stream = await download.createReadStream();
        const chunks = [];
        for await (const chunk of stream) chunks.push(chunk);
        const exported = JSON.parse(Buffer.concat(chunks).toString('utf8'));
        assert.equal(exported.name,'CI portable');
        assert.equal(exported.cards[0].sql,'SELECT COUNT(*) AS total FROM glpi_computers');
        assert.ok(!JSON.stringify(exported).includes('test-only-ci-password'));
        await page.close();

        const restricted = await browser.newPage();
        await login(restricted, 'tech', 'tech');
        await restricted.goto(base + sourceForm, { waitUntil: 'domcontentloaded' });
        assert.equal(await restricted.locator('input[name=advdash_csrf]').count(), 0, 'restricted profile cannot access source form');
        const restrictedResult = await post(restricted, { action: 'preview_source', source_type: 'sql', query, advdash_csrf: token });
        assert.notEqual(restrictedResult.result?.ok, true, 'restricted profile cannot execute SQL');
        await restricted.goto(base + '/plugins/advanceddashboard/front/manage.php', {waitUntil:'domcontentloaded'});
        assert.equal(await restricted.locator('#advdash-password').count(),0,'restricted profile cannot configure DB');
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
