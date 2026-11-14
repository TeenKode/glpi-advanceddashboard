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

if (!Card::canView()) {
    throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
}

$card = new Card();
$dashboard = new Dashboard();

if (
    isset($_POST['add'])
    || isset($_POST['update'])
    || isset($_POST['purge'])
    || isset($_POST['delete'])
    || isset($_POST['restore'])
) {
    $dashboards_id = (int) ($_POST['dashboards_id'] ?? 0);
    if ((int) ($_POST['id'] ?? 0) > 0 && $card->getFromDB((int) $_POST['id'])) {
        $dashboards_id = (int) $card->fields['dashboards_id'];
    }

    if (isset($_POST['add'])) {
        if (!Card::canCreate()) {
            throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
        }
        unset($_POST['id']);
        if (!$card->add($_POST)) {
            // Stay on the form to fix the input (the error is displayed).
            Html::back();
        }
    } else if (isset($_POST['update'])) {
        $ID = (int) ($_POST['id'] ?? 0);
        if (!$card->can($ID, UPDATE)) {
            throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
        }
        if (!$card->update($_POST)) {
            Html::back();
        }
        // The card may have been moved to another dashboard.
        $dashboards_id = (int) $card->fields['dashboards_id'];
    } else if (isset($_POST['purge'])) {
        $ID = (int) ($_POST['id'] ?? 0);
        if (!$card->can($ID, PURGE)) {
            throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
        }
        $card->delete(['id' => $ID], true);
    } else if (isset($_POST['delete'])) {
        $ID = (int) ($_POST['id'] ?? 0);
        if (!$card->can($ID, DELETE)) {
            throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
        }
        $card->delete($_POST);
    } else if (isset($_POST['restore'])) {
        $ID = (int) ($_POST['id'] ?? 0);
        if (!$card->can($ID, DELETE)) {
            throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
        }
        $card->restore(['id' => $ID]);
    }

    // Back to the grid of the dashboard, where the card is displayed.
    if ($dashboards_id > 0 && $dashboard->getFromDB($dashboards_id)) {
        Html::redirect(Dashboard::getViewURL($dashboards_id));
    }
    Html::redirect(Dashboard::getSearchURL());
}

Html::header(
    Card::getTypeName(1),
    $_SERVER['PHP_SELF'],
    'tools',
    Card::class
);

$card->display($_GET);

Html::footer();
