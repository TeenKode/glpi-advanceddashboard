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

/**
 * Builds a SELECT statement from the configuration of the visual query editor.
 *
 * Every identifier (table, column) is checked against the real database schema
 * through information_schema, and the comparison values are escaped. Everything
 * is restricted to whitelists: aggregation functions, operators, date formats
 * and relative date presets.
 */
class QueryBuilder
{
    /** Allowed aggregation functions ('' means no aggregation). */
    public const FNS = ['COUNT', 'COUNTD', 'SUM', 'AVG', 'MIN', 'MAX'];

    /** Whitelist of the date grouping formats (never user supplied). */
    public const DATE_FORMATS = [
        'day'   => '%Y-%m-%d',
        'week'  => '%x-%v',
        'month' => '%Y-%m',
        'year'  => '%Y',
    ];

    /** Whitelist of the comparison operators. */
    public const OPS = [
        '=', '!=', '>', '>=', '<', '<=',
        'LIKE', 'NOT LIKE',
        'IN', 'NOT IN',
        'IS NULL', 'IS NOT NULL',
        'BETWEEN',
    ];

    /** Relative date presets usable as filter values. */
    public const VALUE_PRESETS = [
        '__today__'     => 'CURDATE()',
        '__yesterday__' => '(CURDATE() - INTERVAL 1 DAY)',
        '__last7days__' => '(CURDATE() - INTERVAL 7 DAY)',
        '__last30days__' => '(CURDATE() - INTERVAL 30 DAY)',
        '__lastyear__'  => '(CURDATE() - INTERVAL 1 YEAR)',
        '__now__'       => 'NOW()',
    ];

    public const MAX_COLUMNS = 40;
    public const MAX_WHERES  = 40;
    public const MAX_LIMIT   = 5000;
    public const DEFAULT_LIMIT = 500;

    /**
     * Translated labels of the aggregation functions.
     *
     * @return array<string, string>
     */
    public static function getFnLabels(): array
    {
        return [
            ''       => __('No aggregation (raw column)', 'advanceddashboard'),
            'COUNT'  => 'COUNT',
            'COUNTD' => __('COUNT (distinct)', 'advanceddashboard'),
            'SUM'    => 'SUM',
            'AVG'    => 'AVG',
            'MIN'    => 'MIN',
            'MAX'    => 'MAX',
        ];
    }

    /**
     * Translated labels of the comparison operators.
     *
     * @return array<string, string>
     */
    public static function getOpLabels(): array
    {
        return [
            '='          => '=',
            '!='         => '!=',
            '>'          => '>',
            '>='         => '>=',
            '<'          => '<',
            '<='         => '<=',
            'LIKE'       => 'LIKE',
            'NOT LIKE'   => 'NOT LIKE',
            'IN'         => 'IN (' . __('comma separated values', 'advanceddashboard') . ')',
            'NOT IN'     => 'NOT IN (' . __('comma separated values', 'advanceddashboard') . ')',
            'IS NULL'    => __('is empty (NULL)', 'advanceddashboard'),
            'IS NOT NULL' => __('is not empty (NOT NULL)', 'advanceddashboard'),
            'BETWEEN'    => __('between (two values)', 'advanceddashboard'),
        ];
    }

    /**
     * Translated labels of the date grouping formats.
     *
     * @return array<string, string>
     */
    public static function getFmtLabels(): array
    {
        return [
            ''      => __('None (raw value)', 'advanceddashboard'),
            'day'   => __('Day', 'advanceddashboard'),
            'week'  => __('Week', 'advanceddashboard'),
            'month' => __('Month', 'advanceddashboard'),
            'year'  => __('Year', 'advanceddashboard'),
        ];
    }

