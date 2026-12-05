<?php
namespace GlpiPlugin\Advanceddashboard;
final class DiskMenu extends \CommonGLPI
{
    public static function getTypeName($nb=0) { return 'Мониторинг дисков'; }
    public static function getMenuContent()
    {
        if (!Access::read()) return [];
        return ['title'=>self::getTypeName(),'page'=>'/plugins/advanceddashboard/front/disks.php','icon'=>'ti ti-device-desktop','links'=>['search'=>'/plugins/advanceddashboard/front/disks.php']];
    }
}
