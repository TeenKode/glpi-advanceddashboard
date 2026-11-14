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

use CommonDBTM;

/**
 * Renders the standard GLPI 12 form action buttons row, mirroring the core
 * template "components/form/buttons.html.twig" (classes, Tabler icons,
 * behaviour), so the plugin forms look and work like core object forms.
 */
class FormButtons
{
    /**
     * Echo the buttons row. Must be called inside the <form> element, right
     * after the last card-body of the form (like the core template does).
     *
     * @param CommonDBTM $item    Loaded item (fields filled).
     * @param int        $ID      Item id (0 for a new item).
     * @param bool       $canedit Whether the current user may update the item.
     * @param bool       $candel  Whether deletion controls are allowed.
     */
    public static function render(CommonDBTM $item, int $ID, bool $canedit, bool $candel = true): void
    {
        echo "<div class='form-button-separator card-body mx-n2 border-top d-flex flex-row-reverse align-items-start flex-wrap'>";

        if ($ID <= 0 || $item->isNewID($ID)) {
            if ($canedit) {
                self::button(
                    'add',
                    'btn btn-primary me-2',
                    'ti ti-plus',
                    _x('button', 'Add')
                );
            }
        } else {
            if ($candel && !$item->can($ID, DELETE) && !$item->can($ID, PURGE)) {
                $candel = false;
            }

            if ($canedit && $item->can($ID, UPDATE)) {
                self::button(
                    'update',
                    'btn btn-primary me-2',
                    'ti ti-device-floppy',
                    _x('button', 'Save')
                );
            }

            if ($candel) {
                if ($item->isDeleted()) {
                    if ($item->can($ID, DELETE)) {
                        self::button(
                            'restore',
                            'btn btn-outline-secondary me-2',
                            'ti ti-trash-off',
                            _x('button', 'Restore')
                        );
                    }
                    if ($item->can($ID, PURGE)) {
                        self::button(
                            'purge',
                            'btn btn-danger me-2',
                            'ti ti-trash',
                            _x('button', 'Delete permanently'),
                            "return confirm('" . __s('Confirm the final deletion?') . "');"
                        );
                    }
                } else if (!$item->maybeDeleted() || $item->useDeletedToLockIfDynamic()) {
                    if ($item->can($ID, PURGE)) {
                        self::button(
                            'purge',
                            'btn btn-outline-danger me-2',
                            'ti ti-trash',
                            _x('button', 'Delete permanently'),
                            "return confirm('" . __s('Confirm the final deletion?') . "');"
                        );
                    }
                } else if ($item->can($ID, DELETE)) {
                    self::button(
                        'delete',
                        'btn btn-outline-warning me-2',
                        'ti ti-trash',
                        _x('button', 'Put in trashbin')
                    );
                }
            }

            if ($item->isField('date_mod')) {
                echo "<input type='hidden' name='_read_date_mod' value='"
                    . htmlescape((string) $item->fields['date_mod']) . "'>";
            }
        }

        echo "</div>";
    }

    private static function button(
        string $name,
        string $classes,
        string $icon,
        string $label,
        string $onclick = ''
    ): void {
        echo "<button class='" . htmlescape($classes) . "' type='submit' name='"
            . htmlescape($name) . "' value='1'"
            . ($onclick !== '' ? " onclick='" . $onclick . "'" : '')
            . " aria-label='" . htmlescape($label) . "'>"
            . "<i class='" . htmlescape($icon) . "' aria-hidden='true'></i>"
            . "<span>" . htmlescape($label) . "</span></button>";
    }
}