    /**
     * Translated labels of the relative date presets.
     *
     * @return array<string, string>
     */
    public static function getPresetLabels(): array
    {
        return [
            ''            => __('Fixed value', 'advanceddashboard'),
            '__today__'   => __('Today', 'advanceddashboard'),
            '__yesterday__' => __('Yesterday', 'advanceddashboard'),
            '__last7days__' => __('7 days ago', 'advanceddashboard'),
            '__last30days__' => __('30 days ago', 'advanceddashboard'),
            '__lastyear__' => __('One year ago', 'advanceddashboard'),
            '__now__'     => __('Now', 'advanceddashboard'),
        ];
    }

    /**
     * Is a value a usable database identifier (table or column name) ?
     *
     * @param mixed $value
     *
     * @return bool
     */
    public static function isValidIdent($value): bool
    {
        return is_string($value)
            && preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/', $value) === 1;
    }

    /**
     * List the "glpi_*" tables of the current database.
     *
     * @return array<int, string>
     */
    public static function getAllTables(): array
    {
        global $DB;

        $tables = [];
        $res = $DB->doQuery(
            "SELECT `TABLE_NAME`
             FROM `information_schema`.`TABLES`
             WHERE `TABLE_SCHEMA` = DATABASE()
               AND `TABLE_NAME` LIKE 'glpi\_%'
             ORDER BY `TABLE_NAME`"
        );
        if ($res === false) {
            return [];
        }
        while (($row = $DB->fetchAssoc($res)) !== null) {
            $tables[] = array_values($row)[0];
        }
        $DB->freeResult($res);

        return $tables;
    }

    /**
     * Do a table exist in the current database ?
     *
     * @param string $table
     *
     * @return bool
     */
    public static function tableExists(string $table): bool
    {
        global $DB;

        if (!self::isValidIdent($table)) {
            return false;
        }

        $res = $DB->doQuery(
            "SELECT COUNT(*) AS `cpt`
             FROM `information_schema`.`TABLES`
             WHERE `TABLE_SCHEMA` = DATABASE()
               AND `TABLE_NAME` = '" . $DB->escape($table) . "'"
        );
        if ($res === false) {
            return false;
        }
        $row = $DB->fetchAssoc($res);
        $DB->freeResult($res);

        return $row !== null && (int) $row['cpt'] > 0;
    }

    /** Column types that can be grouped by period. */
    public const DATE_TYPES = ['date', 'datetime', 'timestamp'];

    /**
     * The "glpi_*" tables grouped for the table selector of the visual
     * editor: the tables of a GLPI object first, labelled with the name of
     * the object ("Ticket (glpi_tickets)"), then the other tables.
     *
     * @return array<string, array<string, string>> group label => [table => label]
     */
    public static function getTablesForSelector(): array
    {
        $objects = [];
        $others  = [];
        foreach (self::getAllTables() as $table) {
            $label = null;
            if (str_starts_with($table, 'glpi_plugin_')) {
                // Never autoload the classes of the other plugins (possibly
                // inactive or incompatible: a fatal error would break the form).
                $others[$table] = $table;
                continue;
            }
            try {
                $itemtype = getItemTypeForTable($table);
                if ($itemtype !== null && is_a($itemtype, \CommonGLPI::class, true)) {
                    $name = (string) $itemtype::getTypeName(1);
                    if ($name !== '') {
                        $label = sprintf('%1$s (%2$s)', $name, $table);
                    }
                }
            } catch (\Throwable $e) {
                // Unloadable class: keep the raw table name.
                $label = null;
            }
            if ($label !== null) {
                $objects[$table] = $label;
            } else {
                $others[$table] = $table;
            }
        }
        asort($objects, SORT_NATURAL | SORT_FLAG_CASE);

        $groups = [];
        if ($objects !== []) {
            $groups[__('GLPI objects', 'advanceddashboard')] = $objects;
        }
        if ($others !== []) {
            $groups[__('Other tables', 'advanceddashboard')] = $others;
        }

        return $groups;
    }

