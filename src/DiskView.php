<?php
namespace GlpiPlugin\Advanceddashboard;

final class DiskView
{
    private static function e($value): string { return htmlescape((string)$value); }

    private static function link(int $computer, int $disk = 0, int $days = 30): string
    {
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'] . '/plugins/advanceddashboard/front/disks.php?computer=' . $computer . '&disk=' . $disk . '&days=' . $days;
    }

    public static function chart(array $points,string $unit='pct',bool $aggregate=false): void
    {
        if (!$points) { echo '<p>История пока отсутствует. Дождитесь выполнения автоматического действия и новой инвентаризации.</p>'; return; }
        $unit=$unit==='gib'?'gib':'pct';
        $p=DiskPolicy::load();
        $forecast=$aggregate?null:DiskHistory::forecast($points,time());
        $series=[];
        foreach($points as $point){
            $used=DiskHistory::percent((int)$point['total_mib'],(int)$point['free_mib']);
            if($used===null) continue;
            $series[]=[strtotime($point['inventory_at'])*1000,round($unit==='gib'?($point['total_mib']-$point['free_mib'])/1024:$used,2),(int)($point['volumes']??1)];
        }
        if (!$series) { echo '<p>Нет корректных измерений.</p>'; return; }
        $lastPoint=$points[count($points)-1];
        $prediction=$forecast&&$series?[end($series),[$forecast*1000,$unit==='gib'?round($lastPoint['total_mib']/1024,2):100,1]]:[];
        $config=['unit'=>$unit,'series'=>[['name'=>'Занято','data'=>$series]],'prediction'=>$prediction,'thresholds'=>$unit==='pct'?[$p['warning'],$p['high'],$p['critical']]:[],'aggregate'=>$aggregate];
        echo '<div class="advdash-history-interactive" style="display:none;height:320px;width:100%;min-width:0" data-disk-chart="'.self::e(json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)).'" role="img" aria-label="Интерактивная история заполненности диска"></div>';
        echo '<div class="advdash-history-fallback">';
        $first = strtotime($points[0]['inventory_at']);
        $last = strtotime($points[count($points)-1]['inventory_at']);
        $span = max(1,$last-$first);
        echo '<svg viewBox="0 0 660 240" width="100%" role="img" aria-label="История заполненности диска">';
        $max=$unit==='gib'?max(1,max(array_column($series,1))):100;
        $ticks=$unit==='gib'?[0,$max/4,$max/2,$max*3/4,$max]:[0,25,50,75,100];
        foreach ($ticks as $p) {
            $y = 205-180*$p/$max;
            echo '<line x1="45" y1="'.$y.'" x2="635" y2="'.$y.'" stroke="currentColor" opacity=".20"/>';
            echo '<text x="4" y="'.($y+4).'" font-size="11" fill="currentColor">'.round($p,1).($unit==='gib'?' ГиБ':'%').'</text>';
        }
        $coords = [];
        foreach ($points as $p) {
            $used = DiskHistory::percent((int)$p['total_mib'],(int)$p['free_mib']);
            if ($used === null) { continue; }
            $x = 45+590*(strtotime($p['inventory_at'])-$first)/$span;
            $value=$unit==='gib'?($p['total_mib']-$p['free_mib'])/1024:$used;
            $y = 205-180*$value/$max;
            $coords[] = sprintf('%.2F,%.2F',$x,$y);
            echo '<circle cx="'.sprintf('%.2F',$x).'" cy="'.sprintf('%.2F',$y).'" r="2.5" fill="#3275c4"><title>'
                .self::e($p['inventory_at'].' — '.round($value,1).($unit==='gib'?' ГиБ':'%')).'</title></circle>';
        }
        echo '<polyline fill="none" stroke="#3275c4" stroke-width="2" points="'.implode(' ',$coords).'"/>';
        echo '<text x="45" y="228" fill="currentColor" font-size="11">'.self::e(date('Y-m-d',$first)).'</text>';
        if ($first !== $last) { echo '<text x="635" y="228" text-anchor="end" fill="currentColor" font-size="11">'.self::e(date('Y-m-d',$last)).'</text>'; }
        echo '</svg></div>';
        if ($aggregate) { echo '<p>Взвешенная заполненность по последнему измерению каждого раздела за день. Состав наблюдавшихся разделов меняется; это не непрерывная история всей организации.</p>'; return; }
        if(count($points)>1){
            $delta=($lastPoint['total_mib']-$lastPoint['free_mib']-$points[0]['total_mib']+$points[0]['free_mib'])/1024;
            echo '<p>Изменение занятого места за период: '.sprintf('%+.2F',$delta).' ГиБ</p>';
        }
        echo '<p>Оценка исчерпания: '.($forecast ? self::e(date('Y-m-d',$forecast)).' (линейный прогноз, не гарантия)' : 'недостаточно данных / нет устойчивого снижения').'</p>';
        echo '<details><summary>Последние измерения</summary><table class="table"><thead><tr><th>Инвентаризация</th><th>Свободно, ГиБ</th><th>Занято, %</th></tr></thead><tbody>';
        foreach (array_slice(array_reverse($points),0,30) as $p) {
            echo '<tr><td>'.self::e($p['inventory_at']).'</td><td>'.round($p['free_mib']/1024,2).'</td><td>'.round(DiskHistory::percent((int)$p['total_mib'],(int)$p['free_mib']),2).'</td></tr>';
        }
        echo '</tbody></table></details>';
    }

    public static function filters(array $input): array
    {
        $str=static fn($k,$d)=>is_string($input[$k]??null)?$input[$k]:$d;
        $severity=$str('severity','all');
        $sort=$str('sort','used');
        $size=(int)$str('size','50');
        return ['q'=>mb_substr(trim($str('q','')),0,128),
            'severity'=>in_array($severity,['all','0','85','90','95','stale','fresh'],true)?$severity:'all',
            'sort'=>in_array($sort,['computer_name','entity_name','mountpoint','total_mib','free_mib','used','last_inventory_update'],true)?$sort:'used',
            'dir'=>$str('dir','desc')==='asc'?'asc':'desc',
            'size'=>in_array($size,[25,50,100,200],true)?$size:50,
            'page'=>max(1,(int)$str('page','1')),
            'show_excluded'=>$str('show_excluded','0')==='1',
            'low'=>$str('low','0')==='1', 'unit'=>$str('unit','pct')==='gib'?'gib':'pct', 'refresh'=>$str('refresh','0')==='1'];
    }
    private static function query(array $params): string
    {
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'].'/plugins/advanceddashboard/front/disks.php?'.http_build_query($params);
    }
    private static function data(int $computer,bool $system,int $entity,array $f,array $p): array
    {
        $all=DiskHistory::current($computer);
        $rows=array_values(array_filter($all,static fn($r)=>($entity<0||(int)$r['entities_id']===$entity)
            && (!$system||DiskHistory::isSystemCandidate((string)$r['mountpoint']))
            && ($f['show_excluded']||!DiskPolicy::excluded($r,$p))
            && ($f['q']===''||mb_stripos($r['computer_name'].' '.$r['mountpoint'],$f['q'])!==false)));
        $filtered=array_values(array_filter($rows,static function($r)use($f,$p){
            $stale=DiskPolicy::stale($r);
            if($f['low'] && ($stale || (int)$r['free_mib']>=10240)) return false;
            return match($f['severity']){
                'all'=>true,'stale'=>$stale,'fresh'=>!$stale,
                default=>!$stale&&DiskPolicy::level($r,$p)===(int)$f['severity']
            };
        }));
        usort($filtered,static function($a,$b)use($f){
            $k=$f['sort'];
            if ($k==='used') $v=DiskHistory::percent((int)$a['total_mib'],(int)$a['free_mib'])<=>DiskHistory::percent((int)$b['total_mib'],(int)$b['free_mib']);
            elseif (in_array($k,['total_mib','free_mib'],true)) $v=(int)$a[$k]<=>(int)$b[$k];
            else $v=strnatcasecmp((string)$a[$k],(string)$b[$k]);
            return ($f['dir']==='asc'?$v:-$v) ?: ((int)$a['disk_id']<=>(int)$b['disk_id']);
        });
        return [$all,$rows,$filtered];
    }
    public static function csv(int $computer,bool $system,int $entity,array $f): void
    {
        Access::requireRead();
        [,, $rows]=self::data($computer,$system,$entity,$f,DiskPolicy::load());
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="disk-monitoring.csv"');
        header('Cache-Control: no-store');
        $out=fopen('php://output','w');
        fwrite($out,"\xEF\xBB\xBF");
        fputcsv($out,['ID','Компьютер','Подразделение','Раздел','Всего, ГиБ','Свободно, ГиБ','Занято, %','Инвентаризация'],';','"','');
        $safe=static fn($v)=>preg_match('/^[\s]*[=+\-@]|^[\t\r\n]/u',(string)$v)?"'".$v:$v;
        foreach($rows as $r) fputcsv($out,[(int)$r['disk_id'],$safe($r['computer_name']),$safe($r['entity_name']),$safe($r['mountpoint']),round($r['total_mib']/1024,2),round($r['free_mib']/1024,2),round(DiskHistory::percent((int)$r['total_mib'],(int)$r['free_mib']),2),$r['last_inventory_update']],';','"','');
        fclose($out);
    }
    public static function render(int $computer=0,int $days=30,int $disk=0,bool $system=false,int $entity=-1,array $filters=[]): void
    {
        Access::requireRead();
        $f=$filters?:self::filters([]);
        $p=DiskPolicy::load();
        [$all,$rows,$filtered]=self::data($computer,$system,$entity,$f,$p);
        // Explicitly showing excluded rows does not silently re-include them in alerts.
        $summary=DiskPolicy::summarize(array_values(array_filter($rows,static fn($r)=>!DiskPolicy::excluded($r,$p))),$p);
        $labels=DiskPolicy::labels($p);
        $base=['computer'=>$computer,'disk'=>$disk,'days'=>$days,'system'=>(int)$system,'disk_entity'=>$entity]+array_replace($f,['show_excluded'=>(int)$f['show_excluded'],'low'=>(int)$f['low'],'refresh'=>(int)$f['refresh']]);
        echo '<div class="container-xl"><h2>Мониторинг дисков</h2><p>Последняя инвентаризация GLPI. Системные разделы: предположительно C: и /. Данные старше 7 дней считаются устаревшими.</p>';
        if ($computer===0) {
            if($f['low']) echo '<p>Свободно менее 10 ГиБ · <a href="'.self::e(self::query(array_replace($base,['low'=>0]))).'">Сбросить фильтр</a></p>';
            echo '<div class="mb-2"><a class="btn btn-sm btn-outline-secondary" href="'.self::e(self::query(array_replace($base,['refresh'=>(int)!$f['refresh']]))).'">Автообновление: '.($f['refresh']?'вкл.':'выкл.').'</a></div>';
            if($f['refresh']) echo '<span data-disk-refresh="60"></span>';
            $entities=[];
            foreach($all as $r) $entities[(int)$r['entities_id']]=$r['entity_name'];
            asort($entities);
            echo '<form action="'.self::e(self::query([])).'" method="get" class="row g-2 align-items-end mb-3">';
            echo '<div class="col-md-4"><label>Подразделение<select class="form-select" name="disk_entity"><option value="-1">Все</option>';
            foreach($entities as $id=>$name) echo '<option value="'.$id.'"'.($entity===$id?' selected':'').'>'.self::e($name?:$id).'</option>';
            echo '</select></label></div><div class="col-md-3"><label>Компьютер или раздел<input class="form-control" name="q" value="'.self::e($f['q']).'"></label></div>';
            echo '<div class="col-md-3"><label>Состояние<select class="form-select" name="severity">';
            foreach(['all'=>'Все','fresh'=>'Только актуальные']+$labels as $key=>$label) echo '<option value="'.$key.'"'.((string)$key===$f['severity']?' selected':'').'>'.self::e($label).'</option>';
            echo '</select></label></div><div class="col-auto"><label>Строк<select class="form-select" name="size">';
            foreach([25,50,100,200] as $n) echo '<option'.($n===$f['size']?' selected':'').'>'.$n.'</option>';
            echo '</select></label></div><div class="col-12"><label class="me-3"><input type="checkbox" name="system" value="1"'.($system?' checked':'').'> Только предполагаемые системные разделы</label><label class="me-3"><input type="checkbox" name="show_excluded" value="1"'.($f['show_excluded']?' checked':'').'> Показать исключённые</label><button class="btn btn-primary">Показать</button> <a class="btn btn-outline-secondary" href="'.self::e(self::query($base+['export'=>'csv'])).'">CSV</a></div></form>';
            if (Access::edit()) {
                echo '<details class="card p-3 mb-3"><summary>Настройки мониторинга</summary><form method="post" action="'.self::e(self::query([])).'" class="mt-3">'.Access::csrfField().'<input type="hidden" name="_glpi_csrf_token" value="'.self::e(\Session::getNewCSRFToken()).'">';
                foreach(['warning'=>'Предупреждение, %','high'=>'Высокий, %','critical'=>'Критический, %','critical_gib'=>'Критический остаток, ГиБ (0 — отключён)'] as $k=>$label) echo '<label class="me-3 mb-2">'.self::e($label).'<input class="form-control" type="number" min="0" max="'.($k==='critical_gib'?100000:100).'" name="'.$k.'" value="'.$p[$k].'"></label>';
                echo '<div><label><input type="checkbox" name="hide_service" value="1"'.($p['hide_service']?' checked':'').'> Исключать предполагаемые служебные разделы (по имени или размеру менее 1 ГиБ, кроме C: и /)</label></div><label class="w-100 my-2">Исключить ID разделов (через запятую)<textarea class="form-control" name="excluded">'.self::e(implode(', ',$p['excluded'])).'</textarea></label><button class="btn btn-primary">Сохранить настройки</button></form></details>';
            }
        }
        $colors=[0=>'#2f855a',85=>'#ca8a04',90=>'#e76f18',95=>'#c53030','stale'=>'#718096'];
        echo '<div class="row g-2 mb-3">';
        foreach($labels as $k=>$label) echo '<div class="col"><a class="card p-2 text-decoration-none" href="'.self::e(self::query(array_replace($base,['severity'=>$k,'page'=>1]))).'"><span>'.self::e($label).'</span><strong class="fs-2">'.$summary['disks'][$k].'</strong><small>Компьютеры: '.$summary['computers'][$k].'</small></a></div>';
        echo '</div>';
        $total=array_sum($summary['disks']);
        if($total>0){
            echo '<div class="d-flex align-items-center flex-wrap gap-3 mb-3"><svg viewBox="0 0 120 120" width="130" role="img" aria-label="Распределение заполненности дисков">';
            $offset=0;
            foreach($labels as $k=>$label){
                $len=$summary['disks'][$k]/$total*314.159;
                if($len>0) echo '<circle cx="60" cy="60" r="50" fill="none" stroke="'.$colors[$k].'" stroke-width="14" stroke-dasharray="'.sprintf('%.4F %.4F',$len,314.159-$len).'" stroke-dashoffset="'.sprintf('%.4F',-$offset).'" transform="rotate(-90 60 60)"><title>'.self::e($label.': '.$summary['disks'][$k]).'</title></circle>';
                $offset+=$len;
            }
            echo '<text x="60" y="64" text-anchor="middle" fill="currentColor" font-size="18">'.$total.'</text></svg><div>';
            foreach($labels as $k=>$label) echo '<div><span style="color:'.$colors[$k].'">●</span> <a href="'.self::e(self::query(array_replace($base,['severity'=>$k,'page'=>1]))).'">'.self::e($label).'</a> — '.$summary['disks'][$k].'</div>';
            echo '</div></div>';
        }
        $pages=max(1,(int)ceil(count($filtered)/$f['size']));
        $page=min($pages,$f['page']);
        echo '<p>Найдено разделов: '.count($filtered).' · Страница '.$page.' из '.$pages.'</p><div class="table-responsive"><table class="table table-striped"><thead><tr>';
        foreach(['computer_name'=>'Компьютер','entity_name'=>'Подразделение','mountpoint'=>'Раздел / ID','total_mib'=>'Всего, ГиБ','free_mib'=>'Свободно, ГиБ','used'=>'Занято','last_inventory_update'=>'Инвентаризация'] as $k=>$label) {
            $dir=$f['sort']===$k&&$f['dir']==='asc'?'desc':'asc';
            echo '<th><a href="'.self::e(self::query(array_replace($base,['sort'=>$k,'dir'=>$dir,'page'=>1]))).'">'.self::e($label).($f['sort']===$k?($f['dir']==='asc'?' ↑':' ↓'):'').'</a></th>';
        }
        echo '</tr></thead><tbody>';
        foreach(array_slice($filtered,($page-1)*$f['size'],$f['size']) as $r) {
            $used=DiskHistory::percent((int)$r['total_mib'],(int)$r['free_mib']);
            $excluded=DiskPolicy::excluded($r,$p);
            $stale=DiskPolicy::stale($r);
            $level=DiskPolicy::level($r,$p);
            $color=$stale||$excluded?'secondary':($level>=90?'danger':($level===85?'warning':'success'));
            echo '<tr><td><a href="'.self::e(self::link((int)$r['computer_id'],(int)$r['disk_id'],$days)).'">'.self::e($r['computer_name']).'</a></td><td>'.self::e($r['entity_name']).'</td><td>'.self::e($r['mountpoint']).' <small>#'.(int)$r['disk_id'].'</small>'.($excluded?' (искл.)':'').'</td><td>'.round($r['total_mib']/1024,2).'</td><td>'.round($r['free_mib']/1024,2).'</td><td><span class="badge bg-'.$color.' text-white">'.round($used,1).'%'.($stale?' (уст.)':'').'</span></td><td>'.self::e($r['last_inventory_update']).'</td></tr>';
        }
        echo '</tbody></table></div><div class="mb-3">';
        foreach([1,max(1,$page-1),$page,min($pages,$page+1),$pages] as $i) {
            if(isset($seen[$i])) continue;
            $seen[$i]=true;
            echo '<a class="btn btn-sm '.($i===$page?'btn-primary':'btn-outline-secondary').'" href="'.self::e(self::query(array_replace($base,['page'=>$i]))).'">'.$i.'</a> ';
        }
        echo '</div>';
        if($computer>0){
            if(!$disk && count($rows)>1){
                $series=[];
                foreach(array_slice($rows,0,12) as $r){
                    $points=DiskHistory::history($computer,(int)$r['disk_id'],$days);
                    $data=[];
                    foreach($points as $point) $data[]=[strtotime($point['inventory_at'])*1000,round($f['unit']==='gib'?($point['total_mib']-$point['free_mib'])/1024:DiskHistory::percent((int)$point['total_mib'],(int)$point['free_mib']),2),1];
                    if($data) $series[]=['name'=>$r['mountpoint'].' #'.$r['disk_id'],'data'=>$data];
                }
                if(count($series)>1) echo '<section class="card p-3 mb-3"><h3>Сравнение разделов (до 12)</h3><div class="advdash-history-interactive" style="height:320px;width:100%;min-width:0" data-disk-chart="'.self::e(json_encode(['unit'=>$f['unit'],'series'=>$series,'prediction'=>[],'thresholds'=>[]],JSON_THROW_ON_ERROR)).'"></div></section>';
            }
            echo '<p><a class="btn btn-outline-secondary btn-sm" href="'.self::e(self::query(array_replace($base,['disk'=>0]))).'">Все разделы и сравнение</a> ';
            foreach(['pct'=>'Проценты','gib'=>'ГиБ'] as $unit=>$label) echo '<a class="btn btn-sm '.($f['unit']===$unit?'btn-primary':'btn-outline-secondary').'" href="'.self::e(self::query(array_replace($base,['unit'=>$unit]))).'">'.$label.'</a> ';
            echo '</p>';
            foreach($rows as $r){
                if($disk&&(int)$r['disk_id']!==$disk) continue;
                echo '<section class="card p-3 mb-3"><h3>'.self::e($r['mountpoint']).'</h3><p><a class="btn btn-sm btn-outline-secondary" href="'.self::e(Drilldown::object('computer',$computer)).'">Открыть компьютер в GLPI</a> ';
                foreach([7,30,90,365] as $d) echo '<a class="btn btn-sm '.($d===$days?'btn-primary':'btn-outline-primary').'" href="'.self::e(self::query(array_replace($base,['disk'=>(int)$r['disk_id'],'days'=>$d]))).'">'.$d.' дн.</a> ';
                echo '</p>';
                self::chart(DiskHistory::history($computer,(int)$r['disk_id'],$days),$f['unit']);
                echo '</section>';
            }
        }else{
            echo '<section class="card p-3 mb-3"><h3>Динамика заполненности выбранных разделов</h3><p>';
            foreach([7,30,90,365] as $d) echo '<a class="btn btn-sm '.($days===$d?'btn-primary':'btn-outline-primary').'" href="'.self::e(self::query(array_replace($base,['days'=>$d]))).'">'.$d.' дн.</a> ';
            foreach(['pct'=>'Проценты','gib'=>'ГиБ'] as $unit=>$label) echo '<a class="btn btn-sm '.($f['unit']===$unit?'btn-primary':'btn-outline-secondary').'" href="'.self::e(self::query(array_replace($base,['unit'=>$unit]))).'">'.$label.'</a> ';
            echo '</p>';
            self::chart(DiskHistory::daily(array_column($filtered,'disk_id'),$days),$f['unit'],true);
            echo '</section><h3 id="stale-computers">Компьютеры без свежей инвентаризации</h3><div class="table-responsive"><table class="table"><thead><tr><th>Компьютер</th><th>Подразделение</th><th>Последняя инвентаризация</th></tr></thead><tbody>';
            $stale=array_filter(DiskHistory::staleComputers(),static fn($r)=>($entity<0||(int)$r['entities_id']===$entity)&&($f['q']===''||mb_stripos($r['name'],$f['q'])!==false));
            foreach(array_slice($stale,0,200) as $r) echo '<tr><td><a href="'.self::e(self::link((int)$r['id'])).'">'.self::e($r['name']).'</a></td><td>'.self::e($r['entity_name']).'</td><td>'.self::e($r['last_inventory_update']?:'Нет данных').'</td></tr>';
            echo '</tbody></table></div>';
            if(count($stale)>200) echo '<p>Первые 200 из '.count($stale).'; уточните поиск.</p>';
        }
        echo '</div>';
    }
}
