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

use GlpiPlugin\Advanceddashboard\Dashboard;

if (!Dashboard::canView()) {
    throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
}

$dashboard = new Dashboard();

// Note: getFormURL() takes a "$full" boolean, not parameters:
// getFormURLWithID() must be used to come back on the edited item.
if (isset($_POST['add'])) {
    if (!Dashboard::canCreate()) {
        throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    }
    unset($_POST['id']);
    if ($ID = $dashboard->add($_POST)) {
        Html::redirect(Dashboard::getFormURLWithID($ID));
    }
    Html::back();
} else if (isset($_POST['update'])) {
    $ID = (int) ($_POST['id'] ?? 0);
    if (!$dashboard->can($ID, UPDATE)) {
        throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    }
    $dashboard->update($_POST);
    Html::redirect(Dashboard::getFormURLWithID($ID));
} else if (isset($_POST['purge'])) {
    $ID = (int) ($_POST['id'] ?? 0);
    if (!$dashboard->can($ID, PURGE)) {
        throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    }
    $dashboard->delete(['id' => $ID], true);
    Html::redirect(Dashboard::getSearchURL());
} else if (isset($_POST['delete'])) {
    $ID = (int) ($_POST['id'] ?? 0);
    if (!$dashboard->can($ID, DELETE)) {
        throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    }
    $dashboard->delete(['id' => $ID]);
    Html::redirect(Dashboard::getSearchURL());
} else if (isset($_POST['restore'])) {
    $ID = (int) ($_POST['id'] ?? 0);
    if (!$dashboard->can($ID, DELETE)) {
        throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    }
    $dashboard->restore(['id' => $ID]);
    Html::redirect(Dashboard::getFormURLWithID($ID));
}

Html::header(
    Dashboard::getTypeName(1),
    $_SERVER['PHP_SELF'],
    'tools',
    Dashboard::class
);

$dashboard->display($_GET);

Html::footer();
