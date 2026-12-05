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

use Session;

/**
 * Provider used by the native GLPI dashboards: each data source of the plugin
 * is exposed as a card (Hooks::DASHBOARD_CARDS) whose data is delivered by
 * this class, in the format expected by the core widgets.
 */
class SourceProvider
{
    /**
     * Called by Glpi\Dashboard\Grid::getCardHtml() through the card
     * registered by plugin_advanceddashboard_dashboard_cards().
     *
     * The arguments are passed positionally by the core (values of the card
     * "args" + the "$params" array in last position).
     *
     * @param int|string|null $source_id Id of the data source (from the card args).
     * @param string|null     $mode      "flat" (single value list) or "series"
     *                                   (multi series).
     * @param array           $params    Core widget params ("label", ...).
     *
     * @return array Data in the format expected by the core widgets.
     */
    public static function provide($source_id = null, $mode = 'flat', array $params = []): array
    {
        $mode  = in_array((string) $mode, ['flat', 'series'], true) ? (string) $mode : 'flat';
        $label = (string) ($params['label'] ?? '');

        if (!Access::read()) {
            return self::emptyResult($mode, $label);
        }

        $source = new Source();
        if (
            !$source->getFromDB((int) $source_id)
            || !$source->can((int) $source_id, READ)
            || (int) $source->fields['is_active'] !== 1
            || (int) $source->fields['is_deleted'] === 1
        ) {
            return self::emptyResult($mode, $label);
        }
        if ($label === '') {
            $label = (string) $source->fields['name'];
        }

        $data = $source->getData(Source::MAX_ROWS);
        if ($data['error'] !== null || count($data['rows']) === 0) {
            return self::emptyResult($mode, $label);
        }

        // Known template reports have distinct measurement units.
        // An old multi-series card comparing GiB and percentages must not
        // plot them on the same numeric axis.
        $options = [];
        if (in_array('free_gib',$data['columns'],true) && in_array('free_pct',$data['columns'],true)) {
            $options=['label_col'=>'computer_name','value_cols'=>['free_gib']];
            $label='Свободное место системных дисков, ГиБ';
        }
        $built = Card::buildWidgetData(
            $data['columns'],
            $data['rows'],
            $mode === 'series' ? 'multi' : 'flat',
            $options
        );
        if (Card::isNoData($built['data'])) {
            return self::emptyResult($mode, $label);
        }

        $out = [
            'label' => SafeDisplay::chartText($label),
            'data'  => $built['data'],
        ];
        if ($mode === 'series' && isset($options['value_cols'])) {
            foreach ($out['data']['series'] as &$series) $series['name']='Свободно, ГиБ';
            unset($series);
        }
        if ($mode === 'flat') {
            // Feed the "big number" widget too (sum of the value column).
            $out['number'] = $built['number'] ?? 0;
        }

        return $out;
    }

    /**
     * Empty result usable by every widget of the given mode.
     *
     * The core widgets do not all accept ['nodata' => true]: simpleLine()
     * iterates over the entries and multipleBars()/multipleLines() read
     * data['labels'] and data['series'] directly, so a TypeError (rendered as
     * "Error rendering card!") would be thrown. An empty list / empty series
     * set is accepted by all of them.
     *
     * @param string $mode  "flat" or "series".
     * @param string $label Title of the card.
     *
     * @return array
     */
    private static function emptyResult(string $mode, string $label): array
    {
        if ($mode === 'series') {
            return [
                'label' => $label,
                'data'  => ['labels' => [], 'series' => []],
            ];
        }

        return [
            'label'  => $label,
            'data'   => [],
            'number' => 0,
        ];
    }
}
