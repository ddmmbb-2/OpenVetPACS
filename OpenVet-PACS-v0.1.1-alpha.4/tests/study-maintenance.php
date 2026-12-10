<?php
require __DIR__.'/../app/study-maintenance.php';
function check(bool $b,string $msg):void{if(!$b)throw new RuntimeException($msg);echo "PASS $msg\n";}
function rejects(callable $f,string $msg):void{try{$f();}catch(InvalidArgumentException|RuntimeException $e){echo "PASS $msg\n";return;}throw new RuntimeException('Accepted '.$msg);}
function elem(int $g,int $e,string $vr,string $v):string{return pack('vv',$g,$e).$vr.pack('v',strlen($v)).$v;}
function part10(string $ds,string $meta=''):string{return str_repeat("\0",128).'DICM'.elem(2,0,'UL',pack('V',strlen($meta))).$meta.$ds;}
check(maintenance_patient_id('00001234')==='00001234','leading zeros');check(maintenance_patient_id('A-123/4')==='A-123/4','ASCII ID');
foreach(['',' A','A ','A\\B','病歷',str_repeat('A',65),"A\0B"] as $v)rejects(fn()=>maintenance_patient_id($v),'invalid ID '.bin2hex($v));
rejects(fn()=>maintenance_request('user','correct','1.2.3','A','B','',''),'user cannot correct');rejects(fn()=>maintenance_request('user','delete','1.2.3','A','','DELETE',''),'user cannot delete');rejects(fn()=>maintenance_request('guest','correct','1.2.3','A','B','',''),'guest cannot correct');rejects(fn()=>maintenance_request('admin','delete','1.2.3','A','','wrong',''),'confirmation required');
check(maintenance_fingerprint([['uid'=>'1.2','sha'=>'a']])===maintenance_fingerprint([['uid'=>'1.2','sha'=>'b']]),'compression changes do not alter selected scope');check(maintenance_fingerprint([['uid'=>'1.2']])!==maintenance_fingerprint([['uid'=>'1.3']]),'scope change detected');
$f=tempnam(sys_get_temp_dir(),'maint-');try{
 $base=elem(8,0x18,'UI',"1.2.3\0").elem(0x10,0x10,'PN','TEST');$id=elem(0x10,0x20,'LO','1234');$tail=elem(0x10,0x21,'LO','AA').pack('vv',0x7fe0,0x10)."OB\0\0".pack('V',0xffffffff).pack('vvV',0xfffe,0xe000,4).'abcd'.pack('vvV',0xfffe,0xe0dd,0);
 file_put_contents($f,part10($base.$id.$tail));$h=maintenance_dataset_hash($f);check($h===hash('sha256',$base.$tail),'only Patient ID omitted, pixel fragments hashed');
 file_put_contents($f,part10($base.elem(0x10,0x20,'LO','987654').$tail,'meta'));check(maintenance_dataset_hash($f)===$h,'different ID and file meta equivalent');
 file_put_contents($f,part10($base.$tail));check(maintenance_dataset_hash($f)===$h,'missing Patient ID equivalent');
 file_put_contents($f,part10($base.$id.str_replace('abcd','abce',$tail)));check(maintenance_dataset_hash($f)!==$h,'pixel difference detected');
 file_put_contents($f,part10($base.$id.str_replace('AA','BB',$tail)));check(maintenance_dataset_hash($f)!==$h,'issuer difference detected');
 file_put_contents($f,part10($base.$id.$id.$tail));rejects(fn()=>maintenance_dataset_hash($f),'duplicate Patient ID rejected');
 file_put_contents($f,'bad');rejects(fn()=>maintenance_dataset_hash($f),'invalid Part 10 rejected');
}finally{unlink($f);}
