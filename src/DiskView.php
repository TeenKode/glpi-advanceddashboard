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

    public static function chart(array $points): void
    {
        if (!$points) { echo '<p>История пока отсутствует. Дождитесь выполнения автоматического действия и новой инвентаризации.</p>'; return; }
        $first = strtotime($points[0]['inventory_at']);
        $last = strtotime($points[count($points)-1]['inventory_at']);
        $span = max(1,$last-$first);
        echo '<svg viewBox="0 0 660 240" width="100%" role="img" aria-label="История заполненности диска">';
        foreach ([0,50,85,90,95,100] as $p) {
            $y = 205-1.8*$p;
            echo '<line x1="45" y1="'.$y.'" x2="635" y2="'.$y.'" stroke="currentColor" opacity=".20"/>';
            echo '<text x="4" y="'.($y+4).'" font-size="11" fill="currentColor">'.$p.'%</text>';
        }
        $coords = [];
        foreach ($points as $p) {
            $used = DiskHistory::percent((int)$p['total_mib'],(int)$p['free_mib']);
            if ($used === null) { continue; }
            $x = 45+590*(strtotime($p['inventory_at'])-$first)/$span;
            $y = 205-1.8*$used;
            $coords[] = sprintf('%.2F,%.2F',$x,$y);
            echo '<circle cx="'.sprintf('%.2F',$x).'" cy="'.sprintf('%.2F',$y).'" r="2.5" fill="#3275c4"><title>'
                .self::e($p['inventory_at'].' — '.round($used,1).'%').'</title></circle>';
        }
        echo '<polyline fill="none" stroke="#3275c4" stroke-width="2" points="'.implode(' ',$coords).'"/>';
        echo '<text x="45" y="228" fill="currentColor" font-size="11">'.self::e(date('Y-m-d',$first)).'</text>';
        if ($first !== $last) { echo '<text x="635" y="228" text-anchor="end" fill="currentColor" font-size="11">'.self::e(date('Y-m-d',$last)).'</text>'; }
        echo '</svg>';
        $forecast = DiskHistory::forecast($points,time());
        echo '<p>Оценка исчерпания: '.($forecast ? self::e(date('Y-m-d',$forecast)).' (линейный прогноз, не гарантия)' : 'недостаточно данных / нет устойчивого снижения').'</p>';
        echo '<details><summary>Последние измерения</summary><table class="table"><thead><tr><th>Инвентаризация</th><th>Свободно, ГиБ</th><th>Занято, %</th></tr></thead><tbody>';
        foreach (array_slice(array_reverse($points),0,30) as $p) {
            echo '<tr><td>'.self::e($p['inventory_at']).'</td><td>'.round($p['free_mib']/1024,2).'</td><td>'.round(DiskHistory::percent((int)$p['total_mib'],(int)$p['free_mib']),2).'</td></tr>';
        }
        echo '</tbody></table></details>';
    }

    public static function render(int $computer = 0, int $days = 30, int $disk = 0, bool $system = false, int $entity = -1): void
    {
        Access::requireRead();
        $rows = DiskHistory::current($computer);
        echo '<div class="container-xl"><h2>Мониторинг дисков</h2><p>Данные последней инвентаризации GLPI. Системные разделы определяются приблизительно: C: (Windows) и / (Linux). Пороги занятости: 85%, 90%, 95%. Инвентаризация старше 7 дней считается устаревшей.</p>';
        if ($computer === 0) {
            $entities = [];
            foreach ($rows as $r) { $entities[(int)$r['entities_id']] = $r['entity_name']; }
            asort($entities);
            echo '<form method="get" class="mb-3"><label>Подразделение <select name="disk_entity" class="form-select"><option value="-1">Все</option>';
            foreach ($entities as $id=>$name) {
                echo '<option value="'.$id.'"'.($id===$entity?' selected':'').'>'.self::e($name ?: $id).'</option>';
            }
            echo '</select></label> <label><input type="checkbox" name="system" value="1"'.($system?' checked':'').'> Только предполагаемые системные разделы</label> <button class="btn btn-primary">Показать</button></form>';
        }
        $counts = [0=>0,85=>0,90=>0,95=>0,'stale'=>0];
        $rows = array_values(array_filter($rows,static fn($r)=>($entity<0 || (int)$r['entities_id']===$entity) && (!$system || DiskHistory::isSystemCandidate((string)$r['mountpoint']))));
        foreach ($rows as $r) {
            $stale = !$r['last_inventory_update'] || strtotime($r['last_inventory_update']) < time()-7*86400;
            $counts[$stale?'stale':DiskHistory::level(DiskHistory::percent((int)$r['total_mib'],(int)$r['free_mib']))]++;
        }
        echo '<div class="row mb-3">';
        foreach ([0=>'Менее 85%',85=>'85–90%',90=>'90–95%',95=>'95% и более','stale'=>'Устаревшие данные'] as $k=>$label) {
            echo '<div class="col"><div class="card p-2"><span>'.self::e($label).'</span><strong class="fs-2">'.$counts[$k].'</strong></div></div>';
        }
        echo '</div><div class="mb-3" aria-label="Распределение заполненности дисков">';
        foreach ([0=>'Менее 85%',85=>'85–90%',90=>'90–95%',95=>'95% и более','stale'=>'Устаревшие данные'] as $k=>$label) {
            echo '<div class="d-flex align-items-center gap-2 mb-1"><span>'.self::e($label).'</span><progress class="flex-grow-1" max="'.max(1,count($rows)).'" value="'.$counts[$k].'"></progress><span>'.$counts[$k].'</span></div>';
        }
        echo '</div><table class="table table-striped"><thead><tr><th>Компьютер</th><th>Подразделение</th><th>Раздел</th><th>Всего, ГиБ</th><th>Свободно, ГиБ</th><th>Занято</th><th>Инвентаризация</th></tr></thead><tbody>';
        foreach (array_slice($rows,0,1000) as $r) {
            $used = DiskHistory::percent((int)$r['total_mib'],(int)$r['free_mib']);
            $stale = !$r['last_inventory_update'] || strtotime($r['last_inventory_update']) < time()-7*86400;
            $level = DiskHistory::level($used);
            $color = $stale ? 'secondary' : ($level>=90?'danger':($level===85?'warning':'success'));
            echo '<tr><td><a href="'.self::e(self::link((int)$r['computer_id'],(int)$r['disk_id'],$days)).'">'.self::e($r['computer_name']).'</a></td><td>'.self::e($r['entity_name']).'</td><td>'.self::e($r['mountpoint']).'</td><td>'.round($r['total_mib']/1024,2).'</td><td>'.round($r['free_mib']/1024,2).'</td><td><span class="badge bg-'.$color.' text-white">'.round($used,1).'%'.($stale?' (уст.)':'').'</span></td><td>'.self::e($r['last_inventory_update']).'</td></tr>';
        }
        echo '</tbody></table>';
        if (count($rows)>1000) { echo '<p>Показаны первые 1000 разделов; используйте фильтр подразделения.</p>'; }
        if ($computer > 0) {
            foreach ($rows as $r) {
                if ($disk && (int)$r['disk_id']!==$disk) { continue; }
                echo '<section class="card p-3 mb-3"><h3>'.self::e($r['mountpoint']).'</h3><p>';
                foreach ([7,30,90,365] as $d) {
                    echo '<a class="btn btn-sm '.($d===$days?'btn-primary':'btn-outline-primary').'" href="'.self::e(self::link($computer,(int)$r['disk_id'],$d)).'">'.$d.' дн.</a> ';
                }
                echo '</p>';
                self::chart(DiskHistory::history($computer,(int)$r['disk_id'],$days));
                echo '</section>';
            }
        } else {
            echo '<h3>Компьютеры без свежей инвентаризации</h3><table class="table"><thead><tr><th>Компьютер</th><th>Подразделение</th><th>Последняя инвентаризация</th></tr></thead><tbody>';
            $stale = array_filter(DiskHistory::staleComputers(),static fn($r)=>$entity<0 || (int)$r['entities_id']===$entity);
            // entity_id is included by the data layer.
            foreach (array_slice($stale,0,1000) as $r) {
                echo '<tr><td><a href="'.self::e(self::link((int)$r['id'])).'">'.self::e($r['name']).'</a></td><td>'.self::e($r['entity_name']).'</td><td>'.self::e($r['last_inventory_update'] ?: 'Нет данных').'</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }
}
