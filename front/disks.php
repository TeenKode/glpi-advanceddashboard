<?php
use GlpiPlugin\Advanceddashboard\Access;
use GlpiPlugin\Advanceddashboard\Dashboard;
use GlpiPlugin\Advanceddashboard\DiskView;

if (!Access::read()) {
    throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
}
$int = static function ($key,$default) { if (!isset($_GET[$key]) || !is_scalar($_GET[$key])) { return $default; } $v = filter_var($_GET[$key],FILTER_VALIDATE_INT); return $v === false ? $default : $v; };
$computer = max(0,(int)$int('computer',0));
$disk = max(0,(int)$int('disk',0));
$days = (int)$int('days',30);
$days = in_array($days,[7,30,90,365],true) ? $days : 30;
Html::header('Мониторинг дисков',$_SERVER['PHP_SELF'],'tools',Dashboard::class);
DiskView::render($computer,$days,$disk,(int)$int('system',0)===1,(int)$int('disk_entity',-1));
Html::footer();
