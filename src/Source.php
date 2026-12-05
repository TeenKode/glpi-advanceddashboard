<?php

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

namespace GlpiPlugin\Advanceddashboard;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

use CommonDBTM;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use Log;
use Session;

/**
 * A data source feeding the dashboard cards: either a raw SQL query, or a
 * query built with the visual editor (stored as a JSON configuration).
 */
class Source extends CommonDBTM
{
    /**
     * Name of the table for this class
     * @var string
     */
    public static string $rightname = 'plugin_advanceddashboard';

    public const TYPE_SQL    = 'sql';
    public const TYPE_VISUAL = 'visual';

    /** Maximum number of rows fetched to feed a widget. */
    public const MAX_ROWS = 1000;

    public static function getTypeName($nb = 0)
    {
        return _n('Advanced dashboard data source', 'Advanced dashboard data sources', $nb, 'advanceddashboard');
    }

    public static function getSectorizedDetails(): array
    {
        return ['config', self::class];
    }

    public static function getIcon(): string
    {
        return 'ti ti-database';
    }

    public static function canView(): bool
    {
        return Access::read();
    }

    public static function canUpdate(): bool
    {
        return Access::edit();
    }

    public static function canCreate(): bool
    {
        return static::canUpdate();
    }

    public static function canPurge(): bool
    {
        return static::canUpdate();
    }

    public static function canDelete(): bool
    {
        return static::canUpdate();
    }

    /**
     * Available source types.
     *
     * @return array<string, string>
     */
    public static function getTypes(): array
    {
        return [
            self::TYPE_SQL    => __('SQL query', 'advanceddashboard'),
            self::TYPE_VISUAL => __('Visual editor', 'advanceddashboard'),
        ];
    }

    public function post_getEmpty()
    {
        $this->fields['is_active']    = 1;
        $this->fields['source_type']  = self::TYPE_VISUAL;
        $this->fields['visual_config'] = json_encode(
            QueryBuilder::cleanConfig([]),
            JSON_UNESCAPED_UNICODE
        );
    }

    /**
     * All the active sources, id => name (for the dropdowns).
     *
     * @return array<int, string>
     */
    public static function getList(): array
    {
        global $DB;

        if (!static::canView()) {
            return [];
        }
        if (!$DB->tableExists(static::getTable())) {
            return [];
        }

        $list = [];
        $iterator = $DB->request([
            'SELECT' => ['id', 'name'],
            'FROM'   => static::getTable(),
            'WHERE'  => [
                'is_active'  => 1,
                'is_deleted' => 0,
            ],
            'ORDER'  => 'name',
        ]);
        foreach ($iterator as $row) {
            $list[$row['id']] = $row['name'];
        }

        return $list;
    }

    public function rawSearchOptions()
    {
        $tab = [];

        $tab[] = [
            'id'    => 'common',
            'table' => static::getTable(),
            'field' => 'completename',
            'name'  => static::getTypeName(1),
        ];

        $tab[] = [
            'id'                 => '1',
            'table'              => static::getTable(),
            'field'              => 'name',
            'name'               => __('Name'),
            'datatype'           => 'itemlink',
            'massiveaction'      => false,
        ];

        $tab[] = [
            'id'                 => '2',
            'table'              => static::getTable(),
            'field'              => 'source_type',
            'name'               => __('Type'),
            'datatype'           => 'specific',
            'searchtype'         => 'equals',
        ];

        $tab[] = [
            'id'                 => '3',
            'table'              => static::getTable(),
            'field'              => 'comment',
            'name'               => __('Comments'),
            'datatype'           => 'text',
        ];

        $tab[] = [
            'id'                 => '4',
            'table'              => static::getTable(),
            'field'              => 'is_active',
            'name'               => __('Active'),
            'datatype'           => 'bool',
            'condition'          => 1,
        ];

        $tab[] = [
            'id'                 => '5',
            'table'              => static::getTable(),
            'field'              => 'date_mod',
            'name'               => __('Last update'),
            'datatype'           => 'datetime',
            'width'              => 10,
            'massiveaction'      => false,
        ];

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        switch ($field) {
            case 'source_type':
                $types = static::getTypes();
                return $types[$values[$field]] ?? $values[$field];
            case 'is_active':
                return $values[$field] ? __('Yes') : __('No');
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);
        $this->addStandardTab(Log::class, $ong, $options);

        return $ong;
    }

