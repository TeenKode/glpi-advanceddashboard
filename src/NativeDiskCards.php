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
        if (in_array($key,['stale','freshness','computers'],true)) {
            $result=$DB->doQuery("SELECT c.id,c.last_inventory_update,c.entities_id,COALESCE(e.completename,'Корневое подразделение') AS entity_name FROM glpi_computers c LEFT JOIN glpi_entities e ON e.id=c.entities_id WHERE c.is_deleted=0 AND c.is_template=0");
            if (!$result) throw new \RuntimeException('Inventory data unavailable');
            $fresh=0;$stale=0;$groups=[];
            while ($r=$DB->fetchAssoc($result)) {
                if (DiskPolicy::stale($r)) $stale++; else $fresh++;
                $groups[$r['entity_name']]=($groups[$r['entity_name']]??0)+1;
            }
            if ($key==='stale') { $out['number']=$stale; return $out; }
            if ($key==='freshness') $out['data']=[$entry('Актуальные',$fresh),$entry('Устаревшие',$stale)];
            else { arsort($groups); foreach ($groups as $name=>$n) $out['data'][]=$entry($name,$n); }
            $out['number']=$fresh+$stale;
            return $out;
        }
        $p=DiskPolicy::load();
        $rows=array_values(array_filter(DiskHistory::current(),static fn($r)=>DiskHistory::isSystemCandidate((string)$r['mountpoint'])&&!DiskPolicy::excluded($r,$p)));
        $counts=DiskPolicy::summarize($rows,$p)['disks'];
        $fresh=array_values(array_filter($rows,static fn($r)=>!DiskPolicy::stale($r)));
        if ($key==='critical') { $out['number']=$counts[95]; $out['url']=$url.'?system=1&severity=95'; return $out; }
        if ($key==='low') { $out['number']=count(array_filter($fresh,static fn($r)=>(int)$r['free_mib']<10240)); return $out; }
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
