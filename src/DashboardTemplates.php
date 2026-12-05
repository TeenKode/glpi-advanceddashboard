<?php
namespace GlpiPlugin\Advanceddashboard;

final class DashboardTemplates
{
    public static function catalog(): array
    {
        $t = fn(string $s) => __($s, 'advanceddashboard');
        $card = static fn($title, $type, $sql, $w = 6, $h = 4) =>
            ['title'=>$title,'type'=>$type,'sql'=>$sql,'w'=>$w,'h'=>$h,'y'=>-1];
        $c = "UPPER(REPLACE(REPLACE(TRIM(mountpoint),CHAR(92),''),'/',''))='C:'";
        return [
            'disks' => ['name'=>$t('Disk space (C: heuristic)'), 'views'=>['glpi_report_disks'], 'cards'=>[
                $card($t('Computers with less than 10% free'), 'bignumber', "SELECT COUNT(DISTINCT computer_id) AS computers FROM glpi_report_disks WHERE $c AND free_pct < 10"),
                $card($t('Disk space distribution'), 'donut', "SELECT CASE WHEN free_pct < 5 THEN '0-5%' WHEN free_pct < 10 THEN '5-10%' WHEN free_pct < 20 THEN '10-20%' ELSE '20%+' END AS status, COUNT(*) AS volumes FROM glpi_report_disks WHERE $c GROUP BY status"),
                $card($t('Disks with less than 10 GiB free'), 'table', "SELECT computer_name,ROUND(free_mib/1024,2) AS free_gib,free_pct,last_inventory_update FROM glpi_report_disks WHERE $c AND free_mib < 10240 ORDER BY free_mib",12,6),
            ]],
            'computers' => ['name'=>$t('Computer inventory'), 'views'=>['glpi_report_computers'], 'cards'=>[
                $card($t('Computers'), 'bignumber', 'SELECT COUNT(*) AS computers FROM glpi_report_computers'),
                $card($t('Computers by organization'), 'bar', 'SELECT CAST(entities_id AS CHAR) AS entity,COUNT(*) AS computers FROM glpi_report_computers GROUP BY entities_id'),
                $card($t('Computers') . ' — ' . __('Status'), 'bar', 'SELECT CAST(states_id AS CHAR) AS status,COUNT(*) AS computers FROM glpi_report_computers GROUP BY states_id',12,4),
            ]],
            'inventory' => ['name'=>$t('Inventory freshness'), 'views'=>['glpi_report_computers'], 'cards'=>[
                $card($t('No inventory in seven days'), 'bignumber', 'SELECT COUNT(*) AS computers FROM glpi_report_computers WHERE last_inventory_update IS NULL OR last_inventory_update < NOW() - INTERVAL 7 DAY'),
                $card($t('Stale computer inventory'), 'table', 'SELECT name,last_inventory_update FROM glpi_report_computers WHERE last_inventory_update IS NULL OR last_inventory_update < NOW() - INTERVAL 7 DAY ORDER BY last_inventory_update',12,6),
            ]],
            'printers' => ['name'=>$t('Printer counters'), 'views'=>['glpi_report_printer_counters'], 'cards'=>[
                $card($t('Observed page counter increase (30 days)'), 'bar', "WITH readings AS (SELECT printer_id,printer_name,observation_date,total_pages,LAG(total_pages) OVER (PARTITION BY printer_id ORDER BY observation_date) AS previous_pages FROM glpi_report_printer_counters) SELECT CONCAT(printer_name,' (',printer_id,')') AS printer,SUM(total_pages-previous_pages) AS observed_pages FROM readings WHERE observation_date >= CURRENT_DATE - INTERVAL 30 DAY AND previous_pages IS NOT NULL AND total_pages >= previous_pages GROUP BY printer_id,printer_name ORDER BY observed_pages DESC",12,5),
            ]],
            'tickets' => ['name'=>$t('Ticket statistics'), 'views'=>['glpi_report_tickets'], 'cards'=>[
                $card($t('Tickets by status'), 'donut', 'SELECT CAST(status AS CHAR) AS status,COUNT(*) AS tickets FROM glpi_report_tickets GROUP BY status'),
                $card($t('Created tickets per day (last 30 days)'), 'line', 'SELECT DATE(date_creation) AS day,COUNT(*) AS tickets FROM glpi_report_tickets WHERE date_creation >= CURRENT_DATE - INTERVAL 30 DAY GROUP BY DATE(date_creation) ORDER BY day',12,5),
            ]],
        ];
    }

    public static function create(string $key): int
    {
        if (!Access::edit()) { throw new \RuntimeException(__('Access denied.', 'advanceddashboard')); }
        $template = self::catalog()[$key] ?? null;
        if ($template === null || array_diff($template['views'], ReportingConnection::tables())) {
            throw new \RuntimeException(__('Required reporting views are unavailable.', 'advanceddashboard'));
        }
        // Test every built-in query against the actual schema before import.
        foreach ($template['cards'] as $card) { QueryRunner::run($card['sql'], 1, 3000); }
        return PortableDashboard::import(json_encode(['format'=>'advdash/1','name'=>$template['name'],'cards'=>$template['cards']],JSON_THROW_ON_ERROR));
    }
}
