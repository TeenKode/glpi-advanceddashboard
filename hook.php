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

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

use GlpiPlugin\Advanceddashboard\Card;
use GlpiPlugin\Advanceddashboard\Dashboard;
use GlpiPlugin\Advanceddashboard\Source;
use GlpiPlugin\Advanceddashboard\SourceProvider;

/**
 * Plugin install process.
 *
 * @return bool
 */
function plugin_advanceddashboard_install()
{
    global $DB;

    $default_charset   = DBConnection::getDefaultCharset();
    $default_collation = DBConnection::getDefaultCollation();
    $default_key_sign  = DBConnection::getDefaultPrimaryKeySignOption();

    if (!$DB->tableExists(Dashboard::getTable())) {
        $DB->doQuery("CREATE TABLE `" . Dashboard::getTable() . "` (
            `id` int {$default_key_sign} NOT NULL AUTO_INCREMENT,
            `name` varchar(255) DEFAULT NULL,
            `comment` text,
            `is_active` tinyint NOT NULL DEFAULT 1,
            `is_deleted` tinyint NOT NULL DEFAULT 0,
            `users_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `date_mod` datetime DEFAULT NULL,
            `date_creation` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `is_active` (`is_active`),
            KEY `is_deleted` (`is_deleted`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;");
    }

    if (!$DB->tableExists(Source::getTable())) {
        $DB->doQuery("CREATE TABLE `" . Source::getTable() . "` (
            `id` int {$default_key_sign} NOT NULL AUTO_INCREMENT,
            `name` varchar(255) DEFAULT NULL,
            `comment` text,
            `source_type` varchar(16) NOT NULL DEFAULT 'sql',
            `query` mediumtext,
            `visual_config` text,
            `is_active` tinyint NOT NULL DEFAULT 1,
            `is_deleted` tinyint NOT NULL DEFAULT 0,
            `users_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `date_mod` datetime DEFAULT NULL,
            `date_creation` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `source_type` (`source_type`),
            KEY `is_active` (`is_active`),
            KEY `is_deleted` (`is_deleted`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;");
    }

    if (!$DB->tableExists(Card::getTable())) {
        $DB->doQuery("CREATE TABLE `" . Card::getTable() . "` (
            `id` int {$default_key_sign} NOT NULL AUTO_INCREMENT,
            `dashboards_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `sources_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `widgettype` varchar(32) NOT NULL DEFAULT 'multiline',
            `title` varchar(255) DEFAULT NULL,
            `options` text,
            `grid_x` int NOT NULL DEFAULT 0,
            `grid_y` int NOT NULL DEFAULT -1,
            `grid_w` int NOT NULL DEFAULT 4,
            `grid_h` int NOT NULL DEFAULT 3,
            `is_deleted` tinyint NOT NULL DEFAULT 0,
            `date_mod` datetime DEFAULT NULL,
            `date_creation` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `dashboards_id` (`dashboards_id`),
            KEY `sources_id` (`sources_id`),
            KEY `is_deleted` (`is_deleted`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;");
    }

    // Custom profile right for the plugin, granted by default to the profiles
    // allowed to update the GLPI configuration. addRight() first: it inserts
    // the rows with the proper value, while addProfileRights() would create
    // them with a zero right that addRight() would then never update.
    $migration = new Migration(PLUGIN_ADVANCEDDASHBOARD_VERSION);
    $migration->addRight(
        Dashboard::$rightname,
        ALLSTANDARDRIGHT,
        ['config' => UPDATE]
    );
    if (countElementsInTable('glpi_profilerights', ['name' => Dashboard::$rightname]) === 0) {
        ProfileRight::addProfileRights([Dashboard::$rightname]);
    }

    // Demo content, only when the plugin has no data source yet. Inserted
    // with raw SQL: the freshly added profile rights are not yet loaded in
    // the current session, so CommonDBTM::add() would be refused.
    if (countElementsInTable(Source::getTable()) === 0) {
        plugin_advanceddashboard_create_demo_content();
    }

    // Load the new right in the session of the current user, so the menu
    // entries are available right after the activation (no logout needed).
    if (isset($_SESSION['glpiactiveprofile']['id'])) {
        Session::reloadCurrentProfile();
        unset($_SESSION['glpimenu']);
    }

    return true;
}

/**
 * Create a demo dashboard with two visual sources and their cards.
 *
 * @return void
 */
function plugin_advanceddashboard_create_demo_content()
{
    global $DB;

    $now = date('Y-m-d H:i:s');

    $refused_status = array_unique(array_merge(
        \Ticket::getSolvedStatusArray(),
        \Ticket::getClosedStatusArray()
    ));

    // Note: DBmysql::insert() returns true, not the new id: insertId() is
    // required to link the demo cards to the right sources/dashboard.
    $DB->insert(Source::getTable(), [
        'name'          => __('Tickets by status', 'advanceddashboard'),
        'comment'       => __('Demo source built with the visual editor', 'advanceddashboard'),
        'source_type'   => Source::TYPE_VISUAL,
        'visual_config' => json_encode([
            'table'   => 'glpi_tickets',
            'columns' => [
                ['col' => 'status', 'fn' => '', 'fmt' => ''],
                ['col' => 'id', 'fn' => 'COUNT', 'fmt' => ''],
            ],
            'where'   => [
                ['col' => 'is_deleted', 'op' => '=', 'val' => '0'],
                ['col' => 'status', 'op' => 'NOT IN', 'val' => implode(',', $refused_status)],
            ],
            'order'   => [['col' => 'COUNT_id', 'dir' => 'DESC']],
            'limit'   => 30,
        ], JSON_UNESCAPED_UNICODE),
        'date_mod'      => $now,
        'date_creation' => $now,
    ]);
    $id_status = (int) $DB->insertId();

    $DB->insert(Source::getTable(), [
        'name'          => __('Created tickets per day (last 30 days)', 'advanceddashboard'),
        'comment'       => __('Demo source with a date grouping (time series)', 'advanceddashboard'),
        'source_type'   => Source::TYPE_VISUAL,
        'visual_config' => json_encode([
            'table'   => 'glpi_tickets',
            'columns' => [
                ['col' => 'date_creation', 'fn' => '', 'fmt' => 'day'],
                ['col' => 'id', 'fn' => 'COUNT', 'fmt' => ''],
            ],
            'where'   => [
                ['col' => 'is_deleted', 'op' => '=', 'val' => '0'],
                ['col' => 'date_creation', 'op' => '>=', 'val' => '__last30days__'],
            ],
            'order'   => [['col' => 'date_creation_day', 'dir' => 'ASC']],
            'limit'   => 100,
        ], JSON_UNESCAPED_UNICODE),
        'date_mod'      => $now,
        'date_creation' => $now,
    ]);
    $id_dates = (int) $DB->insertId();

    $DB->insert(Dashboard::getTable(), [
        'name'          => __('Example — Advanced Dashboards', 'advanceddashboard'),
        'comment'       => __('Demo dashboard created at the plugin installation', 'advanceddashboard'),
        'date_mod'      => $now,
        'date_creation' => $now,
    ]);
    $id_dash = (int) $DB->insertId();

    $cards = [
        [$id_status, 'hbar', 0, 0, 6, 4, json_encode(['legend' => 0])],
        [$id_status, 'donut', 6, 0, 6, 4, null],
        [$id_dates, 'multiarea', 0, 4, 12, 5, null],
    ];
    foreach ($cards as [$sources_id, $widgettype, $x, $y, $w, $h, $options]) {
        $DB->insert(Card::getTable(), [
            'dashboards_id' => $id_dash,
            'sources_id'    => $sources_id,
            'widgettype'    => $widgettype,
            'title'         => $widgettype === 'multiarea'
                ? __('Created tickets per day (last 30 days)', 'advanceddashboard')
                : __('Tickets by status', 'advanceddashboard'),
            'options'       => $options,
            'grid_x'        => $x,
            'grid_y'        => $y,
            'grid_w'        => $w,
            'grid_h'        => $h,
            'date_mod'      => $now,
            'date_creation' => $now,
        ]);
    }
}

/**
 * Plugin uninstall process.
 *
 * @return bool
 */
function plugin_advanceddashboard_uninstall()
{
    global $DB;

    foreach ([Card::getTable(), Source::getTable(), Dashboard::getTable()] as $table) {
        if ($DB->tableExists($table)) {
            $DB->doQuery('DROP TABLE `' . $table . '`');
        }
    }

    ProfileRight::deleteProfileRights([Dashboard::$rightname]);

    return true;
}

/**
 * Hook DASHBOARD_CARDS: expose the data sources of the plugin as provider
 * cards available in the native GLPI dashboards (assets/helpdesk dashboards,
 * or any dashboard using the native grid).
 *
 * Plugin::doHookFunction() chains the plugins: each hook function receives
 * the cards returned by the previous plugins and MUST return them along its
 * own cards, otherwise the cards of the other plugins are lost.
 *
 * Constraints of Glpi\Dashboard\Grid::getCardHtml():
 *  - 'provider' must be a "Class::method" STRING (it is explode()'d on "::");
 *  - 'widgettype' must list KEYS of Glpi\Dashboard\Widget::getAllTypes()
 *    ('bar', 'lines', 'halfdonut'...), not the names of the Widget methods.
 *
 * @param mixed $parm Cards accumulated by the previous plugins.
 *
 * @return array
 */
function plugin_advanceddashboard_dashboard_cards($parm = null)
{
    global $DB;

    $cards = is_array($parm) ? $parm : [];
    if (!\GlpiPlugin\Advanceddashboard\Access::read()) {
        return $cards;
    }

    // The hook is called several times per request by the core.
    static $own_cards = null;
    if ($own_cards === null) {
        $own_cards = [];

        if (!$DB->tableExists(Source::getTable())) {
            return $cards;
        }

        $group    = __('Advanced dashboards', 'advanceddashboard');
        $provider = SourceProvider::class . '::provide';

        $iterator = $DB->request([
            'SELECT' => ['id', 'name'],
            'FROM'   => Source::getTable(),
            'WHERE'  => [
                'is_active'  => 1,
                'is_deleted' => 0,
            ],
            'ORDER'  => 'name',
        ]);
        foreach ($iterator as $row) {
            $own_cards['advdash_source_' . $row['id']] = [
                'label'      => $row['name'],
                'group'      => $group,
                'widgettype' => [
                    'bigNumber', 'multipleNumber', 'summaryNumbers',
                    'pie', 'donut', 'halfpie', 'halfdonut',
                    'bar', 'hbar', 'line', 'area',
                ],
                'provider'   => $provider,
                'args'       => ['source_id' => (int) $row['id'], 'mode' => 'flat'],
                'cache'      => false,
            ];
            $own_cards['advdash_source_series_' . $row['id']] = [
                'label'      => sprintf(
                    __('%1$s (multi series)', 'advanceddashboard'),
                    $row['name']
                ),
                'group'      => $group,
                'widgettype' => [
                    'bars', 'hBars', 'stackedbars', 'stackedHBars',
                    'lines', 'areas',
                ],
                'provider'   => $provider,
                'args'       => ['source_id' => (int) $row['id'], 'mode' => 'series'],
                'cache'      => false,
            ];
        }
    }

    return array_merge($cards, $own_cards);
}
