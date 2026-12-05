<?php
declare(strict_types=1);

namespace GlpiPlugin\Advanceddashboard;

/** Fixed queries, never accepts arbitrary SQL or uses reporting credentials. */
final class DiskHistory extends \CommonDBTM
{
    public const TABLE = 'glpi_plugin_advanceddashboard_diskhistories';
    public const RETENTION = 365;
    public const STALE_DAYS = 7;

    public static function getTypeName($nb = 0)
    {
        return 'Мониторинг дисков';
    }

    public static function install(): bool
    {
        global $DB;
        $charset = \DBConnection::getDefaultCharset();
        $collation = \DBConnection::getDefaultCollation();
        return (bool) $DB->doQuery("CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            disk_id int unsigned NOT NULL,
            computer_id int unsigned NOT NULL,
            inventory_at timestamp NOT NULL,
            sampled_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            total_mib bigint unsigned NOT NULL,
            free_mib bigint unsigned NOT NULL,
            alert_checked tinyint NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY disk_inventory (disk_id,inventory_at),
            KEY computer_inventory (computer_id,inventory_at),
            KEY retention (sampled_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation");
    }

    public static function cronInfo($name)
    {
        return $name === 'diskhistory' ? ['description' => 'Сохранение истории заполненности дисков'] : [];
    }

    public static function cronDiskhistory($task = null): int
    {
        global $DB;
        if (!$DB->tableExists(self::TABLE)) {
            return 0;
        }
        // A repeated inventory timestamp is not a new observation. Only agent-managed
        // volumes are sampled; old inventory is not represented as current data.
        $sql = "INSERT INTO `" . self::TABLE . "`
            (disk_id,computer_id,inventory_at,total_mib,free_mib)
            SELECT d.id,c.id,c.last_inventory_update,d.totalsize,d.freesize
            FROM glpi_items_disks d JOIN glpi_computers c ON c.id=d.items_id
            WHERE d.itemtype='Computer' AND d.is_dynamic=1 AND d.is_deleted=0
                AND c.is_deleted=0 AND c.is_template=0 AND d.totalsize>0
                AND d.freesize BETWEEN 0 AND d.totalsize
                AND c.last_inventory_update >= NOW() - INTERVAL 7 DAY
                AND c.last_inventory_update <= NOW()
            ON DUPLICATE KEY UPDATE sampled_at=glpi_plugin_advanceddashboard_diskhistories.sampled_at";
        if (!$DB->doQuery($sql)) {
            throw new \RuntimeException('Disk history collection failed');
        }
        if (!$DB->doQuery("DELETE FROM `" . self::TABLE . "` WHERE sampled_at < NOW() - INTERVAL 365 DAY")) {
            throw new \RuntimeException('Disk history retention failed');
        }
        if (class_exists(\NotificationEvent::class)) {
            self::notifyThresholds();
        }
        return 1;
    }

    /** Process only the newest inventory of each volume; do not spam on unchanged
     * levels. A falling threshold re-arms the next escalation. */
    private static function notifyThresholds(): void
    {
        global $DB, $CFG_GLPI;
        $table = self::TABLE;
        $result = $DB->doQuery("SELECT h.*,c.entities_id,c.name AS computer_name,d.mountpoint,
            (SELECT p.free_mib FROM `$table` p WHERE p.disk_id=h.disk_id AND p.inventory_at<h.inventory_at
                ORDER BY p.inventory_at DESC LIMIT 1) AS previous_free,
            (SELECT p.total_mib FROM `$table` p WHERE p.disk_id=h.disk_id AND p.inventory_at<h.inventory_at
                ORDER BY p.inventory_at DESC LIMIT 1) AS previous_total
            FROM `$table` h JOIN glpi_computers c ON c.id=h.computer_id
            JOIN glpi_items_disks d ON d.id=h.disk_id AND d.items_id=c.id AND d.itemtype='Computer'
            WHERE h.alert_checked=0 AND c.is_deleted=0 AND c.is_template=0 AND d.is_deleted=0
                AND h.inventory_at=c.last_inventory_update AND h.inventory_at >= NOW()-INTERVAL 7 DAY
            ORDER BY h.id LIMIT 500");
        if (!$result) { throw new \RuntimeException('Disk notification query failed'); }
        $policy=DiskPolicy::load();
        while ($row = $DB->fetchAssoc($result)) {
            $id=(int)$row['id'];
            $level=DiskPolicy::excluded($row,$policy)?0:DiskPolicy::level($row,$policy);
            $previous=(int)$row['previous_total']>0 ? DiskPolicy::level(['total_mib'=>$row['previous_total'],'free_mib'=>$row['previous_free']],$policy):0;
            if ($level > $previous && !empty($CFG_GLPI['use_notifications'])) {
                $item=new self();
                $item->getFromResultSet($row);
                // GLPI routes the event using the computer's actual entity. No
                // recipients or active notification rules are created implicitly.
                if (!\NotificationEvent::raiseEvent('disk'.$level,$item,['entities_id'=>(int)$row['entities_id']])) {
                    continue;
                }
            }
            if (!$DB->doQuery("UPDATE `$table` SET alert_checked=1 WHERE id=$id")) {
                throw new \RuntimeException('Disk notification state update failed');
            }
        }
    }

    public static function isSystemCandidate(string $mount): bool
    {
        $mount = trim($mount);
        return $mount === '/' || strtoupper(rtrim($mount, "/\\")) === 'C:';
    }

    public static function percent(int $total, int $free): ?float
    {
        return $total > 0 && $free >= 0 && $free <= $total ? 100.0 * ($total - $free) / $total : null;
    }

    public static function level(float $used): int
    {
        return $used >= 95 ? 95 : ($used >= 90 ? 90 : ($used >= 85 ? 85 : 0));
    }

    /** Linear trend in free MiB/day, with at least three distinct inventory dates
     * and seven days of span; no forecast across a resize or stale data. */
    public static function forecast(array $points, int $now): ?int
    {
        if (count($points) < 3) {
            return null;
        }
        $first = strtotime($points[0]['inventory_at']);
        $last = $points[count($points)-1];
        $end = strtotime($last['inventory_at']);
        if ($first === false || $end === false || $end-$first < 7*86400
            || $now-$end > 7*86400 || $end > $now || (int)$last['free_mib'] <= 0) {
            return null;
        }
        $x = $y = $xx = $xy = 0.0;
        $n = count($points);
        foreach ($points as $p) {
            $at = strtotime($p['inventory_at']);
            if ($at === false || (int)$p['total_mib'] !== (int)$last['total_mib']) {
                return null;
            }
            $t = ($at-$first)/86400;
            $f = (float)$p['free_mib'];
            $x += $t; $y += $f; $xx += $t*$t; $xy += $t*$f;
        }
        $den = $n*$xx-$x*$x;
        if ($den <= 0) { return null; }
        $slope = ($n*$xy-$x*$y)/$den;
        if ($slope >= -0.01) { return null; }
        $days = (float)$last['free_mib'] / -$slope;
        return $days <= 365 ? $end + (int)ceil($days*86400) : null;
    }

    public static function current(int $computer = 0): array
    {
        global $DB;
        Access::requireRead();
        $where = $computer > 0 ? " AND c.id=" . $computer : '';
        $result = $DB->doQuery("SELECT d.id AS disk_id,c.id AS computer_id,c.name AS computer_name,
            c.entities_id,COALESCE(e.completename,'') AS entity_name,c.last_inventory_update,
            d.mountpoint,d.totalsize AS total_mib,d.freesize AS free_mib
            FROM glpi_items_disks d JOIN glpi_computers c ON c.id=d.items_id
            LEFT JOIN glpi_entities e ON e.id=c.entities_id
            WHERE d.itemtype='Computer' AND d.is_dynamic=1 AND d.is_deleted=0
                AND c.is_deleted=0 AND c.is_template=0 AND d.totalsize>0
                AND d.freesize BETWEEN 0 AND d.totalsize" . $where
            . " ORDER BY 1.0*d.freesize/d.totalsize,c.id,d.id");
        if (!$result) { throw new \RuntimeException('Disk list unavailable'); }
        $rows = [];
        while ($row = $DB->fetchAssoc($result)) { $rows[] = $row; }
        return $rows;
    }

    public static function history(int $computer, int $disk, int $days): array
    {
        global $DB;
        Access::requireRead();
        $days = in_array($days,[7,30,90,365],true) ? $days : 30;
        if ($computer <= 0 || $disk <= 0 || !$DB->tableExists(self::TABLE)) { return []; }
        $result = $DB->doQuery("SELECT h.inventory_at,h.total_mib,h.free_mib
            FROM `" . self::TABLE . "` h
            JOIN glpi_computers c ON c.id=h.computer_id
            JOIN glpi_items_disks d ON d.id=h.disk_id AND d.items_id=c.id AND d.itemtype='Computer'
            WHERE h.computer_id=$computer AND h.disk_id=$disk
            AND c.is_deleted=0 AND c.is_template=0 AND d.is_deleted=0
            AND h.inventory_at >= NOW() - INTERVAL $days DAY
            ORDER BY h.inventory_at");
        if (!$result) { throw new \RuntimeException('Disk history unavailable'); }
        $rows = [];
        while ($row = $DB->fetchAssoc($result)) { $rows[] = $row; }
        return $rows;
    }

    /** Last observed sample per volume and day, only from currently selected volumes.
     * Coverage changes with inventory availability. No forward fill or invented observations. */
    public static function daily(array $diskIds,int $days): array
    {
        global $DB;
        Access::requireRead();
        $ids=array_values(array_unique(array_filter(array_map('intval',$diskIds),static fn($id)=>$id>0)));
        if (!$ids || !$DB->tableExists(self::TABLE)) return [];
        $days=in_array($days,[7,30,90,365],true)?$days:30;
        $table=self::TABLE;
        $daily=[];
        foreach(array_chunk($ids,1000) as $batch){
            $idlist=implode(',',$batch);
            $result=$DB->doQuery("SELECT DATE(inventory_at) AS day,COUNT(*) AS volumes,SUM(total_mib) AS total_mib,SUM(free_mib) AS free_mib
                FROM (SELECT inventory_at,total_mib,free_mib,ROW_NUMBER() OVER(PARTITION BY disk_id,DATE(inventory_at) ORDER BY inventory_at DESC) AS rn
                FROM $table WHERE disk_id IN ($idlist) AND inventory_at>=CURRENT_DATE-INTERVAL $days DAY) daily
                WHERE rn=1 GROUP BY DATE(inventory_at) ORDER BY day");
            if(!$result) throw new \RuntimeException('Daily history unavailable');
            while($r=$DB->fetchAssoc($result)){
                $day=$r['day'];
                $daily[$day]??=['inventory_at'=>$day,'total_mib'=>0,'free_mib'=>0,'volumes'=>0];
                foreach(['total_mib','free_mib','volumes'] as $key) $daily[$day][$key]+=(int)$r[$key];
            }
        }
        ksort($daily);
        return array_values($daily);
    }

    public static function staleComputers(): array
    {
        global $DB;
        Access::requireRead();
        $result = $DB->doQuery("SELECT c.id,c.name,c.entities_id,c.last_inventory_update,COALESCE(e.completename,'') AS entity_name
            FROM glpi_computers c LEFT JOIN glpi_entities e ON e.id=c.entities_id
            WHERE c.is_deleted=0 AND c.is_template=0 AND
            (c.last_inventory_update IS NULL OR c.last_inventory_update < NOW() - INTERVAL 7 DAY)
            ORDER BY c.last_inventory_update,c.id");
        if (!$result) { throw new \RuntimeException('Inventory list unavailable'); }
        $rows = [];
        while ($row = $DB->fetchAssoc($result)) { $rows[] = $row; }
        return $rows;
    }
}
