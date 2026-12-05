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
use CommonGLPI;
use Dropdown;
use Glpi\Dashboard\Palette;
use Glpi\Dashboard\Widget;
use Html;
use Session;

/**
 * A widget of a dashboard: a source rendered with a GLPI core ECharts widget,
 * placed at a position of the gridstack layout.
 */
class Card extends CommonDBTM
{
    /**
     * Name of the table for this class
     * @var string
     */
    public static string $rightname = 'plugin_advanceddashboard';

    /** Number of columns of the dashboard grid. */
    public const GRID_COLUMNS = 12;

    /** Maximum height of a card, in grid rows. */
    public const GRID_MAX_ROWS = 30;

    /**
     * Height of a grid row, in pixels. Fixed on purpose: with the GridStack
     * "auto" mode the rows are square, so the height of the cards would grow
     * with the width of the screen (a 5 rows card: ~520 px at 1280 px wide,
     * ~780 px at 1920 px).
     */
    public const GRID_CELL_HEIGHT = 80;

    /** Margin around each card, in pixels. */
    public const GRID_MARGIN = 5;

    /**
     * Grid settings shared with the JS (view page and card form preview).
     *
     * @return array{columns: int, cellHeight: int, margin: int, maxRows: int}
     */
    public static function getGridConfig(): array
    {
        return [
            'columns'    => self::GRID_COLUMNS,
            'cellHeight' => self::GRID_CELL_HEIGHT,
            'margin'     => self::GRID_MARGIN,
            'maxRows'    => self::GRID_MAX_ROWS,
        ];
    }

    /**
     * Displayed height of a card of $rows grid rows, in pixels.
     *
     * @param int $rows
     *
     * @return int
     */
    public static function getRowsHeight(int $rows): int
    {
        return $rows * self::GRID_CELL_HEIGHT - 2 * self::GRID_MARGIN;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Card', 'Cards', $nb, 'advanceddashboard');
    }

    public static function getSectorizedDetails(): array
    {
        return ['tools', Dashboard::class, self::class];
    }

