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
 * Safe runner of the SQL queries written by the users.
 *
 * Only a single SELECT (or WITH ... SELECT) statement can be executed: the
 * statement is checked against a list of forbidden patterns, the number of
 * fetched rows is capped, and a server-side execution timeout is requested
 * (MariaDB "max_statement_time", silently ignored on other engines).
 */
class QueryRunner
{
    /** Hard cap of the rows fetched for a widget. */
    public const MAX_ROWS = 5000;

    /** Execution timeout applied on the connection, in milliseconds. */
    public const STATEMENT_TIMEOUT_MS = 15000;

    /**
     * Validate and clean a raw SQL statement typed by a user.
     *
     * @param string $sql
     *
     * @return string The cleaned statement.
     *
     * @throws \RuntimeException When the statement is refused.
     */
    public static function sanitizeSql(string $sql): string
    {
        $sql = trim($sql);
        $sql = rtrim($sql, "; \t\n\r\0\x0B");

        if ($sql === '') {
            throw new \RuntimeException(
                __('The SQL query is empty.', 'advanceddashboard')
            );
        }

        if (!preg_match('/^(SELECT|WITH)\b/i', $sql)) {
            throw new \RuntimeException(
                __('Only "SELECT" queries (or "WITH ... SELECT") are allowed.', 'advanceddashboard')
            );
        }

        if (str_contains($sql, ';')) {
            throw new \RuntimeException(
                __('Only one statement can be executed: remove the ";" characters.', 'advanceddashboard')
            );
        }

        if (preg_match('/--|\/\*|\*\//', $sql)) {
            throw new \RuntimeException(
                __('The SQL comments (--, /* */) are not allowed in the queries.', 'advanceddashboard')
            );
        }

        $forbidden = [
            '/\binto\s+out\s*file\b|\binto\s+dumpfile\b/i' => 'INTO OUTFILE / INTO DUMPFILE',
            '/\bload_file\s*\(/i'           => 'LOAD_FILE()',
            '/\bload\s+data\b/i'            => 'LOAD DATA',
            '/\bsleep\s*\(/i'               => 'SLEEP()',
            '/\bbenchmark\s*\(/i'           => 'BENCHMARK()',
            '/\bmysql\s*\./i'               => 'mysql.',
            '/\bperformance_schema\s*\./i'  => 'performance_schema.',
            '/\bprocedure\b/i'              => 'PROCEDURE',
            '/\bgrant\b/i'                  => 'GRANT',
            '/\bshutdown\b/i'               => 'SHUTDOWN',
        ];
        foreach ($forbidden as $pattern => $label) {
            if (preg_match($pattern, $sql)) {
                throw new \RuntimeException(
                    sprintf(__('The SQL query contains a forbidden pattern: %s', 'advanceddashboard'), $label)
                );
            }
        }

        return $sql;
    }

    /**
     * Execute a query and normalize its result.
     *
     * @param string   $sql     A statement validated by sanitizeSql().
     * @param int      $maxrows Maximum number of rows to fetch.
     * @param int|null $timeout Execution timeout in milliseconds (null = default).
     *
     * @return array{columns: array<int, string>, rows: array<int, array<int, string|null>>, count: int, truncated: bool, elapsed: float}
     *
     * @throws \RuntimeException When the query is refused or fails.
     */
    public static function run(string $sql, int $maxrows = self::MAX_ROWS, ?int $timeout = null): array
    {
        global $DB;

        $sql = self::sanitizeSql($sql);
        $maxrows = max(1, min($maxrows, self::MAX_ROWS));

        // Protect the server against runaway queries. The timeout is applied
        // to the shared GLPI connection, so its previous value is restored
        // right after the query.
        $restore = self::setStatementTimeout(max(100, (int) ($timeout ?? self::STATEMENT_TIMEOUT_MS)));

        $start = microtime(true);
        try {
            $res = $DB->doQuery($sql);
        } catch (\RuntimeException $e) {
            // QueryException (or mysqli_sql_exception): replace the raw
            // exception (which contains the full SQL text) by a clean message
            // for the end user.
            throw new \RuntimeException(
                __('The SQL query failed: ', 'advanceddashboard')
                . ($DB->error() !== '' ? $DB->error() : __('invalid query', 'advanceddashboard')),
                0,
                $e
            );
        } finally {
            if ($restore !== null) {
                try {
                    $DB->doQuery($restore);
                } catch (\Throwable $e) {
                    // Nothing more can be done.
                }
            }
        }
        if ($res === true) {
            throw new \RuntimeException(
                __('The SQL query did not return any result set.', 'advanceddashboard')
            );
        }

        $columns = [];
        $rows = [];
        $truncated = false;
        while (($assoc = $DB->fetchAssoc($res)) !== null) {
            if (count($columns) === 0) {
                $columns = array_keys($assoc);
            }
            if (count($rows) >= $maxrows) {
                $truncated = true;
                break;
            }
            $rows[] = array_values($assoc);
        }
        $DB->freeResult($res);

        return [
            'columns'   => $columns,
            'rows'      => $rows,
            'count'     => count($rows),
            'truncated' => $truncated,
            'elapsed'   => round(microtime(true) - $start, 4),
        ];
    }

    /**
     * Apply a server-side execution timeout on the current connection:
     * "max_statement_time" (MariaDB, in seconds) or "max_execution_time"
     * (MySQL, in milliseconds, SELECT only).
     *
     * @param int $timeout_ms
     *
     * @return string|null The statement restoring the previous value, or null
     *                     when no timeout could be applied.
     */
    private static function setStatementTimeout(int $timeout_ms): ?string
    {
        global $DB;

        $variables = [
            'max_statement_time' => number_format($timeout_ms / 1000, 3, '.', ''),
            'max_execution_time' => (string) $timeout_ms,
        ];
        foreach ($variables as $variable => $value) {
            try {
                // Fails with an "unknown system variable" error on the
                // engine that does not support this variable.
                $res = $DB->doQuery('SELECT @@SESSION.' . $variable . ' AS `previous`');
                $row = $res === true ? null : $DB->fetchAssoc($res);
                if ($res !== true) {
                    $DB->freeResult($res);
                }
                if (!is_array($row) || !is_numeric($row['previous'])) {
                    continue;
                }
                $DB->doQuery('SET SESSION ' . $variable . ' = ' . $value);

                return 'SET SESSION ' . $variable . ' = ' . $row['previous'];
            } catch (\Throwable $e) {
                // Variable not supported by this engine: try the next one.
            }
        }

        return null;
    }

    /**
     * Execute a query and return its result rows as associative arrays
     * (column name => value).
     *
     * @param string $sql
     * @param int    $maxrows
     *
     * @return array{columns: array<int, string>, rows: array<int, array<string, string|null>>, count: int, truncated: bool, elapsed: float}
     */
    public static function runAssoc(string $sql, int $maxrows = self::MAX_ROWS): array
    {
        $result = self::run($sql, $maxrows);
        $assoc = [];
        foreach ($result['rows'] as $row) {
            $assoc[] = array_combine($result['columns'], $row);
        }
        $result['rows'] = $assoc;

        return $result;
    }
}
