<?php
namespace GlpiPlugin\Advanceddashboard;

use PDO;
use RuntimeException;

/** Query execution is isolated from GLPI's privileged database connection. */
final class QueryRunner
{
    public const MAX_ROWS = 5000;
    public const STATEMENT_TIMEOUT_MS = 15000;
    private const MAX_RESULT_BYTES = 2_000_000;
    private static array $cache = [];

    public static function sanitizeSql(string $sql): string
    {
        $sql = rtrim(trim($sql), "; \t\n\r\0\x0B");
        if ($sql === '' || strlen($sql) > 65536 || !preg_match('/^(SELECT|WITH)\b/i', $sql)) {
            throw new RuntimeException(__('Only a single SELECT query is allowed.', 'advanceddashboard'));
        }
        if (preg_match('/;|--|#|\/\*|\*\/|\x00/', $sql)
            || preg_match('/\b(INTO|OUTFILE|DUMPFILE|LOAD_FILE|LOAD\s+DATA|SLEEP|BENCHMARK|GET_LOCK|RELEASE_LOCK|RELEASE_ALL_LOCKS|FOR\s+UPDATE|LOCK\s+IN\s+SHARE\s+MODE|PROCEDURE|GRANT|SHUTDOWN)\b/i', $sql)) {
            throw new RuntimeException(__('The SQL query contains a forbidden construct.', 'advanceddashboard'));
        }
        return $sql;
    }

    public static function run(string $sql, int $maxrows = self::MAX_ROWS, ?int $timeout = null): array
    {
        Access::requireRead();
        $sql = self::sanitizeSql($sql);
        $maxrows = max(1, min($maxrows, self::MAX_ROWS));
        $ms = max(100, min(self::STATEMENT_TIMEOUT_MS, $timeout ?? self::STATEMENT_TIMEOUT_MS));
        $key = hash('sha256', $sql . "\0" . $maxrows . "\0" . $ms);
        if (isset(self::$cache[$key])) {
            error_log('[advanceddashboard] user=' . (int) \Session::getLoginUserID()
                . ' query_sha256=' . hash('sha256', $sql) . ' status=cache_hit');
            return self::$cache[$key];
        }
        $pdo = ReportingConnection::connection();
        $stmt = null;
        $started = false;
        $start = microtime(true);
        $status = 'failed';
        try {
            // Fail closed on engines without a supported server-side timeout.
            try {
                $pdo->exec('SET SESSION max_statement_time = ' . number_format($ms / 1000, 3, '.', ''));
            } catch (\PDOException) {
                $pdo->exec('SET SESSION max_execution_time = ' . $ms);
            }
            $pdo->exec('START TRANSACTION READ ONLY');
            $started = true;
            $stmt = $pdo->query($sql);
            if ($stmt === false || $stmt->columnCount() === 0) {
                throw new RuntimeException('The SQL query did not return a result set.');
            }
            $columns = [];
            for ($i = 0; $i < $stmt->columnCount(); $i++) {
                $meta = $stmt->getColumnMeta($i);
                $columns[] = (string) ($meta['name'] ?? ('column_' . $i));
            }
            $rows = [];
            $bytes = 0;
            $truncated = false;
            while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
                $bytes += strlen(serialize($row));
                if (count($rows) >= $maxrows || $bytes > self::MAX_RESULT_BYTES) {
                    $truncated = true;
                    break;
                }
                $rows[] = $row;
            }
            $status = 'ok';
            $result = ['columns' => $columns, 'rows' => $rows, 'count' => count($rows),
                'truncated' => $truncated, 'elapsed' => round(microtime(true) - $start, 4)];
            // Small per-request cache; never share data across user sessions.
            if (count(self::$cache) < 8 && $bytes < 250000) {
                self::$cache[$key] = $result;
            }
            return $result;
        } catch (\Throwable) {
            throw new RuntimeException(__('Reporting query failed or was refused.', 'advanceddashboard'));
        } finally {
            try {
                if ($stmt instanceof \PDOStatement) {
                    $stmt->closeCursor();
                }
                if ($started) {
                    $pdo->exec('ROLLBACK');
                }
            } catch (\Throwable) {
                // A failed cleanup makes the connection unsuitable for reuse.
                ReportingConnection::reset();
            } finally {
                error_log('[advanceddashboard] user=' . (int) \Session::getLoginUserID()
                    . ' query_sha256=' . hash('sha256', $sql) . ' status=' . $status
                    . ' duration_ms=' . (int) ((microtime(true) - $start) * 1000));
            }
        }
    }

    public static function runAssoc(string $sql, int $maxrows = self::MAX_ROWS): array
    {
        $result = self::run($sql, $maxrows);
        $result['rows'] = array_map(fn($row) => array_combine($result['columns'], $row), $result['rows']);
        return $result;
    }
}
