<?php
namespace GlpiPlugin\Advanceddashboard;

final class DiskTab extends \CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return 'История дисков';
    }

    public function getTabNameForItem(\CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof \Computer && $item->getID() > 0 && Access::read()
            && $item->can($item->getID(), READ)) {
            return self::createTabEntry(self::getTypeName());
        }
        return '';
    }

    public static function displayTabContentForItem(\CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof \Computer && Access::read() && $item->can($item->getID(), READ)) {
            DiskView::render((int)$item->getID(),30);
        }
        return true;
    }
}
