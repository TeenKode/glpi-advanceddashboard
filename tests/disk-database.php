<?php
declare(strict_types=1);
// Isolated disposable CI database only. Exercise the exact production collector SQL.
class CommonDBTM {}
class DBConnection {
    public static function getDefaultCharset() { return 'utf8mb4'; }
    public static function getDefaultCollation() { return 'utf8mb4_unicode_ci'; }
}
require __DIR__.'/../src/DiskHistory.php';
use GlpiPlugin\Advanceddashboard\DiskHistory as D;
$pdo = new PDO('mysql:unix_socket='.getenv('ADVDASH_TEST_SOCKET').';dbname=glpi_private','root','test-only-root-password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$DB = new class($pdo) {
    public function __construct(private PDO $pdo) {}
    public function tableExists($table) { return (bool)$this->pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=".$this->pdo->quote($table))->fetchColumn(); }
    public function doQuery($sql) { return $this->pdo->query($sql); }
};
$pdo->exec("CREATE TABLE glpi_computers (id int unsigned PRIMARY KEY,last_inventory_update timestamp NULL,is_deleted tinyint NOT NULL DEFAULT 0,is_template tinyint NOT NULL DEFAULT 0)");
$pdo->exec("CREATE TABLE glpi_items_disks (id int unsigned PRIMARY KEY,items_id int unsigned,itemtype varchar(30),is_dynamic tinyint,is_deleted tinyint,totalsize bigint,freesize bigint)");
$pdo->exec("INSERT INTO glpi_computers VALUES (1,NOW()-INTERVAL 1 DAY,0,0),(2,NOW()-INTERVAL 8 DAY,0,0),(3,NOW()-INTERVAL 1 DAY,1,0)");
$pdo->exec("INSERT INTO glpi_items_disks VALUES (1,1,'Computer',1,0,1000,100),(2,1,'Computer',1,0,1000,2000),(3,2,'Computer',1,0,1000,100),(4,3,'Computer',1,0,1000,100),(5,1,'Computer',0,0,1000,100),(6,1,'Computer',1,1,1000,100)");
function countRows(PDO $pdo): int { return (int)$pdo->query('SELECT COUNT(*) FROM '.D::TABLE)->fetchColumn(); }
function check(bool $ok): void { if (!$ok) { throw new RuntimeException('Disk collector integration test failed'); } }
check(D::install());
check(D::install());
check(D::cronDiskhistory()===1 && countRows($pdo)===1);
check(D::cronDiskhistory()===1 && countRows($pdo)===1);
$pdo->exec("UPDATE glpi_computers SET last_inventory_update=NOW() WHERE id=1");
$pdo->exec("UPDATE glpi_items_disks SET freesize=50 WHERE id=1");
check(D::cronDiskhistory()===1 && countRows($pdo)===2);
$pdo->exec("UPDATE ".D::TABLE." SET sampled_at=NOW()-INTERVAL 366 DAY WHERE free_mib=100");
check(D::cronDiskhistory()===1 && countRows($pdo)===1);
echo "Disk collector integration passed\n";
