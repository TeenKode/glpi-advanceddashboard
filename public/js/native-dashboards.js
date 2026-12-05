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
            if (state.x.length) update.xAxis = state.x.map(a => a.type === 'category'
                ? {axisLabel:{rotate:0,hideOverlap:true,overflow:'truncate',width:Math.max(45,Math.min(120,Math.floor(w/5))),fontSize:small?10:12}}
                : {axisLabel:{hideOverlap:true,fontSize:small?10:12}});
            if (state.y.length) update.yAxis = state.y.map(a => a.type === 'category'
                ? {axisLabel:{rotate:0,hideOverlap:true,overflow:'truncate',width:Math.max(48,Math.min(180,Math.floor(w*0.34))),fontSize:small?10:12}}
                : {axisLabel:{hideOverlap:true,fontSize:small?10:12}});
            update.series = state.series.map(s => ({label:{show:!small && Boolean(s.label),fontSize:small?10:12}}));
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
            }
            const dashboard = window.GLPI?.Dashboard?.getActiveDashboard?.();
            for (const [field,max] of [[width,dashboard?.cols || 26],[height,dashboard?.rows || 24]]) {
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
