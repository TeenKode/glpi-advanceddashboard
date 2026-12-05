/* Native GLPI dashboard integration. No core changes or persistent layout changes. */
(function () {
    'use strict';
    const selector = '.grid-stack-item[gs-id^="advdash_"]';
    const charts = new Map();
    const original = new WeakMap();
    let frame = 0;

    function fit(chart) {
        if (!window.echarts || !chart.isConnected || !chart.clientWidth || !chart.clientHeight) return;
        const instance = window.echarts.getInstanceByDom(chart);
        if (!instance || instance.isDisposed()) return;
        const w = chart.clientWidth, h = chart.clientHeight;
        const id=chart.closest(selector)?.getAttribute('gs-id')||'';
        const prev = original.get(instance);
        const small = w < 420 || h < 180;
        const bucket = Math.round(w / 40) + ':' + small;
        if (!prev || prev.bucket !== bucket) {
            const option = instance.getOption();
            const state = prev || {
                series: (option.series || []).map(s => ({label: s.label && s.label.show, type: s.type})),
                x: (option.xAxis || []).map(a => ({type:a.type, axisLabel:a.axisLabel || {}})),
                y: (option.yAxis || []).map(a => ({type:a.type, axisLabel:a.axisLabel || {}}))
            };
            const update = {};
            const isDistribution=id.startsWith('advdash_builtin_distribution_');
            const isFreshness=id.startsWith('advdash_builtin_freshness_');
            if (isDistribution || isFreshness) {
                // Explicit severity colors, not a random categorical palette.
                const palette=isDistribution?['#2f855a','#ca8a04','#e76f18','#c53030','#718096']:['#2f855a','#718096'];
                update.color=palette;
                if ((option.series||[]).some(s=>s.type==='pie')) {
                    update.legend={type:'scroll',orient:small?'horizontal':'vertical',left:small?'center':'right',top:small?'bottom':'middle',textStyle:{fontSize:small?10:12}};
                    update.series=state.series.map(s=>({color:palette,center:small?['50%','42%']:['34%','50%'],radius:s.type==='pie'?['35%','65%']:undefined,label:{show:false}}));
                    if(option.title?.length) update.title={left:small?'center':'34%',top:small?'36%':'center'};
                }
            }
            if (state.x.length) update.xAxis = state.x.map(a => a.type === 'category'
                ? {axisLabel:{rotate:0,hideOverlap:true,overflow:'truncate',width:Math.max(45,Math.min(120,Math.floor(w/5))),fontSize:small?10:12}}
                : {axisLabel:{hideOverlap:true,fontSize:small?10:12}});
            if (state.y.length) update.yAxis = state.y.map(a => a.type === 'category'
                ? {axisLabel:{rotate:0,hideOverlap:true,overflow:'truncate',width:Math.max(48,Math.min(180,Math.floor(w*0.34))),fontSize:small?10:12}}
                : {axisLabel:{hideOverlap:true,fontSize:small?10:12}});
            if (!update.series) update.series = state.series.map(s => ({label:{show:!small && Boolean(s.label),fontSize:small?10:12}}));
            // Ranking and counter charts contain unrelated assets, not temporal observations.
            // Keep the user's chosen widget, but avoid smooth interpolations for old sources.
            if (state.x.some(a=>a.type==='category') && state.series.some(s=>s.type==='line')) {
                update.series=update.series.map(s=>({...s,smooth:false}));
            }
            const legacyRanking=id.startsWith('advdash_source_') && chart.closest('.g-chart')?.querySelector('.main-label')?.textContent.trim()==='Свободное место системных дисков, ГиБ';
            if (legacyRanking || id.startsWith('advdash_builtin_ranking_') || id.startsWith('advdash_builtin_printers_')) {
                update.grid={top:12,bottom:12,left:12,right:30,containLabel:true};
                update.legend={show:false};
                update.yAxis=(update.yAxis||[]).map((a,i)=>state.y[i].type==='category'?{...a,inverse:!id.startsWith('advdash_source_series_')}:a);
            }
            state.bucket = bucket;
            original.set(instance,state);
            if (state.series.length) instance.setOption(update,{lazyUpdate:false,silent:true});
        }
        if (instance.getWidth() !== w || instance.getHeight() !== h) {
            instance.resize({width:w,height:h,silent:true});
        }
    }

    function schedule() {
        if (!frame) frame = window.requestAnimationFrame(scan);
    }

    const observer = window.ResizeObserver ? new ResizeObserver(schedule) : null;
    function scan() {
        frame = 0;
        for (const [chart, parent] of charts) {
            if (!chart.isConnected || !chart.closest(selector)) {
                if (observer) observer.unobserve(chart);
                charts.delete(chart);
            }
        }
        document.querySelectorAll(selector + ' .g-chart .chart').forEach(chart => {
            if (!charts.has(chart)) {
                charts.set(chart,chart.closest(selector));
                if (observer) observer.observe(chart);
            }
            fit(chart);
        });
        document.querySelectorAll('.display-widget-form').forEach(configureForm);
    }

    function configureForm(form) {
        const select = form.querySelector('[name="card_id"]');
        const width = form.querySelector('[name="width"]');
        const height = form.querySelector('[name="height"]');
        if (!select || !width || !height) return;
        const plugin = select.value.startsWith('advdash_');
        let panel = form.querySelector('.advdash-size-fields');
        if (!plugin) {
            if (panel) panel.hidden = true;
            return;
        }
        if (!panel) {
            panel = document.createElement('div');
            panel.className = 'advdash-size-fields border rounded p-2 mb-3';
            const heading = document.createElement('div');
            heading.className = 'fw-bold mb-1';
            heading.textContent = 'Размер карточки (ячейки сетки)';
            panel.appendChild(heading);
            for (const [field,label] of [[width,'Ширина'],[height,'Высота']]) {
                const wrap = document.createElement('label');
                wrap.className = 'd-inline-block me-3';
                wrap.textContent = label + ' ';
                const input = document.createElement('input');
                input.type = 'number';
                input.min = '1';
                input.max = field === width ? '26' : '24';
                input.step = '1';
                input.className = 'form-control';
                input.dataset.dimension = field.name;
                input.addEventListener('input', () => {
                    const value = Number(input.value);
                    if (Number.isInteger(value) && value >= 1 && value <= Number(input.max)) field.value = String(value);
                });
                wrap.appendChild(input);
                panel.appendChild(wrap);
            }
            const footer = form.querySelector('.modal-footer');
            if (footer) form.insertBefore(panel,footer); else form.appendChild(panel);
        }
        panel.hidden = false;
        const type = form.querySelector('[name="widgettype"]:checked')?.value || '';
        const edit = Boolean(form.querySelector('[name="old_id"]')?.value);
        const key = select.value + ':' + type;
        if (panel.dataset.key !== key) {
            panel.dataset.key = key;
            const small = type === 'bigNumber';
            if (!edit && type) {
                width.value = small ? '4' : '8';
                height.value = small ? '3' : '5';
                // Defaults only for new cards; never reset a saved user's colors.
                const legend=form.querySelector('[name="legend"][type="checkbox"]');
                if(legend && (type==='bar'||type==='hbar'||type==='line')) legend.checked=false;
                const labels=form.querySelector('[name="point_labels"][type="checkbox"]');
                if(labels && type==='line') labels.checked=false;
            }
            const dashboard = window.GLPI?.Dashboard?.getActiveDashboard?.();
            for (const [field,max] of [[width,dashboard?.cols || 26],[height,(dashboard?.grid?.opts?.maxRow || 25)-1]]) {
                const input = panel.querySelector('[data-dimension="'+field.name+'"]');
                input.max = String(max);
                input.value = String(Math.max(1,Math.min(max,Number(field.value) || 1)));
                field.value = input.value;
            }
        }
    }

    function start() {
        const changes = new MutationObserver(records => {
            if (records.some(r => r.type === 'attributes'
                || [...r.addedNodes,...r.removedNodes].some(n => n.nodeType === 1 && (
                    n.matches?.(selector + ',.display-widget-form,.chart,.g-chart') ||
                    n.querySelector?.(selector + ',.display-widget-form,.chart,.g-chart')
                )))) schedule();
        });
        changes.observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:['_echarts_instance_']});
        document.addEventListener('change',e => {if (e.target.closest?.('.display-widget-form')) schedule();});
        // Core uses select2 events, which do not always emit native change.
        if (window.jQuery) window.jQuery(document).on('select2:select change', '.display-widget-form [name="card_id"],.display-widget-form [name="widgettype"]',schedule);
        window.addEventListener('resize',schedule);
        schedule();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',start,{once:true});
    else start();
})();