    public static function getIcon(): string
    {
        return 'ti ti-chart-pie';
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
     * The widget types available for the cards. Each type delegates its
     * rendering to a public static method of the GLPI core Widget class
     * (ECharts), or to a custom renderer (table, markdown).
     *
     * Kinds:
     *  - single: one big number (sum of the first value column);
     *  - flat: label/number list (one value column);
     *  - multi: labels + series (one series per value column, or one series
     *    per value of the "series" column);
     *  - raw: the full result as a table;
     *  - text: free markdown text, no source.
     *
     * @return array<string, array{label: string, function: string|null, kind: string}>
     */
    public static function getWidgetTypes(): array
    {
        return [
            'line'         => [
                'label'    => __('Line', 'advanceddashboard'),
                'function' => 'simpleLine',
                'kind'     => 'flat',
            ],
            'area'         => [
                'label'    => __('Area', 'advanceddashboard'),
                'function' => 'simpleArea',
                'kind'     => 'flat',
            ],
            'multiline'    => [
                'label'    => __('Line (multi series)', 'advanceddashboard'),
                'function' => 'multipleLines',
                'kind'     => 'multi',
            ],
            'multiarea'    => [
                'label'    => __('Area (multi series)', 'advanceddashboard'),
                'function' => 'multipleAreas',
                'kind'     => 'multi',
            ],
            'bar'          => [
                'label'    => __('Bars', 'advanceddashboard'),
                'function' => 'simpleBar',
                'kind'     => 'flat',
            ],
            'hbar'         => [
                'label'    => __('Horizontal bars', 'advanceddashboard'),
                'function' => 'simpleHbar',
                'kind'     => 'flat',
            ],
            'multibars'    => [
                'label'    => __('Bars (multi series)', 'advanceddashboard'),
                'function' => 'multipleBars',
                'kind'     => 'multi',
            ],
            'multihbars'   => [
                'label'    => __('Horizontal bars (multi series)', 'advanceddashboard'),
                'function' => 'multipleHBars',
                'kind'     => 'multi',
            ],
            'stackedbars'  => [
                'label'    => __('Stacked bars', 'advanceddashboard'),
                'function' => 'StackedBars',
                'kind'     => 'multi',
            ],
            'stackedhbars' => [
                'label'    => __('Stacked horizontal bars', 'advanceddashboard'),
                'function' => 'stackedHBars',
                'kind'     => 'multi',
            ],
            'pie'          => [
                'label'    => __('Pie', 'advanceddashboard'),
                'function' => 'pie',
                'kind'     => 'flat',
            ],
            'donut'        => [
                'label'    => __('Donut', 'advanceddashboard'),
                'function' => 'donut',
                'kind'     => 'flat',
            ],
            'halfdonut'    => [
                'label'    => __('Half donut', 'advanceddashboard'),
                'function' => 'halfDonut',
                'kind'     => 'flat',
            ],
            'bignumber'    => [
                'label'    => __('Big number', 'advanceddashboard'),
                'function' => 'bigNumber',
                'kind'     => 'single',
            ],
            'multinumbers' => [
                'label'    => __('Multiple numbers', 'advanceddashboard'),
                'function' => 'multipleNumber',
                'kind'     => 'flat',
            ],
            'table'        => [
                'label'    => __('Table', 'advanceddashboard'),
                'function' => null,
                'kind'     => 'raw',
            ],
            'markdown'     => [
                'label'    => __('Markdown', 'advanceddashboard'),
                'function' => null,
                'kind'     => 'text',
            ],
        ];
    }

    /**
     * Available auto-refresh periods, seconds => label.
     *
     * @return array<int, string>
     */
    public static function getRefreshOptions(): array
    {
        $options = [0 => __('No refresh', 'advanceddashboard')];
        foreach ([60] as $sec) {
            $options[$sec] = sprintf(_n('%d second', '%d seconds', $sec), $sec);
        }
        foreach ([1, 5, 10, 30] as $min) {
            $options[$min * 60] = sprintf(_n('%d minute', '%d minutes', $min), $min);
        }

        return $options;
    }

    /**
     * Default options of a card.
     *
     * @return array
     */
    public static function defaultOptions(): array
    {
        return [
            'label_col'    => '',
            'value_cols'   => [],
            'series_col'   => '',
            'url_col'      => '',
            'color'        => '#1b2a49',
            'use_gradient' => 1,
            'legend'       => 1,
            'labels'       => 0,
            'palette'      => '',
            'limit'        => 0,
            'show_points'  => 1,
            'line_width'   => 3,
            'refresh'      => 0,
            'content'      => '',
            'icon'         => '',
        ];
    }

    /**
     * Decode and merge the stored options with the defaults.
     *
     * @param mixed $json
     *
     * @return array
     */
    public static function decodeOptions($json): array
    {
        $opts = static::defaultOptions();
        if (is_string($json) && $json !== '') {
            $stored = json_decode($json, true);
            if (is_array($stored)) {
                $opts = array_merge($opts, array_intersect_key($stored, $opts));
            }
        }

        return json_decode(static::encodeOptions($opts, ''), true, 16, JSON_THROW_ON_ERROR);
    }

    /**
     * Validate the posted "opt" array and encode it as JSON.
     *
     * @param array  $opt         Raw posted options.
     * @param string $widgettype
     *
     * @return string The JSON encoding of the clean options.
     */
    public static function encodeOptions(array $opt, string $widgettype): string
    {
        $defaults = static::defaultOptions();
        $clean    = $defaults;

        $ident = static function ($value): string {
            return is_scalar($value) ? substr(preg_replace('/[^a-zA-Z0-9_]/', '', (string) $value), 0, 64) : '';
        };

        foreach (['label_col', 'series_col', 'url_col', 'icon'] as $key) {
            if (isset($opt[$key])) {
                $clean[$key] = $ident($opt[$key]);
            }
        }
        if (isset($opt['value_cols']) && is_array($opt['value_cols'])) {
            $clean['value_cols'] = array_slice(
                array_values(array_filter(array_map($ident, $opt['value_cols']))),
                0,
                20
            );
        }
        if (isset($opt['color']) && is_string($opt['color']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $opt['color'])) {
            $clean['color'] = (string) $opt['color'];
        }
        $clean['palette'] = is_string($opt['palette'] ?? null) && isset(Palette::getAllPalettes()[$opt['palette']])
            ? (string) $opt['palette']
            : '';
        foreach (['use_gradient', 'legend', 'labels', 'show_points'] as $key) {
            if (isset($opt[$key])) {
                $clean[$key] = (int) $opt[$key] ? 1 : 0;
            }
        }
        if (isset($opt['limit'])) {
            $clean['limit'] = max(0, min((int) $opt['limit'], 5000));
        }
        if (isset($opt['line_width'])) {
            $clean['line_width'] = max(1, min((int) $opt['line_width'], 12));
        }
        if (isset($opt['refresh'])) {
            $clean['refresh'] = array_key_exists((int) $opt['refresh'], static::getRefreshOptions())
                ? (int) $opt['refresh']
                : 0;
        }
        if (isset($opt['content']) && is_string($opt['content'])) {
            $clean['content'] = substr(trim((string) $opt['content']), 0, 20000);
        }

        return json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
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
            'field'              => 'title',
            'name'               => __('Title'),
            'datatype'           => 'itemlink',
            'massiveaction'      => false,
        ];

        $tab[] = [
            'id'                 => '2',
            'table'              => static::getTable(),
            'field'              => 'widgettype',
            'name'               => __('Widget type', 'advanceddashboard'),
            'datatype'           => 'specific',
            'searchtype'         => 'equals',
        ];

        $tab[] = [
            'id'                 => '3',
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
            case 'widgettype':
                $types = static::getWidgetTypes();
                return $types[$values[$field]]['label'] ?? $values[$field];
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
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
     * Check and clean the posted values of a card.
     *
     * @param array $input
     *
     * @return array|false
     */
    private function sanitizeInput($input)
    {
        $widgettype = (string) ($input['widgettype'] ?? ($this->fields['widgettype'] ?? 'line'));
        $types = static::getWidgetTypes();
        if (!isset($types[$widgettype])) {
            Session::addMessageAfterRedirect(
                __('Unknown widget type.', 'advanceddashboard'),
                false,
                ERROR
            );
            return false;
        }
        $input['widgettype'] = $widgettype;
        $kind = $types[$widgettype]['kind'];

        $dashboards_id = (int) ($input['dashboards_id'] ?? ($this->fields['dashboards_id'] ?? 0));
        $dashboard = new Dashboard();
        if ($dashboards_id <= 0 || !$dashboard->getFromDB($dashboards_id) || !$dashboard->can($dashboards_id, READ)) {
            Session::addMessageAfterRedirect(
                __('The dashboard of the card is invalid.', 'advanceddashboard'),
                false,
                ERROR
            );
            return false;
        }
        $input['dashboards_id'] = $dashboards_id;

        $sources_id = isset($input['sources_id'])
            ? (int) $input['sources_id']
            : (int) ($this->fields['sources_id'] ?? 0);
        if ($kind !== 'text') {
            $source = new Source();
            if ($sources_id <= 0 || !$source->getFromDB($sources_id) || !$source->can($sources_id, READ)) {
                Session::addMessageAfterRedirect(
                    __('A data source is required for this widget type.', 'advanceddashboard'),
                    false,
                    ERROR
                );
                return false;
            }
        }
        $input['sources_id'] = $sources_id;

        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            if ($sources_id > 0) {
                $source = new Source();
                if ($source->getFromDB($sources_id)) {
                    $title = (string) $source->fields['name'];
                }
            }
            if ($title === '') {
                $title = __('Widget', 'advanceddashboard');
            }
        }
        $input['title'] = $title;

        $input['grid_w'] = max(1, min(self::GRID_COLUMNS, (int) ($input['grid_w'] ?? ($this->fields['grid_w'] ?? 4))));
        $input['grid_h'] = max(1, min(self::GRID_MAX_ROWS, (int) ($input['grid_h'] ?? ($this->fields['grid_h'] ?? 4))));
        // Keep the card inside the grid when it gets wider.
        $input['grid_x'] = max(0, min(
            self::GRID_COLUMNS - $input['grid_w'],
            (int) ($input['grid_x'] ?? ($this->fields['grid_x'] ?? 0))
        ));
        $input['grid_y'] = max(-1, (int) ($input['grid_y'] ?? ($this->fields['grid_y'] ?? -1)));

        if (isset($input['opt']) && is_array($input['opt'])) {
            $input['options'] = static::encodeOptions($input['opt'], $widgettype);
            unset($input['opt']);
        } else if (isset($input['options'])) {
            $input['options'] = json_encode(static::decodeOptions($input['options']), JSON_UNESCAPED_UNICODE);
        } else if (isset($this->fields['options'])) {
            // Update without posted options: re-encode the stored ones to keep
            // them clean.
            $input['options'] = json_encode(
                static::decodeOptions($this->fields['options']),
                JSON_UNESCAPED_UNICODE
            );
        }

        return $input;
    }

    /**
     * The cards of a dashboard, ordered by their position in the grid.
     *
     * @param int $dashboards_id
     *
     * @return array<int, array>
     */
    public static function listForDashboard(int $dashboards_id): array
    {
        global $DB;

        $cards = [];
        $iterator = $DB->request([
            'FROM'  => static::getTable(),
            'WHERE' => [
                'dashboards_id' => $dashboards_id,
                'is_deleted'    => 0,
            ],
            'ORDER' => ['grid_y', 'grid_x', 'id'],
        ]);
        foreach ($iterator as $row) {
            $cards[(int) $row['id']] = $row;
        }

        return $cards;
    }

    /**
     * Cast a raw database value to a number usable by the widgets.
     *
     * @param mixed $value
     *
     * @return int|float
     */
    public static function castNum($value)
    {
        if ($value === null || !is_numeric($value)) {
            return 0;
        }
        $num = 0 + $value;
        if (is_float($num) && floor($num) === $num && abs($num) < 1e15) {
            return (int) $num;
        }

        return $num;
    }

    /**
     * Is a widget data set (as built by buildWidgetData()) empty ?
     *
     * @param mixed $data
     *
     * @return bool
     */
    public static function isNoData($data): bool
    {
        if (!is_array($data)) {
            return true;
        }
        if (!empty($data['nodata'])) {
            return true;
        }
        if (isset($data['labels'], $data['series'])) {
            return count($data['labels']) === 0 || count($data['series']) === 0;
        }

        return count($data) === 0;
    }

    /**
     * Transform result rows into the data format expected by the GLPI core
     * widgets, following the mapping options of the card.
     *
     * @param array<int, string> $columns Result columns.
     * @param array<int, array>  $rows    Result rows (lists of values).
     * @param string             $kind    Widget kind (single|flat|multi).
     * @param array              $opts    Options of the card (mapping).
     *
     * @return array{data: mixed, number: int|float|null, url: string}
     */
    public static function buildWidgetData(array $columns, array $rows, string $kind, array $opts): array
    {
        $opts = array_merge(static::defaultOptions(), is_array($opts) ? $opts : []);

        if (count($rows) === 0 || count($columns) === 0) {
            return ['data' => ['nodata' => true], 'number' => 0, 'url' => ''];
        }

        // Zip rows with their column names.
        $nb_cols = count($columns);
        $assoc_rows = [];
        foreach ($rows as $row) {
            if (count($row) !== $nb_cols) {
                $row = array_slice(array_pad($row, $nb_cols, null), 0, $nb_cols);
            }
            $assoc_rows[] = array_combine($columns, $row);
        }

        // Detect the numeric columns from a sample.
        $sample = array_slice($assoc_rows, 0, 30);
        $numeric = [];
        foreach ($columns as $col) {
            $seen = false;
            $ok = true;
            foreach ($sample as $r) {
                $v = $r[$col];
                if ($v === null || $v === '') {
                    continue;
                }
                $seen = true;
                if (!is_numeric($v)) {
                    $ok = false;
                    break;
                }
            }
            $numeric[$col] = $seen && $ok;
        }

        // Label column.
        $label_col = (string) $opts['label_col'];
        if ($label_col === '' || !in_array($label_col, $columns, true)) {
            $text_cols = array_filter($columns, static fn($c) => !$numeric[$c]);
            // When every column is numeric (big number, single value...),
            // there is no label column at all: do not steal a value column.
            $label_col = count($text_cols) > 0 ? (string) current($text_cols) : '';
        }

        // Optional URL and series columns.
        $url_col = (string) $opts['url_col'];
        if ($url_col !== '' && !in_array($url_col, $columns, true)) {
            $url_col = '';
        }
        $series_col = (string) $opts['series_col'];
        if ($series_col === '' || !in_array($series_col, $columns, true) || $series_col === $label_col) {
            $series_col = '';
        }

        // Value columns.
        $value_cols = [];
        if (is_array($opts['value_cols']) && count($opts['value_cols']) > 0) {
            foreach ($opts['value_cols'] as $vc) {
                $vc = (string) $vc;
                if (
                    in_array($vc, $columns, true)
                    && $vc !== $label_col && $vc !== $series_col && $vc !== $url_col
                ) {
                    $value_cols[] = $vc;
                }
            }
        }
        if (count($value_cols) === 0) {
            $value_cols = array_values(array_filter(
                $columns,
                static fn($c) => $numeric[$c] && $c !== $label_col && $c !== $series_col && $c !== $url_col
            ));
        }
        if (count($value_cols) === 0) {
            // Last resort: any column which is not the label one.
            $value_cols = array_values(array_filter(
                $columns,
                static fn($c) => $c !== $label_col && $c !== $series_col && $c !== $url_col
            ));
        }
        if (count($value_cols) === 0) {
            return ['data' => ['nodata' => true], 'number' => 0, 'url' => ''];
        }

        if ($kind === 'single') {
            $vcol = $value_cols[0];
            if (count($assoc_rows) === 1) {
                $number = static::castNum($assoc_rows[0][$vcol]);
            } else {
                $number = 0;
                foreach ($assoc_rows as $r) {
                    $number += static::castNum($r[$vcol]);
                }
            }
            $url = '';
            if (count($assoc_rows) === 1 && $url_col !== '') {
                $url = SafeDisplay::localUrl((string) ($assoc_rows[0][$url_col] ?? ''));
            }

            return ['data' => null, 'number' => $number, 'url' => $url];
        }

        if ($kind === 'flat') {
            $vcol = $value_cols[0];
            $data = [];
            $total = 0;
            foreach ($assoc_rows as $r) {
                $num = static::castNum($r[$vcol]);
                $total += $num;
                $entry = [
                    'label'  => SafeDisplay::chartText((string) ($r[$label_col] ?? '')),
                    'number' => $num,
                ];
                if ($url_col !== '') {
                    $entry['url'] = SafeDisplay::localUrl((string) ($r[$url_col] ?? ''));
                }
                $data[] = $entry;
            }

            return ['data' => $data, 'number' => $total, 'url' => ''];
        }

        // Kind "multi": labels + one series per value column, or pivot on the
        // series column when it is defined.
        if ($series_col !== '') {
            $label_order = [];
            $series_map = [];
            $vcol = $value_cols[0];
            foreach ($assoc_rows as $r) {
                $l = SafeDisplay::chartText((string) ($r[$label_col] ?? ''));
                $s = SafeDisplay::chartText((string) ($r[$series_col] ?? ''));
                if (!isset($label_order[$l])) {
                    $label_order[$l] = true;
                }
                if (!isset($series_map[$s])) {
                    $series_map[$s] = [];
                }
                if (!isset($series_map[$s][$l])) {
                    $series_map[$s][$l] = 0;
                }
                $series_map[$s][$l] += static::castNum($r[$vcol]);
            }
            $labels = array_keys($label_order);
            $series = [];
            foreach ($series_map as $name => $by_label) {
                $values = [];
                foreach ($labels as $l) {
                    $values[] = $by_label[$l] ?? 0;
                }
                $series[] = ['name' => (string) $name, 'data' => $values];
            }

            return ['data' => ['labels' => $labels, 'series' => $series], 'number' => null, 'url' => ''];
        }

        // One series per value column: aggregate (sum) duplicate labels to keep
        // the x axis unambiguous.
        $label_order = [];
        $agg = [];
        $links = [];
        foreach ($assoc_rows as $r) {
            $l = SafeDisplay::chartText((string) ($r[$label_col] ?? ''));
            if (!isset($label_order[$l])) {
                $label_order[$l] = true;
                foreach ($value_cols as $vc) {
                    $agg[$vc][$l] = 0;
                }
            }
            if ($url_col !== '') {
                $link = SafeDisplay::localUrl((string)($r[$url_col] ?? ''));
                $links[$l] = !array_key_exists($l,$links) ? $link : ($links[$l] === $link ? $link : '');
            }
            foreach ($value_cols as $vc) {
                $agg[$vc][$l] += static::castNum($r[$vc]);
            }
        }
        $labels = array_keys($label_order);
        $series = [];
        foreach ($value_cols as $vc) {
            $values = [];
            foreach ($labels as $l) {
                $value = $agg[$vc][$l];
                $values[] = !empty($links[$l]) ? ['value'=>$value,'url'=>$links[$l]] : $value;
            }
            $series[] = ['name' => SafeDisplay::chartText((string) $vc), 'data' => $values];
        }

        return ['data' => ['labels' => $labels, 'series' => $series], 'number' => null, 'url' => ''];
    }

    /**
     * Render a widget from raw data (used by the cards and the previews).
     *
     * @param string             $widgettype Key of getWidgetTypes().
     * @param array<int, string> $columns    Result columns.
     * @param array<int, array>  $rows       Result rows (lists of values).
     * @param array              $opts       Card options.
     * @param string             $title      Title of the card.
     * @param int|null           $rand       DOM uniqueness seed.
     *
     * @return string The HTML of the widget.
     */
    public static function buildWidgetHtml(
        string $widgettype,
        array $columns,
        array $rows,
        array $opts,
        string $title,
        ?int $rand = null
    ): string {
        $types = static::getWidgetTypes();
        if (!isset($types[$widgettype])) {
            return static::errorCardHtml(__('Unknown widget type.', 'advanceddashboard'));
        }
        $kind = $types[$widgettype]['kind'];
        $opts = array_merge(static::defaultOptions(), is_array($opts) ? $opts : []);
        $rand = $rand ?? mt_rand();

        if ($kind === 'text') {
            return Widget::markdown([
                'markdown_content' => (string) $opts['content'],
                'color'            => (string) $opts['color'],
                'rand'             => $rand,
            ]);
        }

        if ($kind === 'raw') {
            return static::renderTableHtml($columns, $rows, $opts);
        }

        $built = static::buildWidgetData($columns, $rows, $kind, $opts);

        // The core line and multi series widgets throw a TypeError on the
        // ['nodata' => true] marker: render our own empty card instead.
        if ($kind !== 'single' && static::isNoData($built['data'])) {
            return static::noDataCardHtml($title, (string) $opts['color']);
        }

        $params = [
            'label'        => SafeDisplay::chartText($title),
            'rand'         => $rand,
            'cache_key'    => 'advdash-' . $rand,
            'color'        => (string) $opts['color'],
            'use_gradient' => (bool) $opts['use_gradient'],
            'legend'       => (bool) $opts['legend'],
            'palette'      => (string) $opts['palette'],
        ];
        if ((int) $opts['limit'] > 0) {
            $params['limit'] = (int) $opts['limit'];
        }
        if ($kind === 'flat' || $kind === 'multi') {
            $params['data'] = $built['data'];
            $params['labels'] = (bool) $opts['labels'];
            $params['point_labels'] = (bool) $opts['labels'];
            $params['show_points'] = (bool) $opts['show_points'];
            $params['line_width'] = (int) $opts['line_width'];
        } else {
            // single
            $params['number'] = $built['number'] ?? 0;
            $params['url'] = $built['url'] ?? '';
            $params['icon'] = (string) $opts['icon'];
            $params['data'] = [];
        }

        $callable = [Widget::class, $types[$widgettype]['function']];
        if (!is_callable($callable)) {
            return static::errorCardHtml(__('Unknown widget type.', 'advanceddashboard'));
        }

        return (string) call_user_func($callable, $params);
    }

    /**
     * Render the "table" widget: the raw result as a Bootstrap table.
     *
     * @param array<int, string> $columns
     * @param array<int, array>  $rows
     * @param array              $opts
     *
     * @return string
     */
    public static function renderTableHtml(array $columns, array $rows, array $opts = []): string
    {
        $opts = array_merge(static::defaultOptions(), is_array($opts) ? $opts : []);
        $max = (int) $opts['limit'] > 0 ? (int) $opts['limit'] : 100;
        $max = min($max, 1000);

        if (count($rows) === 0) {
            return "<div class='advdash-nodata h-100 d-flex align-items-center justify-content-center'>"
                . "<div class='text-secondary'>" . htmlescape(__('No data found')) . "</div></div>";
        }

        $html = "<div class='advdash-tablewrap'><table class='table table-sm table-striped table-hover align-middle mb-0'>"
            . "<thead><tr>";
        foreach ($columns as $col) {
            $html .= "<th>" . htmlescape($col) . "</th>";
        }
        $html .= "</tr></thead><tbody>";

        $i = 0;
        foreach ($rows as $row) {
            if ($i >= $max) {
                break;
            }
            $i++;
            $html .= "<tr>";
            foreach ($row as $cell) {
                $num = is_numeric($cell) ? ' text-end font-monospace' : '';
                $html .= "<td class='" . $num . "'>" . htmlescape((string) ($cell ?? '')) . "</td>";
            }
            $html .= "</tr>";
        }
        $html .= "</tbody></table>";
        $html .= "<div class='small text-secondary px-2 py-1'>"
            . htmlescape(sprintf(__('%1$d of %2$d rows', 'advanceddashboard'), $i, count($rows)))
            . "</div>";
        $html .= "</div>";

        return $html;
    }

    /**
     * Empty card HTML (no data returned by the source), styled like the core
     * widgets.
     *
     * @param string $title
     * @param string $color
     *
     * @return string
     */
    public static function noDataCardHtml(string $title, string $color = ''): string
    {
        $style = preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1
            ? " style='background-color: " . $color . "; color: " . htmlescape(\Toolbox::getFgColor($color)) . "'"
            : '';

        return "<div class='card advdash-nodata'" . $style . ">"
            . ($title !== '' ? "<span class='main-label'>" . htmlescape($title) . "</span>" : '')
            . "<div class='advdash-nodata-msg'><i class='ti ti-database-off'></i> "
            . htmlescape(__('No data found')) . "</div>"
            . "</div>";
    }

    /**
     * Error card HTML.
     *
     * @param string $message
     *
     * @return string
     */
    public static function errorCardHtml(string $message): string
    {
        return "<div class='advdash-error h-100 w-100 d-flex flex-column align-items-center justify-content-center text-center'>"
            . "<i class='ti ti-alert-triangle fs-1 text-warning'></i>"
            . "<div class='small mt-2'>" . htmlescape($message) . "</div>"
            . "</div>";
    }

    /**
     * Render this card (its data is fetched when the card is displayed).
     *
     * @return string The HTML of the widget.
     */
    public function render(): string
    {
        $widgettype = (string) $this->fields['widgettype'];
        $types = static::getWidgetTypes();
        if (!isset($types[$widgettype])) {
            return static::errorCardHtml(__('Unknown widget type.', 'advanceddashboard'));
        }

        $opts = static::decodeOptions($this->fields['options'] ?? null);
        $title = (string) $this->fields['title'];
        $rand = (int) $this->getID();

        if ($types[$widgettype]['kind'] === 'text') {
            return static::buildWidgetHtml($widgettype, [], [], $opts, $title, $rand);
        }

        $sources_id = (int) $this->fields['sources_id'];
        $source = new Source();
        if (
            $sources_id <= 0
            || !$source->getFromDB($sources_id)
            || !$source->can($sources_id, READ)
            || (int) $source->fields['is_active'] !== 1
            || (int) $source->fields['is_deleted'] === 1
        ) {
            return static::errorCardHtml(__('The data source of this card is unavailable.', 'advanceddashboard'));
        }

        $data = $source->getData();
        if ($data['error'] !== null) {
            return static::errorCardHtml($data['error']);
        }

        return static::buildWidgetHtml($widgettype, $data['columns'], $data['rows'], $opts, $title, $rand);
    }

    // ---------------------------------------------------------------
    // "Cards" tab on the dashboard forms
    // ---------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($withtemplate || !$item instanceof Dashboard || !static::canView()) {
            return '';
        }