    public function prepareInputForAdd($input)
    {
        if (($input = $this->sanitizeInput($input)) === false) {
            return false;
        }

        $input['date_creation'] = date('Y-m-d H:i:s');
        $input['date_mod']      = $input['date_creation'];

        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        if (($input = $this->sanitizeInput($input)) === false) {
            return false;
        }

        $input['date_mod'] = date('Y-m-d H:i:s');

        return $input;
    }

    /**
     * Check and clean the posted values: the raw SQL is validated (not run),
     * and the visual configuration is validated and normalized by building
     * its SQL statement.
     *
     * @param array $input
     *
     * @return array|false
     */
    private function sanitizeInput($input)
    {
        $type = $input['source_type'] ?? ($this->fields['source_type'] ?? self::TYPE_SQL);
        if (!array_key_exists($type, static::getTypes())) {
            $type = self::TYPE_SQL;
        }
        $input['source_type'] = $type;

        if (isset($input['name'])) {
            $input['name'] = trim($input['name']);
            if ($input['name'] === '') {
                Session::addMessageAfterRedirect(
                    __('The name of the source is required.', 'advanceddashboard'),
                    false,
                    ERROR
                );
                return false;
            }
        } else if (trim((string) ($this->fields['name'] ?? '')) === '') {
            Session::addMessageAfterRedirect(
                __('The name of the source is required.', 'advanceddashboard'),
                false,
                ERROR
            );
            return false;
        }

        if (isset($input['is_active'])) {
            $input['is_active'] = (int) $input['is_active'] ? 1 : 0;
        }
        if (isset($input['comment'])) {
            $input['comment'] = trim($input['comment']);
        }

        // Raw SQL validation (the query is not executed here). Only for the
        // SQL sources: the textarea is posted in visual mode too, and an old
        // query left in it must not block the save of a visual source.
        if (isset($input['query'])) {
            $query = trim((string) $input['query']);
            if ($query !== '' && $type === self::TYPE_SQL) {
                try {
                    QueryRunner::sanitizeSql($query);
                } catch (\RuntimeException $e) {
                    Session::addMessageAfterRedirect(
                        sprintf(__('The SQL query is refused: %s', 'advanceddashboard'), $e->getMessage()),
                        false,
                        ERROR
                    );
                    return false;
                }
            } else if ($type === self::TYPE_SQL) {
                Session::addMessageAfterRedirect(
                    __('The SQL query is empty.', 'advanceddashboard'),
                    false,
                    ERROR
                );
                return false;
            }
            $input['query'] = $query;
        } else if ($type === self::TYPE_SQL && trim((string) ($this->fields['query'] ?? '')) === '') {
            Session::addMessageAfterRedirect(
                __('The SQL query is empty.', 'advanceddashboard'),
                false,
                ERROR
            );
            return false;
        }

        // The visual configuration is posted by the JS of the form: an empty
        // value means the script did not run. Keep the stored query then, so
        // that the other fields (name, comment...) can still be saved.
        if (
            isset($input['visual_config'])
            && trim((string) $input['visual_config']) === ''
            && !$this->isNewItem()
            && trim((string) ($this->fields['visual_config'] ?? '')) !== ''
        ) {
            unset($input['visual_config']);
        }

        // Visual configuration validation (its SQL is generated and checked).
        if (isset($input['visual_config'])) {
            $raw = $input['visual_config'];
            if (trim((string) $raw) !== '') {
                try {
                    $cfg = QueryBuilder::cleanConfig($raw);
                    // Generating the SQL validates the whole configuration.
                    QueryBuilder::build($cfg);
                } catch (\RuntimeException $e) {
                    Session::addMessageAfterRedirect(
                        sprintf(__('The visual query is invalid: %s', 'advanceddashboard'), $e->getMessage()),
                        false,
                        ERROR
                    );
                    return false;
                }
                // Store the canonical (cleaned) configuration.
                $input['visual_config'] = json_encode($cfg, JSON_UNESCAPED_UNICODE);
            } else if ($type === self::TYPE_VISUAL) {
                Session::addMessageAfterRedirect(
                    __('The visual query is empty.', 'advanceddashboard'),
                    false,
                    ERROR
                );
                return false;
            }
        } else if ($type === self::TYPE_VISUAL && trim((string) ($this->fields['visual_config'] ?? '')) === '') {
            Session::addMessageAfterRedirect(
                __('The visual query is empty.', 'advanceddashboard'),
                false,
                ERROR
            );
            return false;
        }

        return $input;
    }

