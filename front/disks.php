<?php
use GlpiPlugin\Advanceddashboard\Access;
use GlpiPlugin\Advanceddashboard\DiskMenu;
use GlpiPlugin\Advanceddashboard\DiskPolicy;
use GlpiPlugin\Advanceddashboard\DiskView;

if (!Access::read()) throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
$int = static function ($key,$default) { if (!isset($_GET[$key]) || !is_scalar($_GET[$key])) return $default; $v=filter_var($_GET[$key],FILTER_VALIDATE_INT); return $v===false?$default:$v; };
$computer=max(0,(int)$int('computer',0));
$disk=max(0,(int)$int('disk',0));
$days=(int)$int('days',30);
$days=in_array($days,[7,30,90,365],true)?$days:30;
$message='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!Access::edit() || !Access::csrfValid(is_string($_POST['advdash_csrf']??null)?$_POST['advdash_csrf']:null)) throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    try { DiskPolicy::save($_POST); $message='Настройки сохранены'; }
    catch (\InvalidArgumentException $e) { $message=$e->getMessage(); }
}
$filters=DiskView::filters($_GET);
if (($_GET['export']??null)==='csv') {
    DiskView::csv($computer,(int)$int('system',0)===1,(int)$int('disk_entity',-1),$filters);
    exit;
}
Html::header('Мониторинг дисков',$_SERVER['PHP_SELF'],'tools',DiskMenu::class);
if ($message!=='') echo '<div class="alert alert-info">'.htmlescape($message).'</div>';
DiskView::render($computer,$days,$disk,(int)$int('system',0)===1,(int)$int('disk_entity',-1),$filters);
Html::footer();
