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

use CommonDBTM;
use Dropdown;
use Html;
use Log;
use Session;

/**
 * A dashboard: a named collection of cards displayed in an editable grid.
 */
class Dashboard extends CommonDBTM
{
    /**
     * Name of the table for this class
     * @var string
     */
    public static string $rightname = 'plugin_advanceddashboard';

    public static function getTypeName($nb = 0)
    {
        return _n('Advanced dashboard', 'Advanced dashboards', $nb, 'advanceddashboard');
    }

    public static function getSectorizedDetails(): array
    {
        return ['tools', self::class];
    }

    public static function getIcon(): string
    {
        return 'ti ti-chart-line';
    }

    public static function canView(): bool
    {
        return Access::read();
    }

    public static function canUpdate(): bool
    {
        return Access::edit();
    }

    public static function canCreate(): bool
    {
        return static::canUpdate();
    }

    public static function canPurge(): bool
    {
        return static::canUpdate();
    }

    public static function canDelete(): bool
    {
        return static::canUpdate();
    }

    public function post_getEmpty()
    {
        $this->fields['is_active'] = 1;
    }

    /**
     * URL of the grid display page of a dashboard.
     *
     * @param int $ID
     *
     * @return string
     */
    public static function getViewURL(int $ID): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/advanceddashboard/front/dashboard.view.php?id=' . $ID;
    }

    /**
     * All the active dashboards, id => name (for the dropdowns).
     *
     * @return array<int, string>
     */
    public static function getList(): array
    {
        global $DB;

        if (!static::canView()) {
            return [];
        }
        if (!$DB->tableExists(static::getTable())) {
            return [];
        }

        $list = [];
        $iterator = $DB->request([
            'SELECT' => ['id', 'name'],
            'FROM'   => static::getTable(),
            'WHERE'  => [
                'is_active'  => 1,
                'is_deleted' => 0,
            ],
            'ORDER'  => 'name',
        ]);
        foreach ($iterator as $row) {
            $list[$row['id']] = $row['name'];
        }

        return $list;
    }

    public function rawSearchOptions()
    {
        $tab = [];

        $tab[] = [
            'id'    => 'common',
            'table' => static::getTable(),
            'field' => 'completename',
            'name'  => static::getTypeName(1),
        ];

        $tab[] = [
            'id'                 => '1',
            'table'              => static::getTable(),
            'field'              => 'name',
            'name'               => __('Name'),
            'datatype'           => 'itemlink',
            'massiveaction'      => false,
        ];

        $tab[] = [
            'id'                 => '2',
            'table'              => static::getTable(),
            'field'              => 'comment',
            'name'               => __('Comments'),
            'datatype'           => 'text',
        ];

        $tab[] = [
            'id'                 => '3',
            'table'              => static::getTable(),
            'field'              => 'is_active',
            'name'               => __('Active'),
            'datatype'           => 'bool',
            'condition'          => 1,
        ];

        $tab[] = [
            'id'                 => '4',
            'table'              => static::getTable(),
            'field'              => 'date_mod',
            'name'               => __('Last update'),
            'datatype'           => 'datetime',
            'width'              => 10,
            'massiveaction'      => false,
        ];

        $tab[] = [
            'id'                 => '5',
            'table'              => static::getTable(),
            'field'              => 'date_creation',
            'name'               => __('Creation date'),
            'datatype'           => 'datetime',
            'width'              => 10,
            'massiveaction'      => false,
        ];

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        switch ($field) {
            case 'is_active':
                return $values[$field] ? __('Yes') : __('No');
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);
        $this->addStandardTab(Card::class, $ong, $options);
        $this->addStandardTab(Log::class, $ong, $options);

        return $ong;
    }

    public function prepareInputForAdd($input)
    {
        if (($input = $this->sanitizeInput($input)) === false) {
            return false;
        }

        $input['date_creation'] = date('Y-m-d H:i:s');
        $input['date_mod']      = $input['date_creation'];

        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        if (($input = $this->sanitizeInput($input)) === false) {
            return false;
        }

        $input['date_mod'] = date('Y-m-d H:i:s');

        return $input;
    }

    /**
     * Check and clean the posted values.
     *
     * @param array $input
     *
     * @return array|false
     */
    private function sanitizeInput($input)
    {
        if (isset($input['name'])) {
            $input['name'] = trim($input['name']);
            if ($input['name'] === '') {
                Session::addMessageAfterRedirect(
                    __('The name of the dashboard is required.', 'advanceddashboard'),
                    false,
                    ERROR
                );
                return false;
            }
        } else if (!isset($this->fields['name']) || trim((string) $this->fields['name']) === '') {
            Session::addMessageAfterRedirect(
                __('The name of the dashboard is required.', 'advanceddashboard'),
                false,
                ERROR
            );
            return false;
        }

        if (isset($input['is_active'])) {
            $input['is_active'] = (int) $input['is_active'] ? 1 : 0;
        }
        if (isset($input['comment'])) {
            $input['comment'] = trim($input['comment']);
        }

        return $input;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);

        $canedit = $this->can($ID > 0 ? $ID : -1, $ID > 0 ? UPDATE : CREATE);
        if (!$canedit && !$this->canView()) {
            return false;
        }

        $name    = htmlescape($this->fields['name'] ?? '');
        $comment = htmlescape($this->fields['comment'] ?? '');
        $active  = (int) ($this->fields['is_active'] ?? 1);

        echo "<form name='form_advdash_dashboard' method='post' action='" . static::getFormURL() . "'>";

        echo "<div class='card mb-2'>";
        echo "<div class='card-header d-flex justify-content-between align-items-center'>";
        echo "<span class='fw-bold'>" . htmlescape(
            $ID > 0 ? sprintf(__('Dashboard %s'), $this->fields['name']) : __('Add a dashboard', 'advanceddashboard')
        ) . "</span>";
        if ($ID > 0) {
            echo "<a class='btn btn-sm btn-outline-primary' href='" . static::getViewURL($ID) . "'>"
                . "<i class='ti ti-dashboard'></i> " . htmlescape(__('Visualize', 'advanceddashboard')) . "</a>";
        }
        echo "</div>";

        echo "<div class='card-body'>";

        echo "<div class='form-field row col-12 mb-2'>"
            . "<label class='col-form-label col-xxl-3 text-xxl-end'>" . htmlescape(__('Name')) . "</label>"
            . "<div class='col-xxl-9 field-container'>"
            . "<input type='text' name='name' class='form-control' required='required' value='" . $name . "'"
            . ($canedit ? '' : ' readonly') . "></div></div>";

        echo "<div class='form-field row col-12 mb-2'>"
            . "<label class='col-form-label col-xxl-3 text-xxl-end'>" . htmlescape(__('Comments')) . "</label>"
            . "<div class='col-xxl-9 field-container'>"
            . "<textarea name='comment' class='form-control' rows='2'" . ($canedit ? '' : ' readonly') . ">"
            . $comment . "</textarea></div></div>";

        echo "<div class='form-field row col-12 mb-2'>"
            . "<label class='col-form-label col-xxl-3 text-xxl-end'>" . htmlescape(__('Active')) . "</label>"
            . "<div class='col-xxl-9 field-container'>";
        if ($canedit) {
            Dropdown::showYesNo('is_active', $active);
        } else {
            echo $active ? __('Yes') : __('No');
        }
        echo "</div></div>";

        echo "</div>"; // card-body

        FormButtons::render($this, (int) $ID, $canedit);
        echo "</div>"; // card

        echo "<input type='hidden' name='id' value='" . (int) $ID . "'>";
        Html::closeForm();

        return true;
    }
}