    /**
     * Columns of a table, with their type and the numeric / date flags.
     *
     * @param string $table
     *
     * @return array<int, array{name: string, type: string, num: bool, date: bool}>
     */
    public static function getColumns(string $table): array
    {
        global $DB;

        if (!self::isValidIdent($table)) {
            return [];
        }

        $columns = [];
        $res = $DB->doQuery(
            "SELECT `COLUMN_NAME`, `DATA_TYPE`
             FROM `information_schema`.`COLUMNS`
             WHERE `TABLE_SCHEMA` = DATABASE()
               AND `TABLE_NAME` = '" . $DB->escape($table) . "'
             ORDER BY `ORDINAL_POSITION`"
        );
        if ($res === false) {
            return [];
        }
        $numeric_types = [
            'tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'bit',
            'decimal', 'numeric', 'float', 'double', 'real',
        ];
        while (($row = $DB->fetchAssoc($res)) !== null) {
            $values = array_values($row);
            $type   = strtolower((string) $values[1]);
            $columns[] = [
                'name' => (string) $values[0],
                'type' => $type,
                'num'  => in_array($type, $numeric_types, true),
                'date' => in_array($type, self::DATE_TYPES, true),
            ];
        }
        $DB->freeResult($res);

        return $columns;
    }

    /**
     * Normalize a raw configuration (from the JSON of the editor) and drop
     * the empty/incomplete entries. No validation of the identifiers here:
     * build() does it against the schema.
     *
     * @param mixed $raw Array or JSON string.
     *
     * @return array The canonical configuration.
     */
    public static function cleanConfig($raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            $raw = [];
        }

        $clean = [
            'table'   => trim((string) ($raw['table'] ?? '')),
            'columns' => [],
            'where'   => [],
            'order'   => [],
            'limit'   => (int) ($raw['limit'] ?? self::DEFAULT_LIMIT),
        ];
        $clean['limit'] = max(1, min($clean['limit'], self::MAX_LIMIT));

        foreach ((array) ($raw['columns'] ?? []) as $col) {
            if (!is_array($col) || trim((string) ($col['col'] ?? '')) === '') {
                continue;
            }
            $fn = strtoupper(trim((string) ($col['fn'] ?? '')));
            $fmt = strtolower(trim((string) ($col['fmt'] ?? '')));
            $clean['columns'][] = [
                'col' => trim((string) $col['col']),
                'fn'  => in_array($fn, self::FNS, true) ? $fn : '',
                'fmt' => isset(self::DATE_FORMATS[$fmt]) ? $fmt : '',
            ];
            if (count($clean['columns']) >= self::MAX_COLUMNS) {
                break;
            }
        }

        foreach ((array) ($raw['where'] ?? []) as $w) {
            if (!is_array($w) || trim((string) ($w['col'] ?? '')) === '') {
                continue;
            }
            $op = strtoupper(trim((string) ($w['op'] ?? '=')));
            if (!in_array($op, self::OPS, true)) {
                $op = '=';
            }
            $val = $w['val'] ?? '';
            if (is_array($val)) {
                $val = array_map(
                    static fn($v) => trim((string) $v),
                    $val
                );
            } else {
                $val = trim((string) $val);
                if ($op === 'BETWEEN' && $val !== '') {
                    // Accept "a~~b" as a convenience form for the two bounds.
                    $parts = preg_split('/~{1,2}/', $val) ?: [$val];
                    $val = array_slice(array_map('trim', $parts), 0, 2);
                }
            }
            $clean['where'][] = [
                'col'   => trim((string) $w['col']),
                'op'    => $op,
                'val'   => $val,
                'preset' => (string) ($w['preset'] ?? ''),
            ];
            if (count($clean['where']) >= self::MAX_WHERES) {
                break;
            }
        }

