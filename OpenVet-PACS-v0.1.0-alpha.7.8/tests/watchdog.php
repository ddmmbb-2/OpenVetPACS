<?php
require __DIR__.'/../app/watchdog.php';
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$t=str_repeat('a',32);$pulse=['token'=>$t,'pid'=>42,'seq'=>1,'at'=>123];
check(watchdog_token(['worker.php','--supervised='.$t])===$t,'child token extracted');
check(watchdog_token(['worker.php','--supervised=bad'])==='','invalid token rejected');
check(watchdog_valid_pulse($pulse,$t,42),'matching child heartbeat');
check(!watchdog_valid_pulse($pulse,str_repeat('b',32),42),'previous child heartbeat cannot mask a stall');
check(!watchdog_valid_pulse($pulse,$t,43),'unrelated process heartbeat rejected');
check(!watchdog_valid_pulse(array_replace($pulse,['seq'=>0]),$t,42),'invalid sequence rejected');
check(array_map('watchdog_backoff',[1,2,3,4,5,100])===[5,10,20,40,60,60],'bounded restart backoff');
check(watchdog_timeout('worker')===300&&watchdog_timeout('receiver')===90,'conservative timeout');
try{watchdog_kind('../worker');throw new LogicException('unsafe service name accepted');}catch(InvalidArgumentException $e){echo "PASS unsafe service rejected\n";}

check(windows_service_state_number(4)==='running'&&windows_service_state_number(1)==='stopped'&&windows_service_state_number(3)==='stopping'&&windows_service_state_number(99)==='unknown','SCM numeric states');
