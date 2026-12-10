<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
function windows_service_id(string $kind):string {
 $root=realpath(ROOT);if(!$root)throw new RuntimeException('無法取得專案路徑');
 return 'OpenVetPACS'.ucfirst(watchdog_kind($kind)).substr(hash('sha256',strtolower(str_replace('\\','/',$root))),0,12);
}
function windows_sc(array $args):array {
 if(PHP_OS_FAMILY!=='Windows')throw new RuntimeException('Windows Service 僅支援 Windows');
 $sc=realpath((getenv('SystemRoot')?:'C:/Windows').'/System32/sc.exe');if(!$sc)throw new RuntimeException('找不到 Windows sc.exe');
 return service_run([$sc,...$args],8);
}
function windows_service_state(string $kind):string {
 if(PHP_OS_FAMILY!=='Windows')return 'unsupported';
 try{$r=windows_sc(['query',windows_service_id($kind)]);if($r['code']===1060)return 'missing';if($r['code']!==0)return 'unknown';
 // SCM states are numeric; do not infer health from a translated status word.
 if(preg_match('/^\s*STATE\s*:\s*([1-7])\b/im',$r['out'],$m))return windows_service_state_number((int)$m[1]);
 // sc query output puts TYPE and STATE on the first two numeric lines.
 if(preg_match_all('/^\s*[^:\r\n]+:\s*(\d+)\b/m',$r['out'],$m)>=2)return windows_service_state_number((int)$m[1][1]);
 return 'unknown';}catch(Throwable $e){return 'unknown';}
}
function windows_service_state_number(int $n):string {return [1=>'stopped',2=>'starting',3=>'stopping',4=>'running',5=>'continuing',6=>'pausing',7=>'paused'][$n]??'unknown';}
function windows_service_label(string $s):string {return ['unsupported'=>'非 Windows','missing'=>'尚未安裝','unknown'=>'無法查詢（請檢查 SCM 權限）','stopped'=>'已停止','starting'=>'啟動中','stopping'=>'停止中','running'=>'已啟動','paused'=>'暫停','continuing'=>'繼續中','pausing'=>'暫停中'][$s]??$s;}
function windows_service_action(string $kind,string $action):string {
 if(!in_array($action,['start','stop','restart'],true))throw new InvalidArgumentException('未知服務操作');
 $kind=watchdog_kind($kind);$state=windows_service_state($kind);
 if($state==='missing'||$state==='unsupported')throw new RuntimeException('請先在主機安裝 Windows Service（service/install-services.cmd）');
 if($state==='unknown')throw new RuntimeException('無法查詢 Windows Service，請檢查 WEB 執行帳號服務權限');
 if($action==='restart'&&$state==='running'){
  // Restart only the child in normal operation; independent listener remains intact.
  $ws=watchdog_status($kind);
  if(watchdog_lock_held($kind)&&($ws['version']??'')===WATCHDOG_BUILD&&abs(time()-(int)($ws['at']??0))<=15){
   if(watchdog_requested($kind,'stop'))throw new RuntimeException('服務停止中，請稍後重新整理');
   watchdog_request($kind,'restart');return '已要求重新啟動；正常退出或 20 秒寬限後由監督程序復原，請重新整理確認新版心跳。';
  }
  // A failed supervisor needs SCM intervention, not a stale PID kill from WEB.
  $r=windows_sc(['stop',windows_service_id($kind)]);if($r['code']!==0&&$r['code']!==1062)throw new RuntimeException('SCM 停止失敗（'.$r['code'].'），請檢查服務權限或 Windows 事件紀錄');
  return '監督程序無有效回報，已要求 Windows 停止整個服務；確認已停止後按啟動。未確認停止前不啟動第二份。';
 }
 if($action==='stop'&&$state==='stopped')return 'Windows Service 已停止';
 if($action!=='stop'&&$state==='running')return 'Windows Service 已啟動，請確認子程序心跳';
 if(!in_array($state,['running','stopped'],true))return 'Windows Service 正在轉換狀態，請重新整理後再操作';
 if($action!=='stop'&&(watchdog_lock_held($kind)||watch_child_is_running($kind)))throw new RuntimeException('仍有背景程序持有鎖，請先停止舊版或確認主機殘留程序');
 $cmd=$action==='stop'?'stop':'start';$r=windows_sc([$cmd,windows_service_id($kind)]);
 if($r['code']!==0&&!($cmd==='stop'&&$r['code']===1062)&&!($cmd==='start'&&$r['code']===1056))throw new RuntimeException('Windows Service '.$cmd.' 失敗（'.$r['code'].'）；5 表示權限不足，請檢查服務 ACL 與事件紀錄');
 return '已向 Windows 提交'.($cmd==='stop'?'停止':'啟動').'要求，請重新整理確認實際狀態。';
}
function watch_child_is_running(string $kind):bool {return $kind==='worker'?worker_running():receiver_running();}
