/**
 * -------------------------------------------------------------------------
 * Advanced Dashboards plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of Advanced Dashboards.
 *
 * Advanced Dashboards is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * Advanced Dashboards is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Advanced Dashboards. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @license   GPLv2+ https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/loonaire/glpi-advanceddashboard
 * -------------------------------------------------------------------------
 */

/**
 * Advanced Dashboards plugin for GLPI - front-end behaviour.
 *
 * Handles: the visual query builder of the source form, the previews, the
 * card form helpers and the drag & resize grid of the dashboard view page.
 *
 * Depends only on globals provided by GLPI: jQuery, CFG_GLPI and, on the
 * view page, GridStack and ECharts (loaded with the "dashboard" JS entry).
 *
 * Stored in public/js/advdash.js and served by front/asset.php (see setup.php).
 */
(function () {
    'use strict';

    // Only the plugin pages load this script (see setup.php); keep the guard
    // in case it gets included elsewhere.
    if (window.location.pathname.indexOf('/plugins/advanceddashboard/') === -1) {
        return;
    }

    // Read by the forms to warn when this script is not loaded at all.
    window.ADVDASH_LOADED = true;

    var ROOT = window.CFG_GLPI ? window.CFG_GLPI.root_doc : '';

    // GLPI injects the form contents through its tab AJAX (common.tabs.php)
    // after this script runs: never snapshot window.ADVADVDASH at load
    // time, read it lazily instead.
    function advCfg() {
        return window.ADVADVDASH || {};
    }

    function ajaxUrl() {
        var cfg = advCfg();
        return (cfg.view && cfg.view.ajaxUrl)
            ? cfg.view.ajaxUrl
            : ROOT + '/plugins/advanceddashboard/front/ajax.php';
    }

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    function $(sel, ctx) {
        return (ctx || document).querySelector(sel);
    }

    function $$(sel, ctx) {
        return Array.prototype.slice.call((ctx || document).querySelectorAll(sel));
    }

    /**
     * Listen to the "change" event of an element.
     *
     * The GLPI dropdowns (Dropdown::showFromArray, showYesNo...) are select2
     * widgets: select2 fires "change" through jQuery.trigger(), which does
     * NOT dispatch a native DOM event, so addEventListener('change') never
     * sees it. A jQuery handler receives both the native and the jQuery
     * events.
     */
    function onChange(el, handler) {
        if (!el) {
            return;
        }
        if (window.jQuery) {
            window.jQuery(el).on('change', handler);
        } else {
            el.addEventListener('change', handler);
        }
    }

    function escapeHtml(str) {
        return String(str === undefined || str === null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function parseJsonResponse(res) {
        return res.text().then(function (text) {
            try {
                return JSON.parse(text);
            } catch (e) {
                // Session expired (login page), PHP error page...: show the
                // beginning of the answer, it tells what went wrong.
                var excerpt = String(text || '')
                    .replace(/<script[\s\S]*?<\/script>|<style[\s\S]*?<\/style>/gi, ' ')
                    .replace(/<[^>]+>/g, ' ')
                    .replace(/\s+/g, ' ')
                    .trim()
                    .slice(0, 200);
                return {
                    ok: false,
                    error: 'HTTP ' + res.status + (excerpt ? ' – ' + excerpt : '')
                };
            }
        });
    }

    /**
     * POST to the plugin ajax endpoint. `data` is a plain object (values are
     * stringified like a form) or a URLSearchParams. Returns a Promise of the
     * parsed JSON answer.
     */
    function post(action, data) {
        var body;
        if (data instanceof URLSearchParams) {
            body = data;
        } else {
            body = new URLSearchParams();
            Object.keys(data || {}).forEach(function (key) {
                var val = data[key];
                if (Array.isArray(val)) {
                    val.forEach(function (v) {
                        body.append(key, v);
                    });
                } else if (val !== undefined && val !== null) {
                    body.append(key, val);
                }
            });
        }
        body.set('action', action);
        var csrf = document.querySelector('input[name="advdash_csrf"]');
        body.set('advdash_csrf', csrf ? csrf.value : '');
        return fetch(ajaxUrl(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                // Without it the request "prefers" HTML and, in debug mode,
                // GLPI prints the PHP warnings as HTML into the answer.
                'Accept': 'application/json'
            },
            body: body
        }).then(parseJsonResponse);
    }

    /**
     * Replace the content of an element with a HTML snippet, re-executing the
     * <script> it contains (the core Glpi\Dashboard\Widget class emits the
     * chart initializations as inline <script type="module">).
     */
    function inject(el, html) {
        var doc = new DOMParser().parseFromString('<body>' + (html || '') + '</body>', 'text/html');
        disposeCharts(el);
        el.innerHTML = '';
        Array.prototype.slice.call(doc.body.childNodes).forEach(function (node) {
            if (node.nodeType === 1 && node.tagName === 'SCRIPT') {
                // Scripts created through createElement are executed on
                // insertion (unlike the ones parsed by innerHTML).
                // The GLPI chart renderer emits inline module scripts.
                // Never activate arbitrary classic or external scripts.
                if (node.type !== 'module' || node.getAttribute('src')) {
                    return;
                }
                var script = document.createElement('script');
                script.type = 'module';
                var pageScript = document.querySelector('script[nonce]');
                if (pageScript && pageScript.nonce) {
                    script.nonce = pageScript.nonce;
                }
                script.textContent = node.textContent;
                el.appendChild(script);
            } else {
                el.appendChild(document.importNode(node, true));
            }
        });
    }

    function alertBox(kind, message) {
        return '<div class="alert alert-' + kind + ' py-2">' + escapeHtml(message) + '</div>';
    }

    function eachChart(ctx, callback) {
        if (!window.echarts) {
            return;
        }
        $$('.chart', ctx || document).forEach(function (div) {
            var inst = window.echarts.getInstanceByDom(div);
            if (inst) {
                callback(inst);
            }
        });
    }

    function resizeCharts(ctx) {
        eachChart(ctx, function (inst) {
            inst.resize();
        });
    }

    function disposeCharts(ctx) {
        eachChart(ctx, function (inst) {
            inst.dispose();
        });
    }

    /** Grid settings (Card::getGridConfig()), with safe defaults. */
    function gridConfig(cfg) {
        var grid = (cfg && cfg.grid) || {};
        return {
            columns: parseInt(grid.columns, 10) || 12,
            cellHeight: parseInt(grid.cellHeight, 10) || 80,
            margin: parseInt(grid.margin, 10) || 5
        };
    }

    /**
     * Scale the "big number" widgets to their card, like the native
     * dashboards do (GLPIDashboard.computeWidth() + jQuery fitText): without
     * it the number keeps a small fixed size whatever the card size.
     */
    function fitNumbers(ctx) {
        var narrow = document.documentElement.clientWidth <= 700
            || !!(ctx && ctx.closest && ctx.closest('.gs-1'));
        var compressor = narrow ? 1.8 : 1.16;
        $$('.big-number', ctx).forEach(function (card) {
            var width = card.clientWidth - 10;
            var height = card.clientHeight - 10;
            if (width <= 0 || height <= 0) {
                return;
            }
            // Wide cards: the height limits the text (2 lines: value + label).
            var base = width > height ? Math.min(width, height / 0.35 / 2) : width;
            var number = card.querySelector('.formatted-number');
            var label = card.querySelector('.label');
            if (number) {
                number.style.fontSize = (base / (compressor * 10)) + 'px';
            }
            if (label) {
                label.style.fontSize = Math.max(12, base / ((compressor - 0.2) * 10)) + 'px';
            }
        });
    }

    /** Resize the charts and the numbers of a container. */
    function fitContent(ctx) {
        resizeCharts(ctx);
        fitNumbers(ctx);
    }

    // ---------------------------------------------------------------
    // Source form: type switch + visual builder + preview
    // ---------------------------------------------------------------

    function readJsonAttr(el, name, def) {
        try {
            var val = JSON.parse(el.getAttribute(name) || 'null');
            return val === null ? def : val;
        } catch (e) {
            return def;
        }
    }

    function initSourceForm() {
        var builder = $('#advdash-visual-builder');
        if (!builder || builder.dataset.advInit) {
            return;
        }
        builder.dataset.advInit = '1';

        var form = builder.closest('form') || $('#advdash-source-form');
        var readonly = builder.dataset.readonly === '1';
        var i18n = readJsonAttr(builder, 'data-i18n', {});
        var typeSelect = $('select[name="source_type"]', form);
        var tableSelect = $('select[name="advdash_table"]', builder);
        var limitInput = $('#advdash-limit', builder);
        var jsonInput = $('#advdash-visual-json', builder);
        var errorBox = $('#advdash-builder-error', builder);
        var tableInfo = $('#advdash-table-info', builder);
        var sqlBox = $('#advdash-generated-sql', builder);
        var sqlState = $('#advdash-sql-state', builder);
        var sections = $$('.advdash-section', form);
        var DATE_PRESETS_OPS = ['=', '!=', '>', '>=', '<', '<=', 'BETWEEN'];

        var cols = [];        // [{name, type, num, date}] of the selected table
        var colMap = {};      // name => column info
        var currentTable = tableSelect ? tableSelect.value : (builder.dataset.columnsTable || '');

        function t(key, fallback) {
            return i18n[key] || fallback;
        }

        function currentType() {
            return typeSelect && typeSelect.value === 'sql' ? 'sql' : 'visual';
        }

        function toggleType() {
            sections.forEach(function (sec) {
                var hidden = sec.dataset.section !== currentType();
                // "d-none" too: hidden even without the plugin stylesheet.
                sec.classList.toggle('advdash-hidden', hidden);
                sec.classList.toggle('d-none', hidden);
            });
            scheduleSql();
        }

        // select2 widget: jQuery change only.
        onChange(typeSelect, toggleType);

        function showError(message) {
            if (!errorBox) {
                return;
            }
            errorBox.textContent = message || '';
            errorBox.classList.toggle('advdash-hidden', !message);
        }

        function container(kind) {
            return $('#advdash-builder-' + ({ columns: 'columns', where: 'wheres', order: 'order' }[kind]), builder);
        }

        function template(kind) {
            return document.getElementById('advdash-tpl-' + ({ columns: 'column', where: 'filter', order: 'order' }[kind]));
        }

        function rowsOf(kind) {
            var box = container(kind);
            return box ? $$('.advdash-row', box) : [];
        }

        // Empty state and column headers of each block.
        function refreshEmptyStates() {
            ['columns', 'where', 'order'].forEach(function (kind) {
                var box = container(kind);
                if (!box) {
                    return;
                }
                var block = box.closest('.advdash-block');
                var empty = rowsOf(kind).length === 0;
                var head = block && $('.advdash-grid-head', block);
                var note = block && $('.advdash-empty', block);
                if (head) {
                    head.classList.toggle('advdash-hidden', empty);
                }
                if (note) {
                    note.classList.toggle('advdash-hidden', !empty);
                }
            });
        }

        // -- Column selects.

        function setColumns(list) {
            cols = Array.isArray(list) ? list.filter(function (c) {
                return c && typeof c.name === 'string';
            }) : [];
            colMap = {};
            cols.forEach(function (c) {
                colMap[c.name] = c;
            });
            if (tableInfo) {
                tableInfo.textContent = cols.length ? cols.length + ' col.' : '';
            }
            $$('.advdash-colsel', builder).forEach(fillColSel);
            rowsOf('columns').forEach(updateColumnRow);
            rowsOf('where').forEach(updateFilterRow);
            refreshAliases();
        }

        function fillColSel(sel) {
            if (!sel) {
                return;
            }
            var current = sel.value || sel.dataset.pending || '';
            delete sel.dataset.pending;
            sel.innerHTML = '';
            var first = document.createElement('option');
            first.value = '';
            first.textContent = cols.length ? t('chooseColumn', '--') : t('chooseTable', '--');
            sel.appendChild(first);
            cols.forEach(function (col) {
                var opt = document.createElement('option');
                opt.value = col.name;
                // The name, then the SQL type: e.g. "date_creation · timestamp".
                opt.textContent = col.name + '  ·  ' + col.type;
                sel.appendChild(opt);
            });
            if (current && !colMap[current]) {
                // Stored column missing from the table: keep it visible.
                var missing = document.createElement('option');
                missing.value = current;
                missing.textContent = current + '  ·  ?';
                sel.appendChild(missing);
            }
            sel.value = current;
        }

        function infoOf(row) {
            var sel = row.querySelector('select[name="colsel"]');
            return sel ? colMap[sel.value] || null : null;
        }

        // Aggregations / period grouping allowed for the column type.
        function updateColumnRow(row) {
            var info = infoOf(row);
            var fn = row.querySelector('select[name="fn"]');
            var fmt = row.querySelector('select[name="fmt"]');
            if (fn) {
                Array.prototype.forEach.call(fn.options, function (opt) {
                    // SUM / AVG only make sense on numbers.
                    opt.disabled = (opt.value === 'SUM' || opt.value === 'AVG') && !!info && !info.num;
                });
                if (fn.selectedOptions[0] && fn.selectedOptions[0].disabled) {
                    fn.value = '';
                }
            }
            if (fmt) {
                var isDate = !!info && !!info.date;
                fmt.disabled = readonly || !isDate;
                if (!isDate) {
                    fmt.value = '';
                }
            }
        }

        function aliasFor(row) {
            var sel = row.querySelector('select[name="colsel"]');
            var fn = row.querySelector('select[name="fn"]');
            var fmt = row.querySelector('select[name="fmt"]');
            var col = sel ? sel.value : '';
            if (!col) {
                return '';
            }
            var alias = col;
            if (fmt && fmt.value) {
                alias += '_' + fmt.value;
            }
            if (fn && fn.value) {
                alias = fn.value + '_' + alias;
            }
            return alias;
        }

        // Result aliases, deduplicated like QueryBuilder::build() ("_2"...).
        function refreshAliases() {
            var seen = {};
            var aliases = [];
            rowsOf('columns').forEach(function (row) {
                var alias = aliasFor(row);
                if (alias) {
                    if (seen[alias]) {
                        var i = 2;
                        while (seen[alias + '_' + i]) {
                            i++;
                        }
                        alias += '_' + i;
                    }
                    seen[alias] = true;
                    aliases.push(alias);
                }
                var badge = row.querySelector('.advdash-alias');
                if (badge) {
                    badge.textContent = alias || '—';
                }
            });
            refreshOrderRefs(aliases);
            return aliases;
        }

        function refreshOrderRefs(aliases) {
            rowsOf('order').forEach(function (row) {
                var sel = row.querySelector('select[name="ref"]');
                var current = sel.value || sel.dataset.pending || '';
                delete sel.dataset.pending;
                sel.innerHTML = '';
                if (aliases.length === 0) {
                    var none = document.createElement('option');
                    none.value = '';
                    none.textContent = t('noSelected', '--');
                    sel.appendChild(none);
                }
                aliases.forEach(function (alias) {
                    var opt = document.createElement('option');
                    opt.value = alias;
                    opt.textContent = alias;
                    sel.appendChild(opt);
                });
                if (aliases.indexOf(current) !== -1) {
                    sel.value = current;
                }
            });
        }

        // Value inputs of a filter, according to the operator and the type.
        function updateFilterRow(row) {
            var op = row.querySelector('select[name="op"]');
            var preset = row.querySelector('select[name="preset"]');
            var val1 = row.querySelector('input[name="val1"]');
            var val2 = row.querySelector('input[name="val2"]');
            var and = row.querySelector('.advdash-and');
            if (!op || !val1 || !val2) {
                return;
            }
            var info = infoOf(row);
            var isDate = !!info && !!info.date;
            var noVal = (op.value === 'IS NULL' || op.value === 'IS NOT NULL');
            var between = op.value === 'BETWEEN';
            var presetAllowed = isDate && !noVal && DATE_PRESETS_OPS.indexOf(op.value) !== -1;

            if (preset) {
                if (!presetAllowed && preset.value !== '') {
                    preset.value = '';
                }
                preset.classList.toggle('advdash-hidden', !presetAllowed);
            }
            var usePreset = !!preset && preset.value !== '';

            val1.classList.toggle('advdash-hidden', noVal || (usePreset && !between));
            val1.disabled = readonly || usePreset;
            if (usePreset) {
                val1.value = '';
            }
            val2.classList.toggle('advdash-hidden', !between);
            if (and) {
                and.classList.toggle('advdash-hidden', !between);
            }

            var ph = t('valuePh', '');
            if (op.value === 'IN' || op.value === 'NOT IN') {
                ph = t('listPh', ph);
            } else if (op.value === 'LIKE' || op.value === 'NOT LIKE') {
                ph = t('likePh', ph);
            } else if (isDate) {
                ph = t('datePh', ph);
            }
            val1.placeholder = between ? t('fromPh', ph) + (isDate ? ' (' + t('datePh', '') + ')' : '') : ph;
            val2.placeholder = t('toPh', '') + (isDate ? ' (' + t('datePh', '') + ')' : '');
        }

        function addRow(kind, values) {
            var tpl = template(kind);
            var box = container(kind);
            if (!tpl || !box) {
                return null;
            }
            var frag = tpl.content.cloneNode(true);
            var row = frag.querySelector('.advdash-row');
            box.appendChild(frag);

            // The column/alias selects get their options from JS: the values
            // to restore are kept aside until the options exist (assigning
            // .value on an option-less <select> is silently dropped).
            var colsel = row.querySelector('select[name="colsel"]');
            var ref = row.querySelector('select[name="ref"]');
            if (values && colsel && values.colsel) {
                colsel.dataset.pending = values.colsel;
            }
            if (values && ref && values.ref) {
                ref.dataset.pending = values.ref;
            }
            fillColSel(colsel);

            if (values) {
                Object.keys(values).forEach(function (key) {
                    if (key === 'colsel' || key === 'ref') {
                        return;
                    }
                    var field = row.querySelector('[name="' + key + '"]');
                    if (field && values[key] !== undefined && values[key] !== null) {
                        field.value = values[key];
                    }
                });
            }

            if (kind === 'columns') {
                updateColumnRow(row);
                row.addEventListener('change', function (evt) {
                    if (evt.target.name === 'colsel') {
                        updateColumnRow(row);
                    }
                    refreshAliases();
                });
            }
            if (kind === 'where') {
                updateFilterRow(row);
                row.addEventListener('change', function () {
                    updateFilterRow(row);
                });
            }
            refreshAliases();
            refreshEmptyStates();
            return row;
        }

        $$('button[data-addrow]', builder).forEach(function (btn) {
            btn.addEventListener('click', function () {
                var row = addRow(btn.dataset.addrow);
                var first = row && row.querySelector('select');
                if (first) {
                    first.focus();
                }
                scheduleSql();
            });
        });

        // Delegated on the builder (not on document: the builder may be
        // re-rendered by the tab AJAX, which would stack the handlers).
        builder.addEventListener('click', function (evt) {
            var del = evt.target.closest ? evt.target.closest('.advdash-delrow') : null;
            var row = del && del.closest('.advdash-row');
            if (!row) {
                return;
            }
            row.remove();
            refreshAliases();
            refreshEmptyStates();
            scheduleSql();
        });

        function collect() {
            var cfg = {
                table: tableSelect ? tableSelect.value : currentTable,
                limit: limitInput ? parseInt(limitInput.value, 10) || 500 : 500,
                columns: [],
                where: [],
                order: []
            };
            rowsOf('columns').forEach(function (row) {
                var col = row.querySelector('select[name="colsel"]').value;
                if (!col) {
                    return;
                }
                cfg.columns.push({
                    col: col,
                    fn: row.querySelector('select[name="fn"]').value,
                    fmt: row.querySelector('select[name="fmt"]').value
                });
            });
            rowsOf('where').forEach(function (row) {
                var col = row.querySelector('select[name="colsel"]').value;
                var op = row.querySelector('select[name="op"]').value;
                if (!col) {
                    return;
                }
                var val1 = row.querySelector('input[name="val1"]').value;
                var val2 = row.querySelector('input[name="val2"]').value;
                var preset = row.querySelector('select[name="preset"]').value;
                var val;
                if (op === 'BETWEEN') {
                    val = [val1, val2];
                } else if (op === 'IS NULL' || op === 'IS NOT NULL') {
                    val = '';
                } else {
                    val = val1;
                }
                cfg.where.push({ col: col, op: op, val: val, preset: preset });
            });
            rowsOf('order').forEach(function (row) {
                var ref = row.querySelector('select[name="ref"]').value;
                if (!ref) {
                    return;
                }
                cfg.order.push({ col: ref, dir: row.querySelector('select[name="dir"]').value });
            });
            return cfg;
        }

        function fill(cfg) {
            ['columns', 'where', 'order'].forEach(function (kind) {
                var box = container(kind);
                if (box) {
                    box.innerHTML = '';
                }
            });
            (cfg.columns || []).forEach(function (col) {
                addRow('columns', { colsel: col.col, fn: col.fn, fmt: col.fmt });
            });
            (cfg.where || []).forEach(function (w) {
                var val = Array.isArray(w.val) ? w.val : [w.val || '', ''];
                addRow('where', {
                    colsel: w.col, op: w.op, preset: w.preset || '',
                    val1: val[0], val2: val[1] || ''
                });
            });
            (cfg.order || []).forEach(function (o) {
                addRow('order', { ref: o.col, dir: o.dir });
            });
            refreshAliases();
            refreshEmptyStates();
        }

        function loadColumns(table) {
            showError('');
            if (!table) {
                setColumns([]);
                return Promise.resolve();
            }
            if (tableInfo) {
                tableInfo.textContent = t('loading', '…');
            }
            return post('table_columns', { table: table }).then(function (res) {
                if (!res.ok) {
                    setColumns([]);
                    showError(t('columnsError', '%s').replace('%s', res.error || ''));
                    return;
                }
                // "details" (name + type); plain names from older versions.
                setColumns(res.details || (res.columns || []).map(function (name) {
                    return { name: name, type: '', num: false, date: false };
                }));
            }).catch(function () {
                setColumns([]);
                showError(t('columnsError', '%s').replace('%s', t('networkError', 'Network error')));
            });
        }

        onChange(tableSelect, function () {
            var table = tableSelect.value;
            if (table === currentTable) {
                return;
            }
            var hasRows = rowsOf('columns').length + rowsOf('where').length + rowsOf('order').length > 0;
            if (hasRows && !window.confirm(t('confirmTable', 'Continue?'))) {
                // Back to the previous table, without firing this handler.
                if (window.jQuery) {
                    window.jQuery(tableSelect).val(currentTable).trigger('change.select2');
                } else {
                    tableSelect.value = currentTable;
                }
                return;
            }
            currentTable = table;
            fill({});
            loadColumns(table).then(function () {
                // A new table: start with one empty column row.
                if (table && !readonly && rowsOf('columns').length === 0) {
                    addRow('columns');
                }
                scheduleSql();
            });
        });

        // -- Live generated SQL (built server side, never executed here).

        var sqlTimer = null;
        var sqlRequest = 0;
        function scheduleSql() {
            if (!sqlBox) {
                return;
            }
            if (sqlTimer) {
                window.clearTimeout(sqlTimer);
            }
            sqlTimer = window.setTimeout(refreshSql, 400);
        }

        function refreshSql() {
            sqlTimer = null;
            if (currentType() !== 'visual') {
                return;
            }
            var cfg = collect();
            if (!cfg.table || cfg.columns.length === 0) {
                sqlBox.textContent = '';
                sqlBox.classList.remove('text-danger');
                if (sqlState) {
                    sqlState.textContent = '';
                }
                return;
            }
            var request = ++sqlRequest;
            if (sqlState) {
                sqlState.textContent = '…';
            }
            post('build_sql', { visual_config: JSON.stringify(cfg) }).then(function (res) {
                if (request !== sqlRequest) {
                    return; // a newer request is pending
                }
                if (sqlState) {
                    sqlState.textContent = '';
                }
                sqlBox.classList.toggle('text-danger', !res.ok);
                sqlBox.textContent = res.ok ? res.sql : res.error;
            }).catch(function () {
                if (request === sqlRequest && sqlState) {
                    sqlState.textContent = t('networkError', 'Network error');
                }
            });
        }

        builder.addEventListener('change', scheduleSql);
        builder.addEventListener('input', function (evt) {
            if (evt.target.matches && evt.target.matches('input')) {
                scheduleSql();
            }
        });

        function syncJson() {
            if (jsonInput) {
                jsonInput.value = currentType() === 'visual' ? JSON.stringify(collect()) : '';
            }
        }

        if (form) {
            form.addEventListener('submit', syncJson);
        }

        // -- Preview (works in both modes).
        var previewBtn = $('#advdash-preview-btn', form);
        var previewChart = $('#advdash-preview-chart', form);
        if (previewBtn && previewChart) {
            previewBtn.addEventListener('click', function () {
                syncJson();
                var info = $('#advdash-preview-info', form);
                var result = $('#advdash-preview-result', form);
                var sqlEditor = $('#advdash-sql-editor', form);
                var widgetSelect = $('#advdash-preview-widget', form);
                info.textContent = '';
                previewBtn.disabled = true;

                post('preview_source', {
                    source_type: currentType(),
                    query: sqlEditor ? sqlEditor.value : '',
                    visual_config: currentType() === 'visual' ? JSON.stringify(collect()) : '',
                    preview_widget: widgetSelect ? widgetSelect.value : ''
                }).then(function (res) {
                    previewBtn.disabled = false;
                    if (!res.ok) {
                        inject(previewChart, '');
                        inject(result, alertBox('danger', res.error));
                        return;
                    }
                    if (sqlBox && currentType() === 'visual') {
                        sqlBox.classList.remove('text-danger');
                        sqlBox.textContent = res.sql;
                    }
                    info.textContent = res.count + ' row(s)'
                        + (res.truncated ? ' (truncated)' : '')
                        + ' - ' + res.elapsed + 's';
                    inject(result, res.table_html || '');
                    inject(previewChart, res.chart_html || '');
                    window.setTimeout(function () {
                        fitContent(previewChart);
                    }, 50);
                }).catch(function () {
                    previewBtn.disabled = false;
                    inject(previewChart, '');
                    inject(result, alertBox('danger', t('networkError', 'Network error')));
                });
            });
        }

        // -- Init: the columns of the stored table are embedded in the page,
        // no AJAX round trip is needed to display the stored query.
        var config = readJsonAttr(builder, 'data-config', {});
        var embedded = readJsonAttr(builder, 'data-columns', []);
        if (currentTable && builder.dataset.columnsTable === currentTable && embedded.length) {
            setColumns(embedded);
            fill(config);
            scheduleSql();
        } else {
            loadColumns(currentTable).then(function () {
                fill(config);
                scheduleSql();
            });
        }
        refreshEmptyStates();
    }

    // ---------------------------------------------------------------
    // Card form
    // ---------------------------------------------------------------

    function initCardForm() {
        var box = $('#advdash-card-form');
        if (!box || box.dataset.advInit) {
            return;
        }
        box.dataset.advInit = '1';

        // #advdash-card-form is the card <div> INSIDE the <form>: FormData()
        // needs the <form> element itself.
        var form = box.closest('form');

        // The data-* attribute is always present; the inline script may not
        // have been executed when this runs.
        var cfg = null;
        if (box.dataset.advdashConfig) {
            try {
                cfg = JSON.parse(box.dataset.advdashConfig);
            } catch (e) {
                cfg = null;
            }
        }
        cfg = cfg || advCfg().card || {};
        var kinds = cfg.widget_kinds || {};
        var typeSelect = $('#advdash-widgettype', box);

        function currentKind() {
            return (typeSelect && kinds[typeSelect.value]) || 'multi';
        }

        function applyKind() {
            var kind = currentKind();
            $$('.advdash-opt', box).forEach(function (opt) {
                var show = (opt.dataset.show || '').split(/\s+/);
                opt.classList.toggle('advdash-hidden', show.indexOf(kind) === -1);
            });
        }

        if (typeSelect) {
            onChange(typeSelect, applyKind);
            applyKind();
        }

        function fillMapping(columns) {
            $$('select[name^="opt["]', box).forEach(function (sel) {
                if (sel.name.indexOf('label_col') === -1
                    && sel.name.indexOf('value_cols') === -1
                    && sel.name.indexOf('series_col') === -1
                    && sel.name.indexOf('url_col') === -1) {
                    return;
                }
                var current = Array.prototype.slice.call(sel.selectedOptions).map(function (o) {
                    return o.value;
                });
                var multiple = sel.multiple;
                sel.innerHTML = multiple ? '' : '<option value=""></option>';
                columns.forEach(function (col) {
                    var opt = document.createElement('option');
                    opt.value = col;
                    opt.textContent = col;
                    if (current.indexOf(col) !== -1) {
                        opt.selected = true;
                    }
                    sel.appendChild(opt);
                });
            });
            var note = $('#advdash-mapping-note', box);
            if (note) {
                note.textContent = '';
            }
        }

        // select2 widget: jQuery change only.
        var sourceSelect = $('select[name="sources_id"]', box);
        onChange(sourceSelect, function () {
            var note = $('#advdash-mapping-note', box);
            if (!sourceSelect.value || sourceSelect.value === '0') {
                fillMapping([]);
                return;
            }
            post('source_columns', { sources_id: sourceSelect.value }).then(function (res) {
                if (res.ok) {
                    fillMapping(res.columns || []);
                } else if (note) {
                    note.textContent = res.error;
                }
            });
        });

        var previewBtn = $('#advdash-preview-btn', box);
        var previewChart = $('#advdash-preview-chart', box);
        var widthSelect = $('#advdash-grid-w', box);
        var heightSelect = $('#advdash-grid-h', box);
        var grid = gridConfig(cfg);

        // Give the preview the size the card will have in the grid (relative
        // width, fixed row height), so the chart is previewed as displayed.
        function sizePreview() {
            if (!previewChart || !widthSelect || !heightSelect) {
                return;
            }
            var cols = Math.max(1, Math.min(grid.columns, parseInt(widthSelect.value, 10) || 4));
            var rows = Math.max(1, parseInt(heightSelect.value, 10) || 4);
            previewChart.classList.add('advdash-sized');
            previewChart.style.width = 'calc(' + (cols / grid.columns * 100) + '% - ' + (2 * grid.margin) + 'px)';
            previewChart.style.minWidth = '200px';
            previewChart.style.height = (rows * grid.cellHeight - 2 * grid.margin) + 'px';
            fitContent(previewChart);
        }
        onChange(widthSelect, sizePreview);
        onChange(heightSelect, sizePreview);

        if (form && previewBtn && previewChart) {
            previewBtn.addEventListener('click', function () {
                previewBtn.disabled = true;
                sizePreview();
                post('preview_card', new URLSearchParams(new FormData(form))).then(function (res) {
                    previewBtn.disabled = false;
                    inject(previewChart, res.ok ? res.html : alertBox('danger', res.error));
                    // The charts are drawn by module scripts (asynchronous).
                    window.setTimeout(function () {
                        fitContent(previewChart);
                    }, 50);
                }).catch(function () {
                    previewBtn.disabled = false;
                    inject(previewChart, alertBox('danger', 'Network error'));
                });
            });
        }
    }

    // ---------------------------------------------------------------
    // Dashboard view page: gridstack + refresh
    // ---------------------------------------------------------------

    function initView() {
        var gridEl = $('#advdash-grid');
        if (!gridEl || gridEl.dataset.advInit || !window.GridStack) {
            return;
        }
        gridEl.dataset.advInit = '1';
        var cfg = advCfg().view || {};
        var gridCfg = gridConfig(cfg);
        // Below this grid width, the cards are stacked on a single column
        // (same threshold as the native dashboards).
        var MOBILE_MAX_WIDTH = 768;
        var switchingLayout = false;

        function currentPositions() {
            return $$('.grid-stack-item', gridEl).map(function (item) {
                // GridStack removes the gs-w/gs-h attributes when they equal
                // 1: read its node first, the attributes as a fallback.
                var node = item.gridstackNode || {};
                function attr(name, def) {
                    var val = parseInt(item.getAttribute(name), 10);
                    return isNaN(val) ? def : val;
                }
                return {
                    i: parseInt(item.getAttribute('gs-id'), 10),
                    x: node.x !== undefined ? node.x : attr('gs-x', 0),
                    y: node.y !== undefined ? node.y : attr('gs-y', 0),
                    w: node.w !== undefined ? node.w : attr('gs-w', 1),
                    h: node.h !== undefined ? node.h : attr('gs-h', 1)
                };
            });
        }

        var saveTimer = null;
        function savePositions() {
            // Never save the temporary single column layout of small screens.
            if (!cfg.canMove || switchingLayout || grid.getColumn() !== gridCfg.columns) {
                return;
            }
            if (saveTimer) {
                window.clearTimeout(saveTimer);
            }
            saveTimer = window.setTimeout(function () {
                post('save_grid', {
                    dashboards_id: cfg.dashboardsId,
                    positions: JSON.stringify(currentPositions())
                }).then(function (res) {
                    if (!res.ok && window.glpi_toast_error) {
                        window.glpi_toast_error(res.error);
                    }
                });
            }, 600);
        }

        var grid = window.GridStack.init({
            column: gridCfg.columns,
            // Fixed row height: the default "auto" makes square rows, so the
            // height of the cards would follow the width of the screen.
            cellHeight: gridCfg.cellHeight,
            margin: gridCfg.margin,
            float: true,
            animate: false,
            staticGrid: !cfg.canMove,
            handle: '.grid-stack-item-content',
            draggable: {
                cancel: 'textarea, a, .advdash-card-tool, .advdash-tablewrap'
            }
        }, gridEl);

        /**
         * Single column on small screens, back to the full grid otherwise.
         * Mirrors GLPIDashboard.switchColumnLayout(): GridStack's own
         * "columnOpts" is avoided (infinite recursion with float:true in
         * v12), the float mode is disabled during the switch, and the 12
         * columns layout is restored from the GridStack cache.
         */
        function switchColumnLayout() {
            var width = gridEl.clientWidth;
            var mobile = width > 0 && width < MOBILE_MAX_WIDTH;
            var current = grid.getColumn();
            if (mobile === (current === 1)) {
                return;
            }
            switchingLayout = true;
            try {
                grid.float(false);
                if (mobile) {
                    grid.column(1, 'compact');
                } else {
                    grid.column(gridCfg.columns, 'moveScale');
                }
                grid.float(true);
                // No drag & drop on the single column layout.
                grid.setStatic(mobile || !cfg.canMove);
            } finally {
                switchingLayout = false;
            }
            fitContent(gridEl);
        }
        switchColumnLayout();

        if (cfg.canMove) {
            grid.on('change', savePositions);
        }
        grid.on('resizestop', function (evt, el) {
            fitContent(el);
        });

        // The charts are initialized by the module scripts of the widgets,
        // possibly before the grid has given its final size to the cards:
        // resize them (and the numbers) whenever their card changes size.
        if (window.ResizeObserver) {
            var observer = new ResizeObserver(function (entries) {
                entries.forEach(function (entry) {
                    fitContent(entry.target);
                });
            });
            $$('.grid-stack-item-content', gridEl).forEach(function (content) {
                observer.observe(content);
            });
        }
        var resizeFrame = null;
        window.addEventListener('resize', function () {
            if (resizeFrame !== null) {
                window.cancelAnimationFrame(resizeFrame);
            }
            resizeFrame = window.requestAnimationFrame(function () {
                resizeFrame = null;
                switchColumnLayout();
                fitContent(gridEl);
            });
        });
        fitNumbers(gridEl);
        window.setTimeout(function () {
            fitContent(gridEl);
        }, 500);

        // Auto refresh of the cards.
        $$('.advdash-card', gridEl).forEach(function (card) {
            var delay = parseInt(card.dataset.refresh, 10) || 0;
            if (delay < 60) {
                return;
            }
            window.setInterval(function () {
                if (document.hidden) {
                    return;
                }
                post('get_card', { id: card.dataset.cardId }).then(function (res) {
                    if (!res.ok) {
                        return;
                    }
                    var tools = card.querySelector('.advdash-card-tool');
                    inject(card, res.html);
                    if (tools) {
                        card.insertBefore(tools, card.firstChild);
                    }
                    fitNumbers(card);
                });
            }, delay * 1000);
        });
    }

    // ---------------------------------------------------------------
    // Bootstrap.
    //
    // On the view page, this script is loaded at the bottom of the page,
    // after GridStack/ECharts and BEFORE the deferred module scripts of the
    // widgets: initializing the grid right now gives the cards their size
    // before the charts are drawn.
    //
    // On the form pages, GLPI injects the form contents asynchronously
    // (common.tabs.php): binding must therefore be re-run on DOM changes.
    // All init functions are idempotent through a dataset.advInit guard.
    // ---------------------------------------------------------------

    function initAll() {
        initView();
        initSourceForm();
        initCardForm();
    }

    var initTimer = null;
    function scheduleInit() {
        if (initTimer !== null) {
            window.clearTimeout(initTimer);
        }
        initTimer = window.setTimeout(function () {
            initTimer = null;
            initAll();
        }, 100);
    }

    initAll();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scheduleInit);
    }
    window.addEventListener('load', scheduleInit);

    if (window.MutationObserver) {
        var domWatcher = new MutationObserver(scheduleInit);
        domWatcher.observe(document.body || document.documentElement, { childList: true, subtree: true });
    }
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