    /**
     * The SQL statement effectively executed by this source.
     *
     * @return string
     *
     * @throws \RuntimeException When the configuration cannot be turned into SQL.
     */
    public function getSql(): string
    {
        if ($this->fields['source_type'] === self::TYPE_SQL) {
            $sql = trim((string) ($this->fields['query'] ?? ''));
            if ($sql === '') {
                throw new \RuntimeException(__('The SQL query is empty.', 'advanceddashboard'));
            }
            return $sql;
        }

        $cfg = json_decode((string) ($this->fields['visual_config'] ?? ''), true);
        if (!is_array($cfg)) {
            throw new \RuntimeException(__('The visual query is invalid.', 'advanceddashboard'));
        }

        return QueryBuilder::build($cfg);
    }

    /**
     * Execute the source and return its normalized result.
     *
     * @param int $maxrows
     *
     * @return array The QueryRunner result, plus a 'error' key (null on success).
     */
    public function getData(int $maxrows = self::MAX_ROWS): array
    {
        try {
            Access::requireRead();
            if ((int) $this->fields['is_active'] !== 1 || (int) $this->fields['is_deleted'] === 1
                || !$this->can($this->getID(), READ)) {
                throw new \RuntimeException(__('Data source unavailable.', 'advanceddashboard'));
            }
            $result = QueryRunner::run($this->getSql(), $maxrows);
            $result['error'] = null;
            return $result;
        } catch (\RuntimeException $e) {
            return [
                'error'     => $e->getMessage(),
                'columns'   => [],
                'rows'      => [],
                'count'     => 0,
                'truncated' => false,
                'elapsed'   => 0,
            ];
        }
    }

    /**
     * The output columns of the source (short execution, used to configure
     * the data mapping of the cards). Empty on error.
     *
     * @return array<int, string>
     */
    public function getOutputColumns(): array
    {
        $data = $this->getData(1);

        return $data['error'] === null ? $data['columns'] : [];
    }

    /**
     * Fields rendered by the generic GLPI form (generic_show_form.html.twig),
     * in this order: the other columns of the table (users_id, query,
     * visual_config...) are handled by the editors of showForm().
     *
     * @return array<int, string>
     */
    public function getFormFields(): array
    {
        return ['name', 'is_active', 'comment'];
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);

        $canedit = $this->can($ID > 0 ? $ID : -1, $ID > 0 ? UPDATE : CREATE);
        if (!$canedit && !$this->canView()) {
            return false;
        }

        $type = (string) ($this->fields['source_type'] ?? self::TYPE_SQL);
        if (!array_key_exists($type, static::getTypes())) {
            $type = self::TYPE_SQL;
        }

        $cfg = json_decode((string) ($this->fields['visual_config'] ?? ''), true);
        $cfg = QueryBuilder::cleanConfig(is_array($cfg) ? $cfg : []);

        // The editors are plain HTML driven by public/js/advdash.js; they are
        // inserted in the standard GLPI form by the Twig template.
        ob_start();
        try {
            $this->renderScriptCheck();
            $this->renderSqlEditor($canedit, $type === self::TYPE_SQL);
            $this->renderVisualEditor($cfg, $canedit, $type === self::TYPE_VISUAL);
            $this->renderPreview();
            // Row templates used by the JS builder (clone + set values). The
            // content of a <template> is inert: it is never posted.
            $this->renderBuilderTemplates($canedit);
        } finally {
            $editors_html = (string) ob_get_clean();
        }

        echo Access::csrfField();
        TemplateRenderer::getInstance()->display('@advanceddashboard/source.form.html.twig', [
            'item'         => $this,
            'params'       => $options + ['canedit' => $canedit],
            'canedit'      => $canedit,
            'source_types' => static::getTypes(),
            'editors_html' => $editors_html,
        ]);

