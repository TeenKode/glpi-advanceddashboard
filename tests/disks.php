<?php
declare(strict_types=1);
class CommonDBTM {}
require __DIR__.'/../src/DiskHistory.php';
require __DIR__.'/../src/DiskPolicy.php';
use GlpiPlugin\Advanceddashboard\DiskHistory as D;
function check(bool $value): void { if (!$value) { throw new RuntimeException('disk test failed'); } }
check(D::isSystemCandidate('c:\\'));
check(D::isSystemCandidate('/'));
check(!D::isSystemCandidate('/home'));
check(D::percent(100,5)===95.0);
check(D::percent(0,0)===null);
check(D::percent(100,101)===null);
check(D::level(84.99)===0 && D::level(85)===85 && D::level(90)===90 && D::level(95)===95);
$p=[];
foreach ([0,4,8] as $i) { $p[]=['inventory_at'=>date('Y-m-d H:i:s',1700000000+$i*86400),'total_mib'=>1000,'free_mib'=>100-$i*10]; }
check(D::forecast($p,1700000000+8*86400)===1700000000+10*86400);
check(D::forecast($p,1700000000+16*86400)===null);
$p[0]['total_mib']=2000;
check(D::forecast($p,1700000000+8*86400)===null);
echo "Disk tests passed\n";

use GlpiPlugin\Advanceddashboard\DiskPolicy as P;
$policy=P::defaults();
check(!P::service(['mountpoint'=>'C:','total_mib'=>500]));
check(P::service(['mountpoint'=>'LENOVO_PART','total_mib'=>12000]));
check(P::service(['mountpoint'=>'D:','total_mib'=>180]));
check(!P::service(['mountpoint'=>'D:','total_mib'=>102400]));
check(P::level(['total_mib'=>10000,'free_mib'=>500],$policy)===95);
check(P::excluded(['disk_id'=>4,'mountpoint'=>'D:','total_mib'=>10000],array_replace($policy,['excluded'=>[4]])));
try { P::validate(['warning'=>95,'high'=>90]); check(false); } catch (InvalidArgumentException) {}

define('GLPI_ROOT',__DIR__);
require __DIR__.'/../src/SourceProvider.php';
$columns=['computer_name','free_gib','free_pct','last_inventory_update'];
$rows=[];
foreach ([9.95,0.08,9.89,1,2,3,4,5,6,7,8,9] as $n) $rows[]=['PC-'.$n,$n,10,'2026-12-06'];
$flat=\GlpiPlugin\Advanceddashboard\SourceProvider::sortDiskRanking($columns,$rows,'flat');
$multi=\GlpiPlugin\Advanceddashboard\SourceProvider::sortDiskRanking($columns,$rows,'series');
check(array_column(array_slice($flat,0,10),1)===[0.08,1,2,3,4,5,6,7,8,9]);
check(array_column(array_slice($multi,-10),1)===[9,8,7,6,5,4,3,2,1,0.08]);
echo "Disk ranking limit regression passed\n";
