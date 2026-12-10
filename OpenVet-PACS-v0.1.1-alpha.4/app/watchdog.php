<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/windows-service.php';
const WATCHDOG_BUILD='0.1.0-alpha.7.11';
const WATCHDOG_STOP_GRACE=20;
function watchdog_kind(string $kind):string {if(!in_array($kind,['worker','receiver'],true))throw new InvalidArgumentException('未知背景服務');return $kind;}
function watchdog_lock_held(string $kind):bool {
 $f=fopen(dirp(watchdog_kind($kind).'-watch.lock'),'c');if(!$f)throw new RuntimeException('無法開啟監督程序鎖');try{$free=flock($f,LOCK_EX|LOCK_NB);if($free)flock($f,LOCK_UN);return !$free;}finally{fclose($f);}
}
function watchdog_read(string $name):array {
 $f=@fopen(dirp($name),'rb');if(!$f)return [];try{if(!flock($f,LOCK_SH|LOCK_NB))return [];return jdecode((string)stream_get_contents($f,16384));}catch(Throwable $e){return [];}finally{fclose($f);}
}
function watchdog_write(string $name,array $data):void {
 $f=@fopen(dirp($name),'c+b');if(!$f)throw new RuntimeException('無法開啟背景服務狀態');
 try{if(!flock($f,LOCK_EX|LOCK_NB))return; $json=jencode($data);if(!ftruncate($f,0)||!rewind($f)||fwrite($f,$json)!==strlen($json)||!fflush($f))throw new RuntimeException('無法寫入背景服務狀態');}finally{fclose($f);}
}
function watchdog_status(string $kind):array {return watchdog_read(watchdog_kind($kind).'-watch.json');}
function watchdog_token(array $args):string {foreach($args as $a)if(preg_match('/^--supervised=([a-f0-9]{32})$/D',$a,$m))return $m[1];return '';}
function watchdog_pulse(string $kind,bool $force=false):void {
 // Only actual supervised CLI children publish liveness; no HTTP refresh fakes a heartbeat.
 if(PHP_SAPI!=='cli')return;$token=watchdog_token($_SERVER['argv']??[]);if($token==='')return;
 static $last=[],$sequence=[];$now=hrtime(true);$kind=watchdog_kind($kind);if($kind==='worker'&&defined('PACS_REMOTE_CHILD'))$kind='remote';elseif($kind==='worker'&&defined('PACS_COMPRESSION_CHILD'))$kind='compression';if(!$force&&isset($last[$kind])&&$now-$last[$kind]<3000000000)return;$last[$kind]=$now;$sequence[$kind]=($sequence[$kind]??0)+1;
 watchdog_write($kind.'-pulse.json',['token'=>$token,'pid'=>getmypid(),'seq'=>$sequence[$kind],'at'=>time()]);
}
function watchdog_flag(string $kind,string $flag):string {if(!in_array($flag,['stop','restart'],true))throw new InvalidArgumentException('未知控制旗標');return dirp(watchdog_kind($kind).'.'.$flag);}
function watchdog_requested(string $kind,string $flag):bool {$f=watchdog_flag($kind,$flag);clearstatcache(true,$f);return is_file($f);}
function watchdog_request(string $kind,string $flag):void {$f=@fopen(watchdog_flag($kind,$flag),'c');if(!$f)throw new RuntimeException('無法寫入背景服務控制旗標');fclose($f);}
function watchdog_clear(string $kind,string $flag):void {if(watchdog_requested($kind,$flag)&&!@unlink(watchdog_flag($kind,$flag)))throw new RuntimeException('無法清除背景服務控制旗標');}
function watchdog_timeout(string $kind):int {return watchdog_kind($kind)==='worker'?300:90;}
function watchdog_backoff(int $failures):int {return min(60,5*(2**min(4,max(0,$failures-1))));}
function watchdog_valid_pulse(array $pulse,string $token,int $pid):bool {return ($pulse['token']??null)===$token&&($pulse['pid']??null)===$pid&&is_int($pulse['seq']??null)&&$pulse['seq']>0;}
function watchdog_child_stop_requested(string $kind):bool {
 if(watchdog_requested($kind,'stop')||watchdog_requested($kind,'restart'))return true;
 if($kind==='worker'&&(defined('PACS_REMOTE_CHILD')||defined('PACS_COMPRESSION_CHILD')))return remote_owner_lost();
 if(PHP_SAPI!=='cli')return false;$token=watchdog_token($_SERVER['argv']??[]);if($token==='')return false;
 // A child must not survive a failed supervisor indefinitely. Never terminate by a PID read from disk.
 if(!watchdog_lock_held($kind))return true;
 $s=watchdog_status($kind);if(array_key_exists('child_token',$s)&&$s['child_token']!==$token&&($s['state']??'')==='blocked')return true;
 return false;
}
function watchdog_active(string $kind):bool { $s=windows_service_state($kind);return in_array($s,['running','starting','stopping','paused','pausing','continuing','unknown'],true)||watchdog_lock_held($kind)||watch_child_is_running($kind);}
function watchdog_start(string $kind):string {return watchdog_control($kind,fn()=>windows_service_action($kind,'start'));}
function watchdog_control(string $kind,callable $fn):mixed {
 $f=fopen(dirp(watchdog_kind($kind).'-control.lock'),'c');if(!$f||!flock($f,LOCK_EX|LOCK_NB)){if(is_resource($f))fclose($f);throw new RuntimeException('背景服務控制正在處理，請重新整理後再試');}
 try{return $fn();}finally{flock($f,LOCK_UN);fclose($f);}
}
function watchdog_stop(string $kind):string {return watchdog_control($kind,function()use($kind){$s=windows_service_state($kind);if(in_array($s,['missing','unsupported'],true)||($s==='stopped'&&(watchdog_lock_held($kind)||watch_child_is_running($kind)))){watchdog_request($kind,'stop');return '已要求舊版背景程序停止；確認所有程序結束後才安裝 Windows Service。';}return windows_service_action($kind,'stop');});}
function watchdog_restart(string $kind):string {return watchdog_control($kind,fn()=>windows_service_action($kind,'restart'));}

function remote_owner_lost():bool {
 $token=watchdog_token($_SERVER['argv']??[]);if($token===''||!watchdog_lock_held('worker')||!worker_running())return true;
 $s=watchdog_status('worker');return isset($s['child_token'])&&$s['child_token']!==$token;
}
function remote_stop_requested():bool {return watchdog_child_stop_requested('worker');}