        return true;
    }

    /**
     * Warning displayed when the script of the plugin did not run (blocked or
     * unreachable file): without it the visual editor and the previews are
     * inert, so say it instead of showing a silently broken form.
     *
     * @return void
     */
    private function renderScriptCheck(): void
    {
        global $CFG_GLPI;

        $url = $CFG_GLPI['root_doc'] . '/plugins/advanceddashboard/front/asset.php?file=advdash.js';
        echo "<div id='advdash-script-missing' class='alert alert-danger d-none' role='alert'>"
            . "<i class='ti ti-alert-triangle'></i> "
            . htmlescape(sprintf(
                __('The script of the plugin is not loaded: the visual editor and the previews cannot work. Check in the browser console that %s is reachable.', 'advanceddashboard'),
                $url
            ))
            . "</div>";
        echo "<script>window.setTimeout(function () {"
            . " if (!window.ADVDASH_LOADED) {"
            . " var el = document.getElementById('advdash-script-missing');"
            . " if (el) { el.classList.remove('d-none'); }"
            . " }"
            . " }, 3000);</script>";
    }

    /**
     * Raw SQL editor (shown when the source type is "SQL query").
     *
     * @param bool $canedit
     * @param bool $visible Whether the section is initially displayed.
     *
     * @return void
     */
    private function renderSqlEditor(bool $canedit, bool $visible): void
    {
        // "d-none" (core) and "advdash-hidden" (plugin): the right section
        // stays hidden even if the plugin stylesheet is missing.
        echo "<div class='advdash-section advdash-sql mb-3" . ($visible ? '' : ' advdash-hidden d-none') . "'"
            . " data-section='sql'>";
        echo "<label class='form-label fw-bold' for='advdash-sql-editor'><i class='ti ti-code'></i> "
            . htmlescape(__('SQL query', 'advanceddashboard')) . "</label>";
        echo "<textarea name='query' id='advdash-sql-editor' rows='12' spellcheck='false'"
            . " class='form-control font-monospace advdash-sql-editor'" . ($canedit ? '' : ' readonly') . ">"
            . htmlescape((string) ($this->fields['query'] ?? '')) . "</textarea>";
        echo "<div class='form-text'>" . htmlescape(
            __(
                'Single SELECT (or WITH...SELECT) statement. No ";", no SQL comments, no write/'
                . 'file functions. A row limit and an execution timeout are applied automatically.',
                'advanceddashboard'
            )
        ) . "</div>";
        echo "</div>";
    }

    /**
     * Preview of the results (both source types), without saving.
     *
     * @return void
     */
    private function renderPreview(): void
    {
        echo "<div class='advdash-block advdash-previewblock mb-3'>";
        echo "<div class='advdash-preview-bar d-flex flex-wrap align-items-center gap-2'>";
        echo "<button type='button' class='btn btn-sm btn-primary' id='advdash-preview-btn'>"
            . "<i class='ti ti-eye'></i> " . htmlescape(__('Preview the results', 'advanceddashboard')) . "</button>";
        echo "<select id='advdash-preview-widget' class='form-select form-select-sm' style='max-width: 250px'"
            . " aria-label='" . htmlescape(__('Widget type', 'advanceddashboard')) . "'>";
        echo "<option value=''>" . htmlescape(__('Table (raw data)', 'advanceddashboard')) . "</option>";
        foreach (Card::getWidgetTypes() as $key => $wtype) {
            if ($wtype['kind'] === 'text') {
                continue;
            }
            echo "<option value='" . htmlescape($key) . "'>" . htmlescape($wtype['label']) . "</option>";
        }
        echo "</select>";
        echo "<span id='advdash-preview-info' class='text-secondary small'></span>";
        echo "</div>";
        echo "<div id='advdash-preview-result' class='mt-2'></div>";
        // The "dashboard" class scopes the core widget styles (dashboard.scss).
        echo "<div class='dashboard advdash-dashboard'>"
            . "<div id='advdash-preview-chart' class='advdash-preview-chart mt-2'></div></div>";
        echo "</div>";
    }


    /**
     * The visual query editor: table, selected columns, filters, order and
     * the live generated SQL. The rows are built by the JS from the
     * <template> elements of renderBuilderTemplates().
     *
     * The columns of the current table are embedded in the page (data-columns)
     * so that the stored query is displayed without any AJAX round trip.
     *
     * @param array $cfg     Clean configuration (QueryBuilder::cleanConfig()).
     * @param bool  $canedit
     * @param bool  $visible Whether the section is initially displayed.
     *
     * @return void
     */
    private function renderVisualEditor(array $cfg, bool $canedit, bool $visible): void
    {
        $cur = (string) ($cfg['table'] ?? '');
        $columns = ($cur !== '' && QueryBuilder::isValidIdent($cur) && QueryBuilder::tableExists($cur))
            ? QueryBuilder::getColumns($cur)
            : [];

        $json = static fn($value): string => htmlescape((string) json_encode(
            $value,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        ));

        $i18n = [
            'confirmTable'  => __('Changing the table removes the selected columns, filters and orders. Continue?', 'advanceddashboard'),
            'loading'       => __('Loading the columns…', 'advanceddashboard'),
            'columnsError'  => __('The columns of the table cannot be loaded: %s', 'advanceddashboard'),
            'chooseColumn'  => __('Choose a column', 'advanceddashboard'),
            'chooseTable'   => __('Choose a table first', 'advanceddashboard'),
            'noSelected'    => __('Select columns first', 'advanceddashboard'),
            'networkError'  => __('Network error', 'advanceddashboard'),
            'valuePh'       => __('Value', 'advanceddashboard'),
            'listPh'        => __('value1, value2, …', 'advanceddashboard'),
            'likePh'        => __('%text%', 'advanceddashboard'),
            'fromPh'        => __('From', 'advanceddashboard'),
            'toPh'          => __('To', 'advanceddashboard'),
            'datePh'        => __('YYYY-MM-DD', 'advanceddashboard'),
        ];

        echo "<div class='advdash-section advdash-visual mb-3" . ($visible ? '' : ' advdash-hidden d-none') . "'"
            . " data-section='visual' id='advdash-visual-builder'"
            . " data-config='" . $json($cfg) . "'"
            . " data-columns='" . $json($columns) . "'"
            . " data-columns-table='" . htmlescape($cur) . "'"
            . " data-i18n='" . $json($i18n) . "'"
            . ($canedit ? '' : " data-readonly='1'") . ">";

        // -- 1. Table
        $this->renderBlockStart(1, __('Data', 'advanceddashboard'), __('The GLPI table to query.', 'advanceddashboard'));
        echo "<div class='row g-2 align-items-end'>";
        echo "<div class='col-12 col-lg-8'><label class='form-label small mb-1'>"
            . htmlescape(__('Database table', 'advanceddashboard')) . "</label>"
            . "<div id='advdash-table-field'>";
        if ($canedit) {
            Dropdown::showFromArray('advdash_table', QueryBuilder::getTablesForSelector(), [
                'value'               => $cur,
                'width'               => '100%',
                'display_emptychoice' => true,
                'emptylabel'          => __('Choose a table', 'advanceddashboard'),
                'aria_label'          => __('Database table', 'advanceddashboard'),
            ]);
        } else {
            echo "<span class='form-control-plaintext font-monospace'>" . htmlescape($cur) . "</span>";
        }
        echo "</div></div>";
        echo "<div class='col-6 col-lg-2'><label class='form-label small mb-1' for='advdash-limit'>"
            . htmlescape(__('Max rows', 'advanceddashboard')) . "</label>"
            . "<input type='number' min='1' max='" . QueryBuilder::MAX_LIMIT . "' class='form-control form-control-sm'"
            . " id='advdash-limit' value='" . (int) ($cfg['limit'] ?? QueryBuilder::DEFAULT_LIMIT) . "'"
            . ($canedit ? '' : ' readonly') . "></div>";
        echo "<div class='col-6 col-lg-2 small text-secondary pb-1' id='advdash-table-info'></div>";
        echo "</div>";
        echo "<div id='advdash-builder-error' class='alert alert-warning py-2 mt-2 mb-0 advdash-hidden'></div>";
        $this->renderBlockEnd();

        // -- 2. Columns
        $this->renderBlockStart(
            2,
            __('Columns', 'advanceddashboard'),
            __('Columns without aggregation are the labels (the rows are grouped by them); aggregated columns (COUNT, SUM…) are the values.', 'advanceddashboard')
        );
        echo "<div class='advdash-grid-head advdash-cols-columns'>"
            . "<span>" . htmlescape(__('Column', 'advanceddashboard')) . "</span>"
            . "<span>" . htmlescape(__('Aggregation', 'advanceddashboard')) . "</span>"
            . "<span>" . htmlescape(__('Group by period', 'advanceddashboard')) . "</span>"
            . "<span>" . htmlescape(__('Name in the result', 'advanceddashboard')) . "</span>"
            . "<span></span></div>";
        echo "<div id='advdash-builder-columns' class='advdash-builder-rows'></div>";
        echo "<div class='advdash-empty'>" . htmlescape(__('No column yet: add at least one column.', 'advanceddashboard')) . "</div>";
        $this->renderAddButton('columns', __('Add a column', 'advanceddashboard'), $canedit);
        $this->renderBlockEnd();

        // -- 3. Filters
        $this->renderBlockStart(3, __('Filters', 'advanceddashboard'), __('All the filters must match (AND).', 'advanceddashboard'));
        echo "<div class='advdash-grid-head advdash-cols-filters'>"
            . "<span>" . htmlescape(__('Column', 'advanceddashboard')) . "</span>"
            . "<span>" . htmlescape(__('Operator', 'advanceddashboard')) . "</span>"
            . "<span>" . htmlescape(__('Value', 'advanceddashboard')) . "</span>"
            . "<span></span></div>";
        echo "<div id='advdash-builder-wheres' class='advdash-builder-rows'></div>";
        echo "<div class='advdash-empty'>" . htmlescape(__('No filter: every row of the table is used.', 'advanceddashboard')) . "</div>";
        $this->renderAddButton('where', __('Add a filter', 'advanceddashboard'), $canedit);
        $this->renderBlockEnd();

        // -- 4. Order
        $this->renderBlockStart(4, __('Order', 'advanceddashboard'), __('Sort on the columns of the result.', 'advanceddashboard'));
        echo "<div class='advdash-grid-head advdash-cols-order'>"
            . "<span>" . htmlescape(__('Column of the result', 'advanceddashboard')) . "</span>"
            . "<span>" . htmlescape(__('Direction', 'advanceddashboard')) . "</span>"
            . "<span></span></div>";
        echo "<div id='advdash-builder-order' class='advdash-builder-rows'></div>";
        echo "<div class='advdash-empty'>" . htmlescape(__('No order: the database order is used.', 'advanceddashboard')) . "</div>";
        $this->renderAddButton('order', __('Add an order', 'advanceddashboard'), $canedit);
        $this->renderBlockEnd();

        // -- Generated SQL, refreshed live.
        echo "<div class='advdash-block advdash-sqlblock'>";
        echo "<div class='d-flex align-items-center justify-content-between mb-1'>"
            . "<span class='fw-bold small'><i class='ti ti-code'></i> "
            . htmlescape(__('Generated SQL', 'advanceddashboard')) . "</span>"
            . "<span id='advdash-sql-state' class='small text-secondary'></span></div>";
        echo "<pre id='advdash-generated-sql' class='advdash-generated-sql mb-0'></pre>";
        echo "</div>";

        echo "<input type='hidden' name='visual_config' id='advdash-visual-json' value=''>";
        echo "</div>"; // visual section
    }

    private function renderBlockStart(int $step, string $title, string $help): void
    {
        echo "<div class='advdash-block'>";
        echo "<div class='advdash-block-title'>"
            . "<span class='advdash-step'>" . $step . "</span>"
            . "<span class='fw-bold'>" . htmlescape($title) . "</span>"
            . "<span class='advdash-block-help'>" . htmlescape($help) . "</span>"
            . "</div>";
    }

    private function renderBlockEnd(): void
    {
        echo "</div>";
    }

    private function renderAddButton(string $kind, string $label, bool $canedit): void
    {
        if (!$canedit) {
            return;
        }
        echo "<button type='button' class='btn btn-sm btn-outline-primary mt-2' data-addrow='" . htmlescape($kind) . "'>"
            . "<i class='ti ti-plus'></i> " . htmlescape($label) . "</button>";
    }

    /**
     * Hidden <template> elements defining the markup of a builder row, cloned
     * by the JS on each "add" click. The static select options are rendered
     * by PHP; the column selects are filled by the JS (with the column types).
     *
     * @param bool $canedit
     *
     * @return void
     */
    private function renderBuilderTemplates(bool $canedit): void
    {
        $ro  = $canedit ? '' : ' disabled';
        $del = $canedit
            ? "<button type='button' class='btn btn-sm btn-ghost-danger advdash-delrow'"
                . " title='" . htmlescape(__('Delete')) . "' aria-label='" . htmlescape(__('Delete')) . "'>"
                . "<i class='ti ti-trash'></i></button>"
            : "<span></span>";
        $options = static function (array $labels): string {
            $html = '';
            foreach ($labels as $val => $label) {
                $html .= "<option value='" . htmlescape((string) $val) . "'>" . htmlescape($label) . "</option>";
            }
            return $html;
        };

        // -- Column row: column + aggregation + date period + result alias.
        echo "<template id='advdash-tpl-column'>";
        echo "<div class='advdash-row advdash-cols-columns'>";
        echo "<select name='colsel' class='form-select form-select-sm advdash-colsel'"
            . " aria-label='" . htmlescape(__('Column', 'advanceddashboard')) . "'" . $ro . "></select>";
        echo "<select name='fn' class='form-select form-select-sm'"
            . " aria-label='" . htmlescape(__('Aggregation', 'advanceddashboard')) . "'" . $ro . ">"
            . $options(QueryBuilder::getFnLabels()) . "</select>";
        echo "<select name='fmt' class='form-select form-select-sm'"
            . " aria-label='" . htmlescape(__('Group by period', 'advanceddashboard')) . "'" . $ro . ">"
            . $options(QueryBuilder::getFmtLabels()) . "</select>";
        echo "<code class='advdash-alias' title='" . htmlescape(__('Name in the result', 'advanceddashboard')) . "'></code>";
        echo $del;
        echo "</div>";
        echo "</template>";

        // -- Filter row: column + operator + value(s) (relative dates for the
        //    date columns).
        echo "<template id='advdash-tpl-filter'>";
        echo "<div class='advdash-row advdash-cols-filters'>";
        echo "<select name='colsel' class='form-select form-select-sm advdash-colsel'"
            . " aria-label='" . htmlescape(__('Column', 'advanceddashboard')) . "'" . $ro . "></select>";
        echo "<select name='op' class='form-select form-select-sm'"
            . " aria-label='" . htmlescape(__('Operator', 'advanceddashboard')) . "'" . $ro . ">"
            . $options(QueryBuilder::getOpLabels()) . "</select>";
        echo "<div class='advdash-valuecell'>";
        echo "<select name='preset' class='form-select form-select-sm advdash-preset'"
            . " aria-label='" . htmlescape(__('Relative date', 'advanceddashboard')) . "'" . $ro . ">"
            . $options(QueryBuilder::getPresetLabels()) . "</select>";
        echo "<input type='text' name='val1' class='form-control form-control-sm advdash-val'"
            . " aria-label='" . htmlescape(__('Value', 'advanceddashboard')) . "'" . $ro . ">";
        echo "<span class='advdash-and advdash-hidden'>" . htmlescape(__('and', 'advanceddashboard')) . "</span>";
        echo "<input type='text' name='val2' class='form-control form-control-sm advdash-val advdash-hidden'"
            . " aria-label='" . htmlescape(__('Second value', 'advanceddashboard')) . "'" . $ro . ">";
        echo "</div>";
        echo $del;
        echo "</div>";
        echo "</template>";

        // -- Order row: one of the result columns + direction.
        echo "<template id='advdash-tpl-order'>";
        echo "<div class='advdash-row advdash-cols-order'>";
        echo "<select name='ref' class='form-select form-select-sm advdash-orderref'"
            . " aria-label='" . htmlescape(__('Column of the result', 'advanceddashboard')) . "'" . $ro . "></select>";
        echo "<select name='dir' class='form-select form-select-sm'"
            . " aria-label='" . htmlescape(__('Direction', 'advanceddashboard')) . "'" . $ro . ">"
            . "<option value='ASC'>" . htmlescape(__('Ascending')) . "</option>"
            . "<option value='DESC'>" . htmlescape(__('Descending')) . "</option>"
            . "</select>";
        echo $del;
        echo "</div>";
        echo "</template>";
    }
}
