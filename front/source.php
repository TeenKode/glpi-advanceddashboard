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

use GlpiPlugin\Advanceddashboard\Source;


if (!Source::canView()) {
    throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
}

Html::header(
    Source::getTypeName(Session::getPluralNumber()),
    $_SERVER['PHP_SELF'],
    'config',
    Source::class
);

if (Source::canCreate()) {
    echo "<div class='text-end mb-2'>"
        . "<a class='btn btn-sm btn-primary' href='source.form.php'>"
        . "<i class='ti ti-plus'></i> " . htmlescape(_x('button', 'Add')) . "</a></div>";
}

if (\GlpiPlugin\Advanceddashboard\Access::edit()) {
    echo '<div class="mb-3"><a class="btn btn-outline-primary" href="manage.php">'
        . htmlescape(__('Dashboard setup', 'advanceddashboard')) . '</a></div>';
}

Search::show(Source::class);

Html::footer();