        $nb = countElementsInTable(
            static::getTable(),
            [
                'dashboards_id' => $item->getID(),
                'is_deleted'    => 0,
            ]
        );

        return static::createTabEntry(static::getTypeName($nb), $nb);
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Dashboard) {
            return false;
        }

        static::showListForDashboard($item);

        return true;
    }

    /**
     * List the cards of a dashboard on its form.
     *
     * @param Dashboard $dashboard
     *
     * @return void
     */
    public static function showListForDashboard(Dashboard $dashboard): void
    {
        global $CFG_GLPI;

        $canedit = static::canUpdate() && $dashboard->can($dashboard->getID(), UPDATE);
        $cards = static::listForDashboard($dashboard->getID());
        $types = static::getWidgetTypes();
        $sources = Source::getList();

        echo "<div class='d-flex justify-content-between mb-2'>";
        echo "<a class='btn btn-sm btn-primary' href='"
            . htmlescape(Dashboard::getViewURL($dashboard->getID())) . "'>"
            . "<i class='ti ti-dashboard'></i> " . htmlescape(__('Visualize the dashboard', 'advanceddashboard'))
            . "</a>";
        if ($canedit) {
            echo "<a class='btn btn-sm btn-secondary' href='"
                . $CFG_GLPI['root_doc'] . "/plugins/advanceddashboard/front/card.form.php?dashboards_id="
                . (int) $dashboard->getID() . "'>"
                . "<i class='ti ti-plus'></i> " . htmlescape(__('Add a card', 'advanceddashboard')) . "</a>";
        }
        echo "</div>";

        echo "<table class='table table-sm table-striped align-middle'><thead><tr>"
            . "<th>" . htmlescape(__('Title')) . "</th>"
            . "<th>" . htmlescape(__('Widget type', 'advanceddashboard')) . "</th>"
            . "<th>" . htmlescape(__('Data source')) . "</th>"
            . "<th class='text-center'>" . htmlescape(__('Width')) . "</th>"
            . "<th class='text-center'>" . htmlescape(__('Height')) . "</th>"
            . "<th></th></tr></thead><tbody>";

        if (count($cards) === 0) {
            echo "<tr><td colspan='6' class='text-center text-secondary'>"
                . htmlescape(__('No card yet.', 'advanceddashboard')) . "</td></tr>";
        }

        foreach ($cards as $id => $card) {
            echo "<tr>";
            echo "<td class='fw-bold'>" . htmlescape($card['title']) . "</td>";
            echo "<td>" . htmlescape($types[$card['widgettype']]['label'] ?? $card['widgettype']) . "</td>";
            echo "<td>" . htmlescape($sources[$card['sources_id']] ?? '-') . "</td>";
            echo "<td class='text-center'>" . (int) $card['grid_w'] . "</td>";
            echo "<td class='text-center'>" . (int) $card['grid_h'] . "</td>";
            echo "<td class='text-end'>";
            if ($canedit) {
                echo "<a class='btn btn-sm btn-ghost-secondary' title='" . htmlescape(__('Edit')) . "'"
                    . " href='" . $CFG_GLPI['root_doc'] . "/plugins/advanceddashboard/front/card.form.php?id=" . $id . "'>"
                    . "<i class='ti ti-pencil'></i></a>";
                echo "<form class='d-inline' method='post' action='"
                    . $CFG_GLPI['root_doc'] . "/plugins/advanceddashboard/front/card.form.php'"
                    . " onsubmit=\"return confirm('" . htmlescape(__('Are you sure?')) . "')\">"
                    . "<input type='hidden' name='id' value='" . (int) $id . "'>"
                    . "<button type='submit' class='btn btn-sm btn-ghost-secondary' name='purge' title='"
                    . htmlescape(__('Delete')) . "'><i class='ti ti-trash'></i></button>"
                    . "</form>";
            }
            echo "</td></tr>";
        }

        echo "</tbody></table>";
    }

    // ---------------------------------------------------------------
    // Form
    // ---------------------------------------------------------------

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);

        $canedit = $this->can($ID > 0 ? $ID : -1, $ID > 0 ? UPDATE : CREATE);
        if (!$canedit && !$this->canView()) {
            return false;
        }

        // On a new card, the dashboard comes from the URL (it is forwarded to
        // the AJAX tab request through the display() options).
        $dashboards_id = (int) ($ID > 0
            ? $this->fields['dashboards_id']
            : ($options['dashboards_id'] ?? $_GET['dashboards_id'] ?? 0));
        $sources_id    = (int) ($ID > 0 ? $this->fields['sources_id'] : 0);
        $widgettype    = (string) ($ID > 0 ? $this->fields['widgettype'] : 'multiline');
        $opts          = $ID > 0 ? static::decodeOptions($this->fields['options'] ?? null) : static::defaultOptions();

        $types = static::getWidgetTypes();
        $kind  = $types[$widgettype]['kind'] ?? 'multi';

        // Columns of the source (short execution) to propose the mapping.
        $source_cols = [];
        $source_error = '';
        if ($sources_id > 0) {
            $source = new Source();
            if ($source->getFromDB($sources_id)) {
                $data = $source->getData(1);
                if ($data['error'] === null) {
                    $source_cols = $data['columns'];
                } else {
                    $source_error = $data['error'];
                }
            }
        }

        // JS config, emitted both inline below and as a data-* attribute on
        // the form: GLPI tab AJAX contents do not always execute inline
        // scripts, so the attribute is the reliable source for the JS.
        $js_config = [
            'kind'         => $kind,
            'cols'         => $source_cols,
            'sources_id'   => $sources_id,
            'widget_kinds' => [],
            // The preview is drawn at the real size of the card.
            'grid'         => static::getGridConfig(),
        ];
        foreach ($types as $key => $wtype) {
            $js_config['widget_kinds'][$key] = $wtype['kind'];
        }
        $js_config_json = json_encode(
            $js_config,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        // Initial visibility of the option blocks (the JS updates it when the
        // widget type changes): the form stays coherent even before the JS runs.
        $hidden_unless = static function (string $show) use ($kind): string {
            return in_array($kind, explode(' ', $show), true) ? '' : ' advdash-hidden';
        };

        // Active dashboards, plus the current one even if it is inactive (or
        // the dropdown would silently move the card to another dashboard).
        $dashboards = Dashboard::getList();
        if ($dashboards_id > 0 && !isset($dashboards[$dashboards_id])) {
            $current_dashboard = new Dashboard();
            if ($current_dashboard->getFromDB($dashboards_id)) {
                $dashboards[$dashboards_id] = (string) $current_dashboard->fields['name'];
            }
        }

        echo "<form name='form_advdash_card' method='post' action='" . static::getFormURL() . "'>";
        echo Access::csrfField();
        echo "<div class='card mb-2' id='advdash-card-form'"
            . " data-advdash-config='" . htmlescape($js_config_json) . "'>";
        echo "<div class='card-header d-flex justify-content-between align-items-center'>"
            . "<span class='fw-bold'>" . htmlescape(
                $ID > 0 ? sprintf(__('Card %s'), $this->fields['title']) : __('Add a card', 'advanceddashboard')
            ) . "</span>"
            . "<span><a class='btn btn-sm btn-ghost-secondary' href='"
            . htmlescape(Dashboard::getViewURL($dashboards_id)) . "'>"
            . "<i class='ti ti-arrow-left'></i> " . htmlescape(__('Back to the dashboard', 'advanceddashboard'))
            . "</a></span></div>";

        echo "<div class='card-body'>";

        // Dashboard / source / widget type / title.
        echo "<div class='form-field row col-12 col-xxl-6 mb-2'>"
            . "<label class='col-form-label col-xxl-4 text-xxl-end'>"
            . htmlescape(__('Dashboard', 'advanceddashboard')) . "</label>"
            . "<div class='col-xxl-8 field-container'>";
        Dropdown::showFromArray('dashboards_id', $dashboards, [
            'value' => $dashboards_id,
            'width' => '100%',
            'rand' => 'advdashdash',
        ]);
        echo "</div></div>";

        echo "<div class='form-field row col-12 col-xxl-6 mb-2'>"
            . "<label class='col-form-label col-xxl-4 text-xxl-end'>"
            . htmlescape(__('Data source')) . "</label>"
            . "<div class='col-xxl-8 field-container'>";
        Dropdown::showFromArray(
            'sources_id',
            [0 => __('None (markdown widget)', 'advanceddashboard')] + Source::getList(),
            ['value' => $sources_id, 'width' => '100%']
        );
        echo "</div></div>";

        echo "<div class='form-field row col-12 col-xxl-6 mb-2'>"
            . "<label class='col-form-label col-xxl-4 text-xxl-end'>"
            . htmlescape(__('Widget type', 'advanceddashboard')) . "</label>"
            . "<div class='col-xxl-8 field-container'>"
            . "<select name='widgettype' id='advdash-widgettype' class='form-select'>";
        foreach ($types as $key => $wtype) {
            $sel = $key === $widgettype ? ' selected' : '';
            echo "<option value='" . htmlescape($key) . "' data-kind='" . htmlescape($wtype['kind']) . "'"
                . $sel . ">" . htmlescape($wtype['label']) . "</option>";
        }
        echo "</select></div></div>";

        echo "<div class='form-field row col-12 col-xxl-6 mb-2'>"
            . "<label class='col-form-label col-xxl-4 text-xxl-end'>" . htmlescape(__('Title')) . "</label>"
            . "<div class='col-xxl-8 field-container'>"
            . "<input type='text' name='title' class='form-control' value='"
            . htmlescape((string) ($this->fields['title'] ?? '')) . "'></div></div>";

        echo "<div class='form-field row col-12 col-xxl-6 mb-2'>"
            . "<label class='col-form-label col-xxl-4 text-xxl-end'>"
            . htmlescape(__('Width (grid columns)', 'advanceddashboard')) . "</label>"
            . "<div class='col-xxl-8 field-container'>"
            . "<select name='grid_w' id='advdash-grid-w' class='form-select'>";
        // Every size the grid allows: the cards resized in the grid (5, 7,
        // 1...) must keep their size when their form is saved.
        $cur_w = max(1, min(self::GRID_COLUMNS, (int) ($ID > 0 ? $this->fields['grid_w'] : 4)));
        for ($w = 1; $w <= self::GRID_COLUMNS; $w++) {
            echo "<option value='" . $w . "'" . ($w === $cur_w ? ' selected' : '') . ">"
                . $w . " / " . self::GRID_COLUMNS . "</option>";
        }
        echo "</select></div></div>";

        echo "<div class='form-field row col-12 col-xxl-6 mb-2'>"
            . "<label class='col-form-label col-xxl-4 text-xxl-end'>"
            . htmlescape(__('Height (grid rows)', 'advanceddashboard')) . "</label>"
            . "<div class='col-xxl-8 field-container'>"
            . "<select name='grid_h' id='advdash-grid-h' class='form-select'>";
        $cur_h = max(1, min(self::GRID_MAX_ROWS, (int) ($ID > 0 ? $this->fields['grid_h'] : 4)));
        for ($h = 1; $h <= self::GRID_MAX_ROWS; $h++) {
            echo "<option value='" . $h . "'" . ($h === $cur_h ? ' selected' : '') . ">"
                . sprintf('%d (≈ %d px)', $h, static::getRowsHeight($h)) . "</option>";
        }
        echo "</select></div></div>";

        if ($source_error !== '') {
            echo "<div class='alert alert-warning py-2'>" . htmlescape($source_error) . "</div>";
        }

        // Data mapping section.
        echo "<div class='advdash-opt mb-3" . $hidden_unless('flat multi single') . "' data-show='flat multi single'>";
        echo "<h5 class='mb-2'>" . htmlescape(__('Data mapping', 'advanceddashboard')) . "</h5>";
        echo "<div id='advdash-mapping-note' class='form-text mb-2'>"
            . ($source_cols === []
                ? htmlescape(__('Select a working data source to choose the columns (or save the card and edit it again).', 'advanceddashboard'))
                : '')
            . "</div>";
        echo "<div class='d-flex flex-wrap gap-3'>";
        $sel_opts = static function (string $name, string $id, array $cols, $current, bool $multiple = false): void {
            echo "<div class='advdash-map-field'><label class='form-label small mb-1'>" . htmlescape($name) . "</label>";
            echo "<select name='" . htmlescape($id . ($multiple ? '[]' : '')) . "' id='advdash-map-"
                . htmlescape(preg_replace('/[^a-zA-Z0-9_]/', '', $id)) . "'"
                . ($multiple ? " multiple size='4'" : '') . " class='form-select form-select-sm'>";
            if (!$multiple) {
                echo "<option value=''></option>";
            }
            foreach ($cols as $col) {
                $is_sel = $multiple
                    ? in_array($col, (array) $current, true)
                    : ((string) $current === $col);
                echo "<option value='" . htmlescape($col) . "'" . ($is_sel ? ' selected' : '') . ">"
                    . htmlescape($col) . "</option>";
            }
            echo "</select></div>";
        };
        $sel_opts(__('Label column', 'advanceddashboard'), 'opt[label_col]', $source_cols, $opts['label_col']);
        $sel_opts(__('Value columns', 'advanceddashboard'), 'opt[value_cols]', $source_cols, $opts['value_cols'], true);
        $sel_opts(__('Series column (pivot)', 'advanceddashboard'), 'opt[series_col]', $source_cols, $opts['series_col']);
        $sel_opts(__('URL column (click)', 'advanceddashboard'), 'opt[url_col]', $source_cols, $opts['url_col']);
        echo "</div>";
        echo "<div class='form-text'>" . htmlescape(
            __('Empty mapping = automatic: first text column as label, all numeric columns as values.',
                'advanceddashboard')
        ) . "</div>";
        echo "</div>";

        // Chart options.
        echo "<div class='advdash-opt mb-3" . $hidden_unless('flat multi single') . "' data-show='flat multi single'>";
        echo "<h5 class='mb-2'>" . htmlescape(__('Chart options', 'advanceddashboard')) . "</h5>";
        echo "<div class='d-flex flex-wrap gap-3 align-items-end'>";
        echo "<div class='advdash-map-field'><label class='form-label small mb-1'>"
            . htmlescape(__('Background color', 'advanceddashboard')) . "</label>"
            . "<input type='color' name='opt[color]' class='form-control form-control-color' value='"
            . htmlescape((string) $opts['color']) . "'></div>";
        echo "<div class='advdash-map-field'><label class='form-label small mb-1'>"
            . htmlescape(__('Color palette', 'advanceddashboard')) . "</label>"
            . "<select name='opt[palette]' class='form-select form-select-sm'>"
            . "<option value=''>" . htmlescape(__('Default')) . "</option>";
        foreach (array_keys(Palette::getAllPalettes()) as $pal) {
            echo "<option value='" . htmlescape($pal) . "'"
                . ((string) $opts['palette'] === $pal ? ' selected' : '') . ">" . htmlescape($pal) . "</option>";
        }
        echo "</select></div>";
        echo "<div class='advdash-map-field'><label class='form-label small mb-1'>"
            . htmlescape(__('Max displayed values', 'advanceddashboard')) . "</label>"
            . "<input type='number' min='0' max='5000' name='opt[limit]' class='form-control form-control-sm'"
            . " value='" . (int) $opts['limit'] . "'></div>";
        echo "<div class='advdash-map-field'><label class='form-label small mb-1'>"
            . htmlescape(__('Icon (big number)', 'advanceddashboard')) . "</label>"
            . "<input type='text' name='opt[icon]' class='form-control form-control-sm' placeholder='ti ti-chart-line'"
            . " value='" . htmlescape((string) $opts['icon']) . "'></div>";
        echo "</div>";
        echo "<div class='d-flex flex-wrap gap-4 mt-2'>";
        foreach (
            [
                'use_gradient' => __('Gradient', 'advanceddashboard'),
                'legend'       => __('Legend', 'advanceddashboard'),
                'labels'       => __('Values on the graph', 'advanceddashboard'),
            ] as $key => $label
        ) {
            echo "<div class='advdash-map-field'><label class='form-label small mb-1'>"
                . htmlescape($label) . "</label>";
            Dropdown::showYesNo('opt[' . $key . ']', (int) $opts[$key]);
            echo "</div>";
        }
        echo "</div>";
        echo "</div>";

        // Line options (flat/multi lines and areas).
        echo "<div class='advdash-opt mb-3" . $hidden_unless('flat multi') . "' data-show='flat multi'>";
        echo "<div class='d-flex flex-wrap gap-3 align-items-end'>";
        echo "<div class='advdash-map-field'><label class='form-label small mb-1'>"
            . htmlescape(__('Line width', 'advanceddashboard')) . "</label>"
            . "<input type='number' min='1' max='12' name='opt[line_width]' class='form-control form-control-sm'"
            . " value='" . (int) $opts['line_width'] . "'></div>";
        echo "<div class='advdash-map-field'><label class='form-label small mb-1'>"
            . htmlescape(__('Points', 'advanceddashboard')) . "</label>";
        Dropdown::showYesNo('opt[show_points]', (int) $opts['show_points']);
        echo "</div>";
        echo "</div>";
        echo "</div>";

        // Refresh (all data widgets).
        echo "<div class='advdash-opt mb-3" . $hidden_unless('flat multi single raw') . "' data-show='flat multi single raw'>";
        echo "<div class='advdash-map-field' style='max-width: 250px'><label class='form-label small mb-1'>"
            . htmlescape(__('Auto refresh', 'advanceddashboard')) . "</label>"
            . "<select name='opt[refresh]' class='form-select form-select-sm'>";
        foreach (static::getRefreshOptions() as $sec => $label) {
            echo "<option value='" . (int) $sec . "'" . ((int) $opts['refresh'] === (int) $sec ? ' selected' : '')
                . ">" . htmlescape($label) . "</option>";
        }
        echo "</select></div>";
        echo "</div>";

        // Markdown content.
        echo "<div class='advdash-opt mb-3" . $hidden_unless('text') . "' data-show='text'>";
        echo "<h5 class='mb-2'>" . htmlescape(__('Markdown content', 'advanceddashboard')) . "</h5>";
        echo "<textarea name='opt[content]' rows='8' class='form-control font-monospace'>"
            . htmlescape((string) $opts['content']) . "</textarea>";
        echo "</div>";

        // Preview bar.
        echo "<div class='advdash-preview-bar d-flex flex-wrap align-items-center gap-2 mb-2'>";
        echo "<button type='button' class='btn btn-sm btn-primary' id='advdash-preview-btn'>"
            . "<i class='ti ti-eye'></i> " . htmlescape(__('Preview the card', 'advanceddashboard')) . "</button>";
        echo "</div>";
        // The "dashboard" class scopes the core widget styles (dashboard.scss).
        echo "<div class='dashboard advdash-dashboard'>"
            . "<div id='advdash-preview-chart' class='advdash-preview-chart mb-2'></div></div>";

        echo "</div>"; // card-body

        FormButtons::render($this, (int) $ID, $canedit);
        echo "</div>"; // card

        // No hidden "dashboards_id" here: the dropdown above carries it (a
        // hidden duplicate, being posted last, would override the selection).
        echo "<input type='hidden' name='id' value='" . (int) $ID . "'>";
        Html::closeForm();

        echo "<script>window.ADVADVDASH = window.ADVADVDASH || {}; window.ADVADVDASH.card = "
            . $js_config_json . ";</script>";

        return true;
    }
}
