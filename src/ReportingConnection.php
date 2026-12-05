<?php
namespace GlpiPlugin\Advanceddashboard;

use PDO;
use RuntimeException;

/**
 * Independent, least-privilege reporting connection. Never falls back to $DB.
 * The database administrator must grant SELECT only on explicitly approved
 * reporting views, and must not grant EXECUTE, FILE, or write privileges.
 */
final class ReportingConnection
{
    private static ?PDO $pdo = null;
    private static ?array $config = null;

    private static function config(): array
    {
        if (self::$config !== null) {
            return self::$config;
        }
        $path = GLPI_CONFIG_DIR . '/advanceddashboard-reporting.json';
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Reporting connection is not configured.');
        }
        try {
            $c = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new RuntimeException('Invalid reporting configuration.');
        }
        if (!is_array($c) || !is_string($c['database'] ?? null)
            || !preg_match('/^[a-zA-Z0-9_]+$/D', $c['database'])
            || !is_string($c['username'] ?? null) || $c['username'] === ''
            || !is_string($c['password'] ?? null) || $c['password'] === ''
            || !is_array($c['tables'] ?? null) || !$c['tables']) {
            throw new RuntimeException('Invalid reporting configuration.');
        }
        foreach ($c['tables'] as $table) {
            if (!is_string($table) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D', $table)) {
                throw new RuntimeException('Invalid reporting table allowlist.');
            }
        }
        return self::$config = $c;
    }

    public static function tables(): array
    {
        Access::requireRead();
        try {
            return array_values(array_unique(self::config()['tables']));
        } catch (RuntimeException) {
            return [];
        }
    }

    public static function connection(): PDO
    {
        Access::requireRead();
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $c = self::config();
        $socket = $c['socket'] ?? '/run/mysqld/mysqld.sock';
        // Local Unix socket only; no accidental plaintext remote DB connection.
        if (!is_string($socket) || !preg_match('~^/[a-zA-Z0-9_./-]+$~D', $socket)) {
            throw new RuntimeException('Invalid reporting database socket.');
        }
        try {
            $pdo = new PDO('mysql:unix_socket=' . $socket . ';dbname=' . $c['database'] . ';charset=utf8mb4',
                $c['username'], $c['password'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
                    PDO::MYSQL_ATTR_LOCAL_INFILE => false,
                    PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
                    PDO::ATTR_PERSISTENT => false,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
            self::validateGrants($pdo, $c);
            return self::$pdo = $pdo;
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw new RuntimeException('Reporting database connection failed.');
            }
            throw $e;
        } catch (\Throwable) {
            throw new RuntimeException('Reporting database connection failed.');
        }
    }

    /** Refuse accidentally privileged accounts, roles, and base-table grants. */
    private static function validateGrants(PDO $pdo, array $config): void
    {
        $allowed = array_fill_keys($config['tables'], false);
        $stmt = $pdo->query('SHOW GRANTS FOR CURRENT_USER');
        try {
            $grants = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } finally {
            $stmt->closeCursor();
        }
        foreach ($grants as $grant) {
            if (preg_match('/\bWITH\s+(GRANT|ADMIN)\s+OPTION\b/i', $grant)) {
                throw new RuntimeException('Reporting account has elevated privileges.');
            }
            if (preg_match('/^GRANT USAGE ON \*\.\* TO /i', $grant)) {
                continue;
            }
            if (!preg_match('/^GRANT SELECT ON \x60([a-zA-Z0-9_]+)\x60\.\x60([a-zA-Z0-9_]+)\x60 TO /i', $grant, $m)
                || $m[1] !== $config['database'] || !array_key_exists($m[2], $allowed)) {
                throw new RuntimeException('Reporting account has privileges outside approved views.');
            }
            $allowed[$m[2]] = true;
        }
        foreach ($allowed as $table => $granted) {
            if (!$granted) {
                throw new RuntimeException('Reporting view grant missing.');
            }
            $stmt = $pdo->prepare(
                'SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
            );
            try {
                $stmt->execute([$table]);
                if ($stmt->fetchColumn() !== 'VIEW') {
                    throw new RuntimeException('Only approved reporting views are allowed.');
                }
            } finally {
                $stmt->closeCursor();
            }
        }
    }

    public static function reset(): void
    {
        self::$pdo = null;
    }

    public static function columns(string $table): array
    {
        if (!in_array($table, self::tables(), true)) {
            return [];
        }
        $stmt = self::connection()->prepare(
            'SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION'
        );
        try {
            $stmt->execute([$table]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } finally {
            $stmt->closeCursor();
        }
    }

    public static function quote(string $value): string
    {
        $quoted = self::connection()->quote($value);
        if ($quoted === false) {
            throw new RuntimeException('Invalid SQL value.');
        }
        return $quoted;
    }
}
