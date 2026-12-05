<?php
declare(strict_types=1);
// Only executed against an ephemeral CI MariaDB instance.
require __DIR__ . '/security.php';
use GlpiPlugin\Advanceddashboard\QueryRunner;
use GlpiPlugin\Advanceddashboard\ReportingConnection;

$configDir = sys_get_temp_dir() . '/advdash-test-' . bin2hex(random_bytes(6));
mkdir($configDir, 0700);
define('GLPI_CONFIG_DIR', $configDir);
require __DIR__ . '/../src/ReportingConnection.php';
require __DIR__ . '/../src/DirectPolicy.php';

function refused(callable $fn): bool {
    try { $fn(); return false; } catch (RuntimeException) { return true; }
}
expect(refused(fn() => QueryRunner::run('SELECT 1')), 'missing configuration fails closed');
$config = [
    'socket' => getenv('ADVDASH_TEST_SOCKET') ?: '/run/mysqld/mysqld.sock',
    'database' => 'advdash_reporting',
    'username' => getenv('ADVDASH_TEST_BAD') ? 'advdash_bad' : 'advdash_reader',
    'password' => 'test-only-ci-password',
    'tables' => ['glpi_report_computers']
];
file_put_contents($configDir . '/advanceddashboard-reporting.json', json_encode($config), LOCK_EX);
try {
    if (getenv('ADVDASH_TEST_BAD')) {
        $message = '';
        try { ReportingConnection::connection(); } catch (RuntimeException $e) { $message = $e->getMessage(); }
        expect(str_contains($message, 'privileges outside approved views'), 'overprivileged DB account must be refused');
        echo "Excess grants correctly refused\n";
    } else {
        $r = QueryRunner::run('SELECT id,name FROM glpi_report_computers ORDER BY id');
        expect($r['count'] === 2 && $r['columns'] === ['id','name'], 'approved view query');
        expect(QueryRunner::run('SELECT id FROM glpi_report_computers', 1)['truncated'], 'row cap');
        expect(QueryRunner::run('SELECT id FROM glpi_report_computers WHERE id = 999')['columns'] === ['id'], 'empty result retains metadata');
        expect(refused(fn() => QueryRunner::run('SELECT secret FROM glpi_private.secrets')), 'private table denied by DB');
        expect(refused(fn() => QueryRunner::run('SELECT * FROM glpi_private.computers')), 'base table denied by DB');
        expect(refused(fn() => ReportingConnection::connection()->exec('DELETE FROM glpi_report_computers')), 'database independently denies writes');
        expect(count(ReportingConnection::columns('glpi_report_computers')) === 2, 'approved metadata');
        expect(ReportingConnection::columns('secrets') === [], 'unapproved metadata denied');
        echo "Database isolation tests passed\n";
    }
} finally {
    unlink($configDir . '/advanceddashboard-reporting.json');
    rmdir($configDir);
}