        foreach ((array) ($raw['order'] ?? []) as $o) {
            if (!is_array($o) || trim((string) ($o['col'] ?? '')) === '') {
                continue;
            }
            $dir = strtoupper(trim((string) ($o['dir'] ?? 'ASC')));
            $clean['order'][] = [
                'col' => trim((string) $o['col']),
                'dir' => $dir === 'DESC' ? 'DESC' : 'ASC',
            ];
        }

        return $clean;
    }

    /**
     * Result alias of a selected column of the configuration.
     *
     * @param array{col: string, fn: string, fmt: string} $col
     *
     * @return string
     */
    public static function aliasFor(array $col): string
    {
        $alias = $col['col'];
        if ($col['fmt'] !== '') {
            $alias .= '_' . $col['fmt'];
        }
        if ($col['fn'] !== '') {
            $alias = $col['fn'] . '_' . $alias;
        }

        return $alias;
    }

    /**
     * SQL expression of a selected column of the configuration (the column is
     * assumed to have been validated against the schema).
     *
     * @param array{col: string, fn: string, fmt: string} $col
     *
     * @return string
     */
    public static function exprFor(array $col): string
    {
        $expr = '`' . $col['col'] . '`';
        if ($col['fmt'] !== '') {
            $expr = sprintf(
                "DATE_FORMAT(%s, '%s')",
                $expr,
                self::DATE_FORMATS[$col['fmt']]
            );
        }
        if ($col['fn'] === 'COUNTD') {
            $expr = 'COUNT(DISTINCT ' . $expr . ')';
        } else if ($col['fn'] !== '') {
            $expr = $col['fn'] . '(' . $expr . ')';
        }

        return $expr;
    }

    /**
     * Build the SELECT statement from a configuration.
     *
     * @param array $raw The configuration (array or JSON string).
     *
     * @return string The SQL statement.
     *
     * @throws \RuntimeException When the configuration is invalid (message
     *                           translatable, displayable to the end user).
     */
    public static function build($raw): string
    {
        global $DB;

        $cfg = self::cleanConfig($raw);

        if ($cfg['table'] === '') {
            throw new \RuntimeException(
                __('The table of the visual query is not defined.', 'advanceddashboard')
            );
        }
        if (!self::isValidIdent($cfg['table']) || !self::tableExists($cfg['table'])) {
            throw new \RuntimeException(
                sprintf(__('The table "%s" does not exist in the database.', 'advanceddashboard'), $cfg['table'])
            );
        }

        if (count($cfg['columns']) === 0) {
            throw new \RuntimeException(
                __('The visual query must select at least one column.', 'advanceddashboard')
            );
        }

        // Validate the columns against the real schema of the table.
        $schema = [];
        foreach (self::getColumns($cfg['table']) as $colinfo) {
            $schema[$colinfo['name']] = $colinfo;
        }
        $selects = [];
        $aliases = [];
        $groups = [];
        $has_agg = false;
        foreach ($cfg['columns'] as $col) {
            if (!self::isValidIdent($col['col']) || !isset($schema[$col['col']])) {
                throw new \RuntimeException(
                    sprintf(__('The column "%1$s" does not exist in the table "%2$s".', 'advanceddashboard'), $col['col'], $cfg['table'])
                );
            }
            if ($col['fmt'] !== '' && !$schema[$col['col']]['date']) {
                throw new \RuntimeException(
                    sprintf(__('The column "%s" is not a date: it cannot be regrouped by period.', 'advanceddashboard'), $col['col'])
                );
            }
            $alias = self::aliasFor($col);
            if (isset($aliases[$alias])) {
                // Avoid duplicate aliases (same column selected twice).
                $i = 2;
                while (isset($aliases[$alias . '_' . $i])) {
                    $i++;
                }
                $alias .= '_' . $i;
            }
            $aliases[$alias] = true;
            $expr = self::exprFor($col);
            $selects[] = $expr . ' AS `' . $alias . '`';
            if ($col['fn'] !== '') {
                $has_agg = true;
            } else {
                $groups[$expr] = true;
            }
        }

        // WHERE clause.
        $wheres = [];
        foreach ($cfg['where'] as $w) {
            if (!self::isValidIdent($w['col']) || !isset($schema[$w['col']])) {
                throw new \RuntimeException(
                    sprintf(__('The filter column "%1$s" does not exist in the table "%2$s".', 'advanceddashboard'), $w['col'], $cfg['table'])
                );
            }
            $field = '`' . $w['col'] . '`';
            $op = $w['op'];
            $val = $w['val'];

            if ($op === 'IS NULL' || $op === 'IS NOT NULL') {
                $wheres[] = $field . ' ' . $op;
                continue;
            }

            $preset = isset(self::VALUE_PRESETS[$w['preset']]) ? self::VALUE_PRESETS[$w['preset']] : '';

            if ($op === 'IN' || $op === 'NOT IN') {
                $items = is_array($val) ? $val : explode(',', (string) $val);
                $list = [];
                foreach ($items as $item) {
                    $item = trim((string) $item);
                    if ($item === '') {
                        continue;
                    }
                    $list[] = isset(self::VALUE_PRESETS[$item])
                        ? self::VALUE_PRESETS[$item]
                        : "'" . $DB->escape($item) . "'";
                }
                if (count($list) === 0) {
                    continue; // Empty IN: ignore the filter.
                }
                $wheres[] = $field . ' ' . $op . ' (' . implode(', ', $list) . ')';
                continue;
            }

            if ($op === 'BETWEEN') {
                $bounds = is_array($val) ? array_values($val) : [$val, $val];
                $b0 = self::buildLiteral((string) ($bounds[0] ?? ''), (string) $w['preset'], $DB);
                $b1 = self::buildLiteral((string) ($bounds[1] ?? ''), '', $DB);
                $wheres[] = $field . ' BETWEEN ' . $b0 . ' AND ' . $b1;
                continue;
            }

            if (is_array($val)) {
                $val = (string) ($val[0] ?? '');
            }
            $wheres[] = $field . ' ' . $op . ' ' . self::buildLiteral((string) $val, (string) $w['preset'], $DB);
        }

        // ORDER BY clause: only on the aliases / selected columns.
        $orders = [];
        foreach ($cfg['order'] as $o) {
            if (!isset($aliases[$o['col']])) {
                throw new \RuntimeException(
                    sprintf(__('The order column "%s" must be one of the selected columns.', 'advanceddashboard'), $o['col'])
                );
            }
            $orders[] = '`' . $o['col'] . '` ' . $o['dir'];
        }

        $sql = 'SELECT ' . implode(', ', $selects) . ' FROM `' . $cfg['table'] . '`';
        if (count($wheres) > 0) {
            $sql .= ' WHERE ' . implode(' AND ', $wheres);
        }
        if ($has_agg && count($groups) > 0) {
            $sql .= ' GROUP BY ' . implode(', ', array_keys($groups));
        }
        if (count($orders) > 0) {
            $sql .= ' ORDER BY ' . implode(', ', $orders);
        }
        $sql .= ' LIMIT ' . $cfg['limit'];

        return $sql;
    }

    /**
     * Build a literal usable in the WHERE clause: a whitelisted relative date
     * preset, or an escaped quoted string.
     *
     * @param string     $value
     * @param string     $preset
     * @param \DBmysql   $DB
     *
     * @return string
     */
    private static function buildLiteral(string $value, string $preset, $DB): string
    {
        if ($preset !== '' && isset(self::VALUE_PRESETS[$preset])) {
            return self::VALUE_PRESETS[$preset];
        }
        if ($value !== '' && isset(self::VALUE_PRESETS[$value])) {
            // The value itself is a whitelisted relative date keyword.
            return self::VALUE_PRESETS[$value];
        }

        return "'" . $DB->escape($value) . "'";
    }
}
