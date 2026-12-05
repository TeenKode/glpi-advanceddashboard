<?php
namespace GlpiPlugin\Advanceddashboard;

/** Shared policy for overview, native cards and alerts; history is never erased by filtering. */
final class DiskPolicy
{
    public const CONTEXT = 'plugin:advanceddashboard';
    public static function defaults(): array
    {
        return ['warning'=>85,'high'=>90,'critical'=>95,'critical_gib'=>0,'hide_service'=>true,'excluded'=>[]];
    }
    public static function validate(array $input): array
    {
        $out=self::defaults();
        foreach (['warning','high','critical','critical_gib'] as $key) {
            $v=filter_var($input[$key] ?? $out[$key], FILTER_VALIDATE_INT);
            if ($v===false || $v<0 || $v>($key==='critical_gib'?100000:100)) {
                throw new \InvalidArgumentException('Недопустимое значение порога');
            }
            $out[$key]=$v;
        }
        if ($out['warning']<1 || $out['warning'] >= $out['high'] || $out['high'] >= $out['critical']) {
            throw new \InvalidArgumentException('Пороги должны строго возрастать');
        }
        $out['hide_service']=!empty($input['hide_service']);
        $ids=$input['excluded']??[];
        if (is_string($ids)) $ids=preg_split('/[\s,;]+/',trim($ids),-1,PREG_SPLIT_NO_EMPTY);
        if (!is_array($ids) || count($ids)>5000) throw new \InvalidArgumentException('Некорректный список разделов');
        foreach ($ids as $id) {
            $n=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($n===false) throw new \InvalidArgumentException('Указывайте числовые ID разделов');
            $out['excluded'][]=$n;
        }
        $out['excluded']=array_values(array_unique($out['excluded']));
        return $out;
    }
    public static function load(): array
    {
        if (!class_exists(\Config::class)) return self::defaults();
        $raw=\Config::getConfigurationValue(self::CONTEXT,'disk_policy');
        if (!$raw) return self::defaults();
        try { return self::validate(json_decode($raw,true,16,JSON_THROW_ON_ERROR)); }
        catch (\Throwable) { return self::defaults(); }
    }
    public static function save(array $input): void
    {
        if (!Access::edit()) throw new \RuntimeException('Доступ запрещён');
        \Config::setConfigurationValues(self::CONTEXT,['disk_policy'=>json_encode(self::validate($input),JSON_THROW_ON_ERROR)]);
    }
    public static function service(array $r): bool
    {
        $mount=trim((string)($r['mountpoint']??''));
        if (DiskHistory::isSystemCandidate($mount)) return false;
        return (int)$r['total_mib'] < 1024 || preg_match('/(?:^|[\/\\\\ _-])(?:efi|recovery|oem|system|lenovo_part|msr|reserved)(?:$|[\/\\\\ _-])/i',$mount)===1;
    }
    public static function excluded(array $r,array $policy): bool
    {
        return in_array((int)$r['disk_id'],$policy['excluded'],true) || ($policy['hide_service'] && self::service($r));
    }
    public static function stale(array $r,?int $now=null): bool
    {
        $at=strtotime((string)($r['last_inventory_update']??''));
        $now??=time();
        return $at===false || $at>$now || $at<$now-7*86400;
    }
    /** Keep the existing notification event IDs stable, even when thresholds change. */
    public static function level(array $r,array $policy): int
    {
        $p=DiskHistory::percent((int)$r['total_mib'],(int)$r['free_mib'])??0;
        if ($p >= $policy['critical'] || ($policy['critical_gib']>0 && (int)$r['free_mib'] < $policy['critical_gib']*1024)) return 95;
        return $p >= $policy['high'] ? 90 : ($p >= $policy['warning'] ? 85 : 0);
    }
    public static function labels(array $p): array
    {
        return [0=>'Норма',85=>'Предупреждение ≥'.$p['warning'].'%',90=>'Высокий ≥'.$p['high'].'%',95=>'Критический ≥'.$p['critical'].'%'.($p['critical_gib']?' / <'.$p['critical_gib'].' ГиБ':''),'stale'=>'Устаревшие данные'];
    }
    public static function summarize(array $rows,array $p): array
    {
        $counts=[0=>0,85=>0,90=>0,95=>0,'stale'=>0];
        $pcs=[];
        foreach ($rows as $r) {
            $key=self::stale($r)?'stale':self::level($r,$p);
            $counts[$key]++;
            $id=(int)$r['computer_id'];
            $pcs[$id]??=['fresh'=>false,'level'=>0];
            if ($key!=='stale') {
                $pcs[$id]['fresh']=true;
                $pcs[$id]['level']=max($pcs[$id]['level'],$key);
            }
        }
        $computerCounts=array_fill_keys(array_keys($counts),0);
        foreach ($pcs as $pc) $computerCounts[$pc['fresh']?$pc['level']:'stale']++;
        return ['disks'=>$counts,'computers'=>$computerCounts];
    }
}
