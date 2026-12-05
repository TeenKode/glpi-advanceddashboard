<?php
namespace GlpiPlugin\Advanceddashboard;

/** Fixed column-level allowlist; never grant blanket SELECT on core tables. */
final class DirectPolicy
{
    public const COLUMNS = [
        'glpi_computers' => ['id', 'name', 'entities_id', 'locations_id', 'states_id', 'is_deleted', 'is_template', 'last_inventory_update'],
        'glpi_items_disks' => ['items_id', 'itemtype', 'mountpoint', 'totalsize', 'freesize', 'is_deleted'],
        'glpi_printers' => ['id', 'name', 'entities_id', 'locations_id', 'is_deleted', 'is_template'],
        'glpi_printerlogs' => ['items_id', 'itemtype', 'date', 'total_pages', 'bw_pages', 'color_pages', 'rv_pages', 'prints', 'copies', 'scanned'],
        'glpi_tickets' => ['id', 'status', 'date_creation', 'is_deleted'],
    ];

    public static function isDirect(array $tables): bool
    {
        return (bool) array_intersect($tables, array_keys(self::COLUMNS));
    }
}
