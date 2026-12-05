<?php
namespace GlpiPlugin\Advanceddashboard;

/** Fixed queries only via the GLPI database. No custom SQL or reporting connection. */
final class NativeDiskCards
{
    public static function catalog(): array
    {
        $specs=[
            'critical'=>['Критические системные разделы',['bigNumber']],
            'low'=>['Системные разделы: свободно менее 10 ГиБ',['bigNumber']],
            'distribution'=>['Заполненность системных разделов',['donut','pie','multipleNumber']],
            'ranking'=>['Системные разделы: меньше всего свободного места (ГиБ)',['hbar','multipleNumber']],
            'stale'=>['Компьютеры без свежей инвентаризации',['bigNumber']],
            'freshness'=>['Актуальность инвентаризации компьютеров',['donut','pie','multipleNumber']],
            'computers'=>['Компьютеры по подразделениям',['hbar','donut','multipleNumber']],
            'total_computers'=>['Всего компьютеров',['bigNumber']],
            'states'=>['Компьютеры по состояниям',['hbar','donut','multipleNumber']],
            'printers'=>['Прирост счётчиков принтеров за 30 дней, стр.',['hbar','multipleNumber']],
            'printed_total'=>['Прирост счётчиков печати за 30 дней, стр.',['bigNumber']],
            'tickets'=>['Заявки по статусам',['donut','hbar','multipleNumber']],
            'ticket_days'=>['Созданные заявки по дням (30 дней)',['line','bar']],
        ];
        $out=[];
        foreach ($specs as $id=>[$label,$widgets]) $out['advdash_builtin_'.$id]=[
            'label'=>$label.' (все подразделения)','group'=>'Advanced Dashboards — мониторинг',
            'widgettype'=>$widgets,'provider'=>self::class.'::provide','args'=>['key'=>$id],'cache'=>false
        ];
        return $out;
    }
    public static function provide($key,array $params=[]): array
    {
        if (!Access::read()) throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
        $card=self::catalog()['advdash_builtin_'.$key]??null;
        if (!$card) throw new \InvalidArgumentException('Unknown disk card');
        global $CFG_GLPI,$DB;
        $url=($CFG_GLPI['root_doc']??'').'/plugins/advanceddashboard/front/disks.php';
        $out=['label'=>$card['label'],'data'=>[],'number'=>0,'url'=>$url,'icon'=>'ti ti-device-desktop'];
        $entry=static fn($label,$n,$link='')=>['label'=>SafeDisplay::chartText((string)$label),'number'=>$n,'url'=>$link];
        if (in_array($key,['printers','printed_total','tickets','ticket_days','states'],true)) {
            $query=match($key){
                'printers','printed_total'=>"WITH readings AS (SELECT p.id,p.name,l.date,l.total_pages,LAG(l.total_pages) OVER(PARTITION BY p.id ORDER BY l.date,l.id) previous_pages FROM glpi_printers p JOIN glpi_printerlogs l ON l.items_id=p.id AND l.itemtype='Printer' WHERE p.is_deleted=0 AND p.is_template=0 AND l.date IS NOT NULL) SELECT id AS object_id,CONCAT(name,' #',id) AS label,SUM(total_pages-previous_pages) AS n FROM readings WHERE date>=CURRENT_DATE-INTERVAL 29 DAY AND previous_pages IS NOT NULL AND total_pages>=previous_pages GROUP BY id,name ORDER BY n DESC,id",
                'tickets'=>"SELECT status AS label,COUNT(*) AS n FROM glpi_tickets WHERE is_deleted=0 GROUP BY status ORDER BY status",
                'ticket_days'=>"SELECT DATE(date_creation) AS label,COUNT(*) AS n FROM glpi_tickets WHERE is_deleted=0 AND date_creation>=CURRENT_DATE-INTERVAL 29 DAY GROUP BY DATE(date_creation) ORDER BY label",
                'states'=>"SELECT COALESCE(s.completename,'Не указано') AS label,COUNT(*) AS n FROM glpi_computers c LEFT JOIN glpi_states s ON s.id=c.states_id WHERE c.is_deleted=0 AND c.is_template=0 GROUP BY c.states_id,s.completename ORDER BY n DESC",
            };
            $result=$DB->doQuery($query);
            if(!$result) throw new \RuntimeException('Dashboard data unavailable');
            $out['icon']=in_array($key,['printers','printed_total'],true)?'ti ti-printer':(str_starts_with($key,'ticket')?'ti ti-ticket':'ti ti-device-desktop');
            $out['url']='';
            $daily=[];
            while($r=$DB->fetchAssoc($result)){
                $num=(int)$r['n'];
                $out['number']+=$num;
                if($key==='ticket_days') {$daily[$r['label']]=$num;continue;}
                $label=$key==='tickets'?\Ticket::getStatus((int)$r['label']):$r['label'];
                $link=$key==='printers'?Drilldown::object('printer',(int)$r['object_id']):($key==='tickets'?Drilldown::search('ticket',12,(string)$r['label']):'');
                $out['data'][]=$entry($label,$num,$link);
            }
            if($key==='printers') $out['data']=array_slice($out['data'],0,10);
            if($key==='ticket_days'){
                for($i=29;$i>=0;$i--){
                    $day=date('Y-m-d',strtotime("-$i days"));
                    $out['data'][]=$entry($day,$daily[$day]??0);
                }
            }
            return $out;
        }
        if (in_array($key,['stale','freshness','computers','total_computers'],true)) {
            $result=$DB->doQuery("SELECT c.id,c.last_inventory_update,c.entities_id,COALESCE(e.completename,'Корневое подразделение') AS entity_name FROM glpi_computers c LEFT JOIN glpi_entities e ON e.id=c.entities_id WHERE c.is_deleted=0 AND c.is_template=0");
            if (!$result) throw new \RuntimeException('Inventory data unavailable');
            $fresh=0;$stale=0;$groups=[];
            while ($r=$DB->fetchAssoc($result)) {
                if (DiskPolicy::stale($r)) $stale++; else $fresh++;
                $groups[$r['entity_name']]=($groups[$r['entity_name']]??0)+1;
            }
            if ($key==='stale' || $key==='total_computers') { $out['number']=$key==='stale'?$stale:$fresh+$stale; $out['url']=$key==='stale'?$url.'#stale-computers':($CFG_GLPI['root_doc']??'').'/front/computer.php'; return $out; }
            if ($key==='freshness') $out['data']=[$entry('Актуальные',$fresh),$entry('Устаревшие',$stale,$url.'#stale-computers')];
            else { arsort($groups); foreach ($groups as $name=>$n) $out['data'][]=$entry($name,$n); }
            $out['number']=$fresh+$stale;
            return $out;
        }
        $p=DiskPolicy::load();
        $rows=array_values(array_filter(DiskHistory::current(),static fn($r)=>DiskHistory::isSystemCandidate((string)$r['mountpoint'])&&!DiskPolicy::excluded($r,$p)));
        $counts=DiskPolicy::summarize($rows,$p)['disks'];
        $fresh=array_values(array_filter($rows,static fn($r)=>!DiskPolicy::stale($r)));
        if ($key==='critical') { $out['number']=$counts[95]; $out['url']=$url.'?system=1&severity=95'; return $out; }
        if ($key==='low') { $out['number']=count(array_filter($fresh,static fn($r)=>(int)$r['free_mib']<10240)); $out['url']=$url.'?system=1&severity=fresh&low=1&sort=free_mib&dir=asc'; return $out; }
        if ($key==='distribution') {
            foreach (DiskPolicy::labels($p) as $k=>$label) $out['data'][]=$entry($label,$counts[$k],$url.'?system=1&severity='.$k);
            $out['number']=count($rows);
            return $out;
        }
        usort($fresh,static fn($a,$b)=>(int)$a['free_mib']<=>(int)$b['free_mib']);
        foreach (array_slice($fresh,0,10) as $r) {
            $out['data'][]=$entry($r['computer_name'].' '.$r['mountpoint'],round($r['free_mib']/1024,2),$url.'?computer='.(int)$r['computer_id'].'&disk='.(int)$r['disk_id']);
        }
        return $out;
    }
}
