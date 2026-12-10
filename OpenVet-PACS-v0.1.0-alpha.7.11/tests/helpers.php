<?php
require __DIR__.'/../app/bootstrap.php';
function check($b,$s){if(!$b)throw new RuntimeException($s);echo "PASS $s\n";}
check(uid('1.2.840.10008.1.2')==='1.2.840.10008.1.2','valid UID');
foreach(['1.02.3','1.2;cmd','../../test','1.2.'] as $x){try{uid($x);throw new RuntimeException('invalid UID accepted');}catch(InvalidArgumentException){}}
check(rangeKey('2026-12-01','2026-12-08')==='20261201-20261208','date range');
check(rangeKey('','')==='','blank date');
check(likeval('a%_\\')==='%a\\%\\_\\\\%','LIKE escaping');
check(ae('OPENVET')==='OPENVET','AE');
check(port('11112')===11112,'port');
check(host('192.168.1.1')==='192.168.1.1','host');
foreach(['@argfile','-help','x & cmd'] as $x){try{host($x);throw new RuntimeException('invalid host accepted');}catch(InvalidArgumentException){}}
echo "PASS rejected invalid UID and host\n";
