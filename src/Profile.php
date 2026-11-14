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

namespace GlpiPlugin\Advanceddashboard;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

use CommonGLPI;
use Html;
use Session;

/**
 * "Advanced Dashboards" tab on the profiles: lets the administrators grant the
 * right of the plugin (shared by the dashboards, the cards and the sources).
 *
 * This class only provides the tab: it extends CommonGLPI (no table). A
 * subclass of \Profile inside the plugin namespace would be mapped to a
 * non-existing "glpi_plugin_advanceddashboard_profiles" table.
 */
class Profile extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return __('Advanced Dashboards', 'advanceddashboard');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (
            $item instanceof \Profile
            && $item->getID() > 0
            && $item->getField('interface') !== 'helpdesk'
        ) {
            return self::createTabEntry(self::getTypeName(), 0, null, Dashboard::getIcon());
        }

        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof \Profile) {
            self::showFormRights((int) $item->getID());
        }

        return true;
    }

    /**
     * Rights matrix of the plugin for a profile.
     *
     * @param int $profiles_id
     *
     * @return void
     */
    public static function showFormRights(int $profiles_id): void
    {
        $profile = new \Profile();
        if (!$profile->getFromDB($profiles_id) || !$profile->can($profiles_id, READ)) {
            return;
        }

        $can_edit = Session::haveRight(\Profile::$rightname, UPDATE);

        echo "<div class='spaced'>";
        if ($can_edit) {
            // Posted to the core profile form, which saves the rights matrix.
            echo "<form method='post' action='" . htmlescape(\Profile::getFormURL()) . "'>";
        }

        $profile->displayRightsChoiceMatrix(
            [
                [
                    'itemtype' => Dashboard::class,
                    'label'    => self::getTypeName(),
                    'field'    => Dashboard::$rightname,
                    // Creation, deletion and purge are granted by "Update".
                    'rights'   => [
                        READ   => __('Read'),
                        UPDATE => __('Update'),
                    ],
                ],
            ],
            [
                'canedit' => $can_edit,
                'title'   => self::getTypeName(),
            ]
        );

        if ($can_edit) {
            echo "<div class='text-center mt-2'>";
            echo Html::hidden('id', ['value' => $profiles_id]);
            echo Html::submit(_x('button', 'Save'), ['name' => 'update', 'class' => 'btn btn-primary']);
            echo "</div>";
            Html::closeForm();
        }
        echo "</div>";
    }
}
