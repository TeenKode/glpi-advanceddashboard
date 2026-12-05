<?php
declare(strict_types=1);
class CommonDBTM {}
require __DIR__.'/../src/DiskHistory.php';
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
