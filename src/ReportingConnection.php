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
            throw new RuntimeException(__('Reporting connection is not configured.', 'advanceddashboard'));
        }
        try {
            $c = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new RuntimeException(__('Invalid reporting configuration.', 'advanceddashboard'));
        }
        return self::$config = self::normalize($c);
    }

    private static function normalize(mixed $c): array
    {
        if (!is_array($c) || !is_string($c['database'] ?? null)
            || !preg_match('/^[a-zA-Z0-9_]+$/D', $c['database'])
            || !is_string($c['username'] ?? null) || $c['username'] === ''
            || !is_string($c['password'] ?? null) || $c['password'] === ''
            || !is_array($c['tables'] ?? null) || !$c['tables']) {
            throw new RuntimeException(__('Invalid reporting configuration.', 'advanceddashboard'));
        }
        foreach ($c['tables'] as $table) {
            if (!is_string($table) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D', $table)) {
                throw new RuntimeException(__('Invalid reporting table allowlist.', 'advanceddashboard'));
            }
        }
        $socket = $c['socket'] ?? '/run/mysqld/mysqld.sock';
        if (!is_string($socket) || !preg_match('~^/[a-zA-Z0-9_./-]+$~D', $socket)) {
            throw new RuntimeException(__('Invalid reporting database socket.', 'advanceddashboard'));
        }
        if (count($c['tables']) > 100 || strlen($c['username']) > 128 || strlen($c['password']) > 1024) {
            throw new RuntimeException(__('Invalid reporting configuration.', 'advanceddashboard'));
        }
        return ['socket' => $socket, 'database' => $c['database'], 'username' => $c['username'],
            'password' => $c['password'], 'tables' => array_values(array_unique($c['tables']))];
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
        return self::$pdo = self::open(self::config());
    }

    private static function open(array $c): PDO
    {
        $socket = $c['socket'] ?? '/run/mysqld/mysqld.sock';
        // Local Unix socket only; no accidental plaintext remote DB connection.
        if (!is_string($socket) || !preg_match('~^/[a-zA-Z0-9_./-]+$~D', $socket)) {
            throw new RuntimeException(__('Invalid reporting database socket.', 'advanceddashboard'));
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
            return $pdo;
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw new RuntimeException(__('Reporting database connection failed.', 'advanceddashboard'));
            }
            throw $e;
        } catch (\Throwable) {
            throw new RuntimeException(__('Reporting database connection failed.', 'advanceddashboard'));
        }
    }

    private static function requireEdit(): void
    {
        if (!Access::edit()) {
            throw new RuntimeException(__('Access denied.', 'advanceddashboard'));
        }
    }

    public static function settings(): array
    {
        self::requireEdit();
        try {
            $c = self::config();
            unset($c['password']);
            return $c;
        } catch (RuntimeException) {
            return ['socket' => '/run/mysqld/mysqld.sock', 'database' => 'glpi',
                'username' => 'advdash_direct', 'tables' => array_keys(DirectPolicy::COLUMNS)];
        }
    }

    /** Validate candidate without changing active config or exposing passwords. */
    public static function configure(array $input, bool $save): void
    {
        self::requireEdit();
        if (($input['password'] ?? '') === '') {
            $old = self::config();
            if (($input['username'] ?? null) !== $old['username']
                || ($input['database'] ?? null) !== $old['database']
                || ($input['socket'] ?? null) !== $old['socket']) {
                throw new RuntimeException(__('Enter a password for the new connection.', 'advanceddashboard'));
            }
            $input['password'] = $old['password'];
        }
        $candidate = self::normalize($input);
        $pdo = self::open($candidate);
        $pdo = null;
        if (!$save) {
            return;
        }

        $dir = realpath(GLPI_CONFIG_DIR);
        $public = realpath(GLPI_ROOT . '/public');
        if ($dir === false || !is_writable($dir) || ($public !== false && ($dir === $public || str_starts_with($dir, $public . '/')))) {
            throw new RuntimeException(__('The protected GLPI configuration directory is not writable.', 'advanceddashboard'));
        }
        $path = $dir . '/advanceddashboard-reporting.json';
        if (is_link($path)) {
            throw new RuntimeException(__('Cannot save reporting configuration.', 'advanceddashboard'));
        }
        $tmp = tempnam($dir, '.advdash-');
        if ($tmp === false || dirname($tmp) !== $dir) {
            if (is_string($tmp)) { @unlink($tmp); }
            throw new RuntimeException(__('Cannot save reporting configuration.', 'advanceddashboard'));
        }
        try {
            $json = json_encode($candidate, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
            if (!chmod($tmp, 0600) || file_put_contents($tmp, $json, LOCK_EX) !== strlen($json)
                || !rename($tmp, $path)) {
                throw new RuntimeException(__('Cannot save reporting configuration.', 'advanceddashboard'));
            }
        } finally {
            if (is_file($tmp)) { @unlink($tmp); }
        }
        self::$config = $candidate;
        self::$pdo = null;
    }

    /** Refuse accidentally privileged accounts, roles, and base-table grants. */
    private static function validateGrants(PDO $pdo, array $config): void
    {
        $direct = DirectPolicy::isDirect($config['tables']);
        if ($direct && array_diff($config['tables'], array_keys(DirectPolicy::COLUMNS))) {
            throw new RuntimeException(__('Reporting account has privileges outside approved views.', 'advanceddashboard'));
        }
        $allowed = array_fill_keys($config['tables'], false);
        $stmt = $pdo->query('SHOW GRANTS FOR CURRENT_USER');
        try {
            $grants = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } finally {
            $stmt->closeCursor();
        }
        foreach ($grants as $grant) {
            if (preg_match('/\bWITH\s+(GRANT|ADMIN)\s+OPTION\b/i', $grant)) {
                throw new RuntimeException(__('Reporting account has elevated privileges.', 'advanceddashboard'));
            }
            if (preg_match('/^GRANT USAGE ON \*\.\* TO /i', $grant)) {
                continue;
            }
            if ($direct) {
                // SHOW GRANTS emits one SELECT column-list grant per table.
                if (!preg_match('/^GRANT SELECT\s*\(([^()]+)\)\s+ON \x60([a-zA-Z0-9_]+)\x60\.\x60([a-zA-Z0-9_]+)\x60 TO /i', $grant, $m)
                    || $m[2] !== $config['database'] || !array_key_exists($m[3], $allowed)) {
                    throw new RuntimeException(__('Reporting account has privileges outside approved views.', 'advanceddashboard'));
                }
                $columns = array_map(static fn($s) => trim(trim($s), "\x60"), explode(',', $m[1]));
                $expected = DirectPolicy::COLUMNS[$m[3]];
                sort($columns);
                sort($expected);
                if ($columns !== $expected || $allowed[$m[3]]) {
                    throw new RuntimeException(__('Reporting account has privileges outside approved views.', 'advanceddashboard'));
                }
                $allowed[$m[3]] = true;
            } else {
                if (!preg_match('/^GRANT SELECT ON \x60([a-zA-Z0-9_]+)\x60\.\x60([a-zA-Z0-9_]+)\x60 TO /i', $grant, $m)
                    || $m[1] !== $config['database'] || !array_key_exists($m[2], $allowed)) {
                    throw new RuntimeException(__('Reporting account has privileges outside approved views.', 'advanceddashboard'));
                }
                $allowed[$m[2]] = true;
            }
        }
        foreach ($allowed as $table => $granted) {
            if (!$granted) {
                throw new RuntimeException(__('Reporting view grant missing.', 'advanceddashboard'));
            }
            $stmt = $pdo->prepare(
                'SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
            );
            try {
                $stmt->execute([$table]);
                if ($stmt->fetchColumn() !== ($direct ? 'BASE TABLE' : 'VIEW')) {
                    throw new RuntimeException(__('Only approved reporting views are allowed.', 'advanceddashboard'));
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
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (isset(DirectPolicy::COLUMNS[$table])) {
                $rows = array_values(array_filter($rows, static fn($row) => in_array($row['COLUMN_NAME'], DirectPolicy::COLUMNS[$table], true)));
            }
            return $rows;
        } finally {
            $stmt->closeCursor();
        }
    }

    public static function quote(string $value): string
    {
        $quoted = self::connection()->quote($value);
        if ($quoted === false) {
            throw new RuntimeException(__('Invalid SQL value.', 'advanceddashboard'));
        }
        return $quoted;
    }
}
