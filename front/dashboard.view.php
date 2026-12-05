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

use GlpiPlugin\Advanceddashboard\Card;
use GlpiPlugin\Advanceddashboard\Dashboard;

global $CFG_GLPI;

if (!Dashboard::canView()) {
    throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
}

$ID = (int) ($_GET['id'] ?? 0);
$dashboard = new Dashboard();

if ($ID <= 0 || !$dashboard->getFromDB($ID)) {
    Html::redirect($CFG_GLPI['root_doc'] . '/plugins/advanceddashboard/front/dashboard.php');
}
if (!$dashboard->can($ID, READ)) {
    throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
}

$canedit = $dashboard->can($ID, UPDATE);
$cards   = Card::listForDashboard($ID);

Html::header(
    $dashboard->fields['name'],
    $_SERVER['PHP_SELF'],
    'tools',
    Dashboard::class
);

// Toolbar.
echo "<div class='d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2'>";
echo "<h2 class='mb-0'>" . htmlescape($dashboard->fields['name']) . "</h2>";
echo "<div class='d-flex flex-wrap gap-2'>";
if ($canedit) {
    echo "<a class='btn btn-sm btn-primary' href='"
        . $CFG_GLPI['root_doc'] . "/plugins/advanceddashboard/front/card.form.php?dashboards_id=" . $ID . "'>"
        . "<i class='ti ti-plus'></i> " . htmlescape(__('Add a card', 'advanceddashboard')) . "</a>";
    echo "<a class='btn btn-sm btn-secondary' href='"
        . $CFG_GLPI['root_doc'] . "/plugins/advanceddashboard/front/dashboard.form.php?id=" . $ID . "'>"
        . "<i class='ti ti-settings'></i> " . htmlescape(__('Edit')) . "</a>";
}
echo "<a class='btn btn-sm btn-ghost-secondary' href='"
    . $CFG_GLPI['root_doc'] . "/plugins/advanceddashboard/front/dashboard.php'>"
    . "<i class='ti ti-arrow-left'></i> " . htmlescape(__('Back')) . "</a>";
echo "</div></div>";

if (count($cards) === 0) {
    echo "<div class='alert alert-info'>"
        . htmlescape(__('No card yet on this dashboard.', 'advanceddashboard')) . "</div>";
}

// The grid. Items use the same markup as the core dashboards so the core
// dashboard stylesheet (loaded along the "dashboard" JS entry) styles them:
// its rules are all scoped under the ".dashboard" class.
echo "<div class='dashboard advdash-dashboard'>";
echo "<div class='grid-stack advdash-grid' id='advdash-grid'>";
foreach ($cards as $cid => $row) {
    $card = new Card();
    $card->getFromResultSet($row);
    $opts    = Card::decodeOptions($row['options'] ?? null);
    $refresh = (int) $opts['refresh'];

    // A failing card (bad data, widget error...) must not break the page.
    try {
        $card_html = $card->render();
    } catch (Throwable $e) {
        Glpi\Error\ErrorHandler::logCaughtException($e);
        $card_html = Card::errorCardHtml(__('Error rendering card!'));
    }

    $tools = '';
    if ($canedit) {
        $tools = "<a class='advdash-card-tool' title='" . htmlescape(__('Edit this card', 'advanceddashboard')) . "'"
            . " href='" . $CFG_GLPI['root_doc'] . "/plugins/advanceddashboard/front/card.form.php?id=" . (int) $cid . "'>"
            . "<i class='ti ti-edit'></i></a>";
    }

    $content = "<div class='advdash-card' data-card-id='" . (int) $cid . "' data-refresh='" . $refresh . "'>"
        . $tools . $card_html . "</div>";

    $position = (int) $row['grid_y'] >= 0
        ? sprintf("gs-x='%d' gs-y='%d'", (int) $row['grid_x'], (int) $row['grid_y'])
        : "gs-auto-position='true'";

    printf(
        "<div class='grid-stack-item' gs-id='%d' gs-w='%d' gs-h='%d' %s>"
        . "<div class='grid-stack-item-content'>%s</div></div>",
        (int) $cid,
        (int) $row['grid_w'],
        (int) $row['grid_h'],
        $position,
        $content
    );
}
echo "</div>"; // .grid-stack
echo "</div>"; // .dashboard

echo \GlpiPlugin\Advanceddashboard\Access::csrfField();
$js_config = [
    'ajaxUrl'      => $CFG_GLPI['root_doc'] . '/plugins/advanceddashboard/front/ajax.php',
    'dashboardsId' => $ID,
    'canMove'      => $canedit,
    'grid'         => Card::getGridConfig(),
];
echo "<script>window.ADVADVDASH = window.ADVADVDASH || {}; window.ADVADVDASH.view = "
    . json_encode($js_config) . ";</script>";

Html::footer();
