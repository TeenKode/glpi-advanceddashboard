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

use Glpi\Plugin\Hooks;
use GlpiPlugin\Advanceddashboard\Card;
use GlpiPlugin\Advanceddashboard\Dashboard;
use GlpiPlugin\Advanceddashboard\Profile;
use GlpiPlugin\Advanceddashboard\Source;

define('PLUGIN_ADVANCEDDASHBOARD_VERSION', '1.3.0');

// Minimal GLPI version, inclusive
define('PLUGIN_ADVANCEDDASHBOARD_MIN_GLPI', '12.0.0');
// Maximum GLPI version, exclusive
define('PLUGIN_ADVANCEDDASHBOARD_MAX_GLPI', '12.0.99');

/**
 * Init hooks of the plugin.
 *
 * @return void
 */
function plugin_init_advanceddashboard()
{
    global $PLUGIN_HOOKS, $CFG_GLPI;

    // Entry of the "Configuration" menu: the data sources (a technical
    // configuration managed by the plugin, like other plugins do). Entry of
    // the "Tools" menu: the dashboards themselves.
    $PLUGIN_HOOKS[Hooks::MENU_TOADD]['advanceddashboard'] = [
        'config' => Source::class,
        'tools'  => [Dashboard::class, \GlpiPlugin\Advanceddashboard\DiskMenu::class],
    ];

    // Rights of the plugin, editable in a tab of the profiles.
    Plugin::registerClass(Profile::class, ['addtabon' => \Profile::class]);

    Plugin::registerClass(\GlpiPlugin\Advanceddashboard\DiskTab::class, ['addtabon' => \Computer::class]);

    Plugin::registerClass(\GlpiPlugin\Advanceddashboard\DiskHistory::class, ['notificationtemplates_types' => true]);

    // Script and stylesheet of the plugin pages. They are served by
    // front/asset.php and not as static files: "/plugins/<key>/js/x.js" only
    // works when the web server hands the request to the GLPI router, which
    // is not the case with a server answering the .js/.css files itself. The
    // modification time in the URL refreshes the browser cache on update.
    if (plugin_advanceddashboard_is_plugin_page()) {
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['advanceddashboard'] = plugin_advanceddashboard_asset_url('advdash.js');
        $PLUGIN_HOOKS[Hooks::ADD_CSS]['advanceddashboard']        = plugin_advanceddashboard_asset_url('advdash.css');
    }

    else {
        // The native dashboard does not resize ECharts when a grid item changes.
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['advanceddashboard'] = plugin_advanceddashboard_asset_url('native-dashboards.js');
        $PLUGIN_HOOKS[Hooks::ADD_CSS]['advanceddashboard'] = plugin_advanceddashboard_asset_url('native-dashboards.css');
    }

    // Expose the data sources of the plugin to the NATIVE GLPI dashboards
    // (each source becomes a provider card in the widget picker).
    $PLUGIN_HOOKS[Hooks::DASHBOARD_CARDS]['advanceddashboard'] = 'plugin_advanceddashboard_dashboard_cards';

    // Load ECharts, gridstack and the dashboard stylesheet on the plugin pages
    // (same libraries and same mechanism as the native dashboards).
    // Html::header() lowercases the sector and the item before looking up this
    // array, so the keys MUST be lowercase. "gridstack" and "charts" are listed
    // explicitly because the core drops "dashboard" for the users without any
    // right on the native dashboards.
    $libs = ['dashboard', 'gridstack', 'charts'];
    $CFG_GLPI['javascript']['tools'][strtolower(Dashboard::class)] = $libs;
    $CFG_GLPI['javascript']['tools'][strtolower(\GlpiPlugin\Advanceddashboard\DiskMenu::class)] = $libs;
    $CFG_GLPI['javascript']['tools'][strtolower(Card::class)]      = $libs;
    $CFG_GLPI['javascript']['config'][strtolower(Source::class)]   = $libs;
}

/**
 * Is the current request a page of the plugin? Its assets are only needed
 * there (the native dashboards use the core styles and scripts only).
 *
 * @return bool
 */
function plugin_advanceddashboard_is_plugin_page(): bool
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');

    return str_contains($uri, '/plugins/advanceddashboard/')
        || str_contains($uri, 'GlpiPlugin%5CAdvanceddashboard')
        || str_contains($uri, 'GlpiPlugin\\Advanceddashboard');
}

/**
 * Plugin-relative URL of a static file served by front/asset.php, versioned
 * with the modification time of the file.
 *
 * @param string $file "advdash.js" or "advdash.css".
 *
 * @return string
 */
function plugin_advanceddashboard_asset_url(string $file): string
{
    $dir  = str_ends_with($file, '.css') ? 'css' : 'js';
    $path = __DIR__ . '/public/' . $dir . '/' . $file;

    return 'front/asset.php?file=' . rawurlencode($file) . '&m=' . (is_file($path) ? filemtime($path) : 0);
}

/**
 * Get the name and the version of the plugin.
 *
 * @return array
 */
function plugin_version_advanceddashboard()
{
    return [
        'name'         => __('Advanced Dashboards', 'advanceddashboard'),
        'version'      => PLUGIN_ADVANCEDDASHBOARD_VERSION,
        'author'       => 'Loonaire',
        'license'      => 'GPLv2+',
        'homepage'     => 'https://github.com/TeenKode/glpi-advanceddashboard',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_ADVANCEDDASHBOARD_MIN_GLPI,
                'max' => PLUGIN_ADVANCEDDASHBOARD_MAX_GLPI,
            ],
            'php' => [
                'min' => '8.3',
            ],
        ],
    ];
}

/**
 * Check pre-requisites before install.
 *
 * @return bool
 */
function plugin_advanceddashboard_check_prerequisites()
{
    return true;
}

/**
 * Check configuration process.
 *
 * @param bool $verbose Whether to display message on failure. Defaults to false
 *
 * @return bool
 */
function plugin_advanceddashboard_check_config($verbose = false)
{
    return true;
}