/* Interactive history: fixed JSON data generated server-side, no HTML formatter. */
(function(){
    'use strict';
    const instances=new Map();
    let queued=false,refreshStarted=false,dirty=false;
    const observer=window.ResizeObserver?new ResizeObserver(entries=>{
        for(const e of entries){const c=instances.get(e.target);if(c&&e.target.clientWidth&&e.target.clientHeight)c.resize();}
    }):null;
    function scan(){
        queued=false;
        for(const [el,c] of instances) if(!el.isConnected){observer?.unobserve(el);if(!c.isDisposed())c.dispose();instances.delete(el);}
        if(window.echarts){
            document.querySelectorAll('[data-disk-chart]').forEach(el=>{
                if(instances.has(el))return;
                let cfg;
                try{cfg=JSON.parse(el.dataset.diskChart);}catch(e){return;}
                el.style.display='block';
                if(!el.clientWidth||!el.clientHeight)return;
                const chart=window.echarts.init(el);
                const color=getComputedStyle(el).color;
                const suffix=cfg.unit==='gib'?' ГиБ':'%';
                const series=cfg.series.map(s=>({type:'line',name:s.name,data:s.data,showSymbol:s.data.length<100,smooth:false,connectNulls:false,areaStyle:cfg.series.length===1?{opacity:.07}:undefined}));
                if(cfg.thresholds.length&&series.length) series[0].markLine={silent:true,symbol:'none',data:cfg.thresholds.map((y,i)=>({yAxis:y,lineStyle:{color:['#ca8a04','#e76f18','#c53030'][i]}}))};
                if(cfg.prediction.length) series.push({type:'line',name:'Прогноз',data:cfg.prediction,lineStyle:{type:'dashed'},showSymbol:false});
                chart.setOption({textStyle:{color},animation:false,legend:{show:series.length>1,type:'scroll',textStyle:{color}},grid:{top:series.length>1?45:20,bottom:55,left:15,right:25,containLabel:true},
                    tooltip:{trigger:'axis',renderMode:'richText',valueFormatter:v=>v+suffix},xAxis:{type:'time',axisLabel:{hideOverlap:true,color}},yAxis:{type:'value',min:0,max:cfg.unit==='pct'?100:undefined,axisLabel:{formatter:'{value}'+suffix,color}},
                    dataZoom:[{type:'inside'},{type:'slider',height:18,bottom:6}],series});
                const fallback=el.nextElementSibling;
                if(fallback?.classList.contains('advdash-history-fallback'))fallback.style.display='none';
                instances.set(el,chart);observer?.observe(el);
            });
        }
        if(!refreshStarted&&document.querySelector('[data-disk-refresh]')){
            refreshStarted=true;
            document.addEventListener('input',e=>{if(e.target.closest('form[method="post"]'))dirty=true;});
            window.setInterval(()=>{if(!dirty&&!document.hidden&&!document.activeElement?.closest('form'))window.location.reload();},60000);
        }
    }
    function schedule(){if(!queued){queued=true;requestAnimationFrame(scan);}}
    function start(){
        new MutationObserver(records=>{if(records.some(r=>[...r.addedNodes,...r.removedNodes].some(n=>n.nodeType===1&&(n.matches?.('[data-disk-chart],[data-disk-refresh]')||n.querySelector?.('[data-disk-chart],[data-disk-refresh]')))))schedule();}).observe(document.body,{childList:true,subtree:true});
        window.addEventListener('load',schedule);window.addEventListener('resize',schedule);schedule();
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();
})();
