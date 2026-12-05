<?php
namespace GlpiPlugin\Advanceddashboard;

use RuntimeException;

/** Versioned portable definition. No credentials, SQL results or external IDs. */
final class PortableDashboard
{
    public const MAX_BYTES = 262144;
    public const MAX_CARDS = 20;

    private static function requireEdit(): void
    {
        if (!Access::edit()) {
            throw new RuntimeException(__('Access denied.', 'advanceddashboard'));
        }
    }

    private static function label(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '' || mb_strlen($value) > 200) {
            throw new RuntimeException(__('Invalid dashboard or card name.', 'advanceddashboard'));
        }
        return trim($value);
    }

    public static function decode(string $json): array
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw new RuntimeException(__('Dashboard definition is too large.', 'advanceddashboard'));
        }
        try {
            $data = json_decode($json, true, 24, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new RuntimeException(__('Invalid dashboard JSON.', 'advanceddashboard'));
        }
        if (!is_array($data) || ($data['format'] ?? null) !== 'advdash/1'
            || !is_array($data['cards'] ?? null) || !array_is_list($data['cards'])
            || count($data['cards']) > self::MAX_CARDS || !$data['cards']) {
            throw new RuntimeException(__('Invalid dashboard JSON.', 'advanceddashboard'));
        }
        $out = ['format' => 'advdash/1', 'name' => self::label($data['name'] ?? null), 'cards' => []];
        $types = Card::getWidgetTypes();
        foreach ($data['cards'] as $c) {
            if (!is_array($c) || !is_string($c['type'] ?? null) || !isset($types[$c['type']])) {
                throw new RuntimeException(__('Unknown widget type.', 'advanceddashboard'));
            }
            $type = $c['type'];
            $title = self::label($c['title'] ?? null);
            $sql = '';
            if ($types[$type]['kind'] !== 'text') {
                if (!is_string($c['sql'] ?? null)) {
                    throw new RuntimeException(__('Invalid dashboard JSON.', 'advanceddashboard'));
                }
                $sql = QueryRunner::sanitizeSql($c['sql']);
            }
            $opt = is_array($c['options'] ?? null) ? $c['options'] : [];
            // All fields are explicitly selected; IDs and flags are never imported.
            $out['cards'][] = ['type' => $type, 'title' => $title, 'sql' => $sql,
                'options' => json_decode(Card::encodeOptions($opt, $type), true, 16, JSON_THROW_ON_ERROR),
                'w' => max(1, min(Card::GRID_COLUMNS, (int) ($c['w'] ?? 6))),
                'h' => max(1, min(Card::GRID_MAX_ROWS, (int) ($c['h'] ?? 4))),
                'x' => max(0, min(Card::GRID_COLUMNS - 1, (int) ($c['x'] ?? 0))),
                'y' => max(-1, min(200, (int) ($c['y'] ?? -1)))];
        }
        return $out;
    }

    public static function export(int $id): string
    {
        self::requireEdit();
        $dashboard = new Dashboard();
        if (!$dashboard->getFromDB($id) || !$dashboard->can($id, READ)
            || (int) $dashboard->fields['is_deleted'] !== 0) {
            throw new RuntimeException(__('Access denied.', 'advanceddashboard'));
        }
        $out = ['format' => 'advdash/1', 'name' => $dashboard->fields['name'], 'cards' => []];
        foreach (Card::listForDashboard($id) as $row) {
            $sql = '';
            if ((int) $row['sources_id'] > 0) {
                $source = new Source();
                if (!$source->getFromDB((int) $row['sources_id']) || !$source->can($source->getID(), READ)
                    || (int) $source->fields['is_deleted'] !== 0) {
                    throw new RuntimeException(__('The data source is unavailable.', 'advanceddashboard'));
                }
                // Preserve visual queries as their generated SQL for portability.
                $sql = $source->getSql();
            }
            $out['cards'][] = ['type' => $row['widgettype'], 'title' => $row['title'], 'sql' => $sql,
                'options' => Card::decodeOptions($row['options']), 'w' => (int) $row['grid_w'],
                'h' => (int) $row['grid_h'], 'x' => (int) $row['grid_x'], 'y' => (int) $row['grid_y']];
        }
        $json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        self::decode($json);
        return $json;
    }

    public static function import(string $json): int
    {
        global $DB;
        self::requireEdit();
        $data = self::decode($json);
        // Ensure actual reporting grants are valid before creating reports.
        ReportingConnection::connection();
        $now = date('Y-m-d H:i:s');
        $DB->beginTransaction();
        try {
            $dashboard = new Dashboard();
            $id = (int) $dashboard->add(['name' => $data['name'], 'is_active' => 1, 'users_id' => (int) \Session::getLoginUserID()]);
            if (!$id) { throw new RuntimeException(__('Cannot import dashboard.', 'advanceddashboard')); }
            foreach ($data['cards'] as $c) {
                $sid = 0;
                if ($c['sql'] !== '') {
                    $source = new Source();
                    $sid = (int) $source->add(['name' => $c['title'], 'source_type' => 'sql',
                        'query' => $c['sql'], 'is_active' => 1, 'users_id' => (int) \Session::getLoginUserID()]);
                    if (!$sid) { throw new RuntimeException(__('Cannot import dashboard.', 'advanceddashboard')); }
                }
                $card = new Card();
                if (!$card->add(['dashboards_id' => $id, 'sources_id' => $sid, 'title' => $c['title'],
                    'widgettype' => $c['type'], 'opt' => $c['options'], 'grid_w' => $c['w'], 'grid_h' => $c['h'],
                    'grid_x' => min($c['x'], Card::GRID_COLUMNS - $c['w']), 'grid_y' => $c['y']])) {
                    throw new RuntimeException(__('Cannot import dashboard.', 'advanceddashboard'));
                }
            }
            $DB->commit();
            return $id;
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw new RuntimeException(__('Cannot import dashboard.', 'advanceddashboard'));
        }
    }
}
