<?php
namespace GlpiPlugin\Advanceddashboard;

final class NotificationTargetDiskHistory extends \NotificationTarget
{
    public function getEvents()
    {
        return ['disk85'=>'Заполнение диска: предупреждение', 'disk90'=>'Заполнение диска: высокий уровень', 'disk95'=>'Заполнение диска: критический уровень'];
    }

    public function getTags()
    {
        foreach (['computer'=>'Компьютер','mountpoint'=>'Раздел','used'=>'Занято, %','free'=>'Свободно, ГиБ','inventory'=>'Инвентаризация','url'=>'URL'] as $tag=>$label) {
            $this->addTagToList(['tag'=>'disk.'.$tag,'label'=>$label,'value'=>true]);
        }
    }

    public function addDataForTemplate($event,$options=[])
    {
        $f=$this->obj->fields;
        $this->data['##disk.computer##']=htmlescape((string)($f['computer_name']??''));
        $this->data['##disk.mountpoint##']=htmlescape((string)($f['mountpoint']??''));
        $this->data['##disk.used##']=round(DiskHistory::percent((int)($f['total_mib']??0),(int)($f['free_mib']??0))??0,2);
        $this->data['##disk.free##']=round((int)($f['free_mib']??0)/1024,2);
        $this->data['##disk.inventory##']=htmlescape((string)($f['inventory_at']??''));
        global $CFG_GLPI;
        $this->data['##disk.url##']=rtrim((string)($CFG_GLPI['url_base']??''),'/').'/plugins/advanceddashboard/front/disks.php?computer='.(int)($f['computer_id']??0).'&disk='.(int)($f['disk_id']??0);
        $this->getTags();
    }
}
