<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../app/service.php';
// Only a direct child obtained from proc_open is eligible for termination.
// No PID read from a stale status file or process-name-wide termination.
function watch_terminate($p):bool {
 $s=proc_get_status($p);if(!$s['running'])return true;
 if(PHP_OS_FAMILY==='Windows'){
  $tool=realpath((getenv('SystemRoot')?:'C:/Windows').'/System32/taskkill.exe');
  if(!$tool)return false;
  $s=proc_get_status($p);if(!$s['running'])return true;
  try{service_run([$tool,'/PID',(string)$s['pid'],'/T','/F'],15);}catch(Throwable $e){error_log('Watchdog termination: '.$e->getMessage());}
 }else{proc_terminate($p,9);}
 for($i=0;$i<30;$i++){if(!proc_get_status($p)['running'])return true;usleep(100000);}return false;
}
function supervise(string $kind,bool $service=false):int {
 $kind=watchdog_kind($kind);$lock=fopen(dirp($kind.'-watch.lock'),'c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))return $service?1:0;
 ini_set('log_errors','1');ini_set('error_log',dirp('logs/'.$kind.'-watch-error.log'));set_time_limit(0);
 $p=null;$exitCode=0;$fail=0;$recoveries=0;$lastReason='';$childPid=0;$lastAt=0;$token='';
 $status=function(string $state,string $detail,int $next=0)use($kind,&$recoveries,&$lastReason,&$childPid,&$lastAt,&$token){watchdog_write($kind.'-watch.json',['version'=>WATCHDOG_BUILD,'at'=>time(),'pid'=>getmypid(),'child_pid'=>$childPid,'child_token'=>$token,'child_at'=>$lastAt,'state'=>$state,'detail'=>$detail,'recoveries'=>$recoveries,'last_reason'=>$lastReason,'retry_in'=>$next]);};
 try{
  if($service){watchdog_clear($kind,'stop');watchdog_clear($kind,'restart');if(function_exists('sapi_windows_set_ctrl_handler'))sapi_windows_set_ctrl_handler(function(int $event)use($kind):void{try{watchdog_request($kind,'stop');}catch(Throwable $e){error_log($e->getMessage());}});}
  while(!watchdog_requested($kind,'stop')){
   // Do not start alongside an old/unmanaged process. Its own lock is authoritative.
   $running=$kind==='worker'?worker_running():watch_child_lock('receiver');
   if($running){$token='';$status('blocked','已有其他程序持有服務鎖；不會重複啟動或強制終止未知程序');sleep(3);continue;}
   watchdog_clear($kind,'restart');if(watchdog_requested($kind,'stop'))break;
   $token=bin2hex(random_bytes(16));$status('starting','準備啟動子程序');$script=realpath(__DIR__.'/'.$kind.'.php');$null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
   $p=proc_open([PHP_BINARY,...(php_ini_loaded_file()?['-c',php_ini_loaded_file()]:[]),'-f',$script,'--','--supervised='.$token],[0=>['file',$null,'r'],1=>['file',$null,'w'],2=>['file',dirp('logs/'.$kind.'-child-stderr.log'),'w']],$pipes,realpath(ROOT),null,['bypass_shell'=>true]);
   $started=hrtime(true);$lastPulse=$started;$seq=0;$lastAt=0;$childPid=0;$reason='';$killAfter=0;$forced=false;$controlSince=null;
   if(!is_resource($p)){$reason='子程序啟動失敗';}else{
    $s=proc_get_status($p);$childPid=(int)$s['pid'];$status('starting','子程序初始化');
    while($s['running']){
     $now=hrtime(true);$pulse=watchdog_read($kind.'-pulse.json');if(watchdog_valid_pulse($pulse,$token,$childPid)&&$pulse['seq']>$seq){$seq=$pulse['seq'];$lastPulse=$now;$lastAt=(int)($pulse['at']??time());}
     $stop=watchdog_requested($kind,'stop');$restart=watchdog_requested($kind,'restart');$age=(int)(($now-$lastPulse)/1000000000);
     if($stop||$restart){$controlSince??=$now;}else{$controlSince=null;}
     $controlExpired=$controlSince!==null&&$now-$controlSince>=WATCHDOG_STOP_GRACE*1000000000;
     if(($controlExpired||$age>=watchdog_timeout($kind))&&$now>=$killAfter){$reason=$controlExpired?'停止／重啟超過 '.WATCHDOG_STOP_GRACE.' 秒寬限':'連續 '.$age.' 秒未更新子程序心跳';$status('recovering',$reason.'；嘗試停止受監督程序樹');if(watch_terminate($p)){$forced=true;$s=proc_get_status($p);break;}$killAfter=hrtime(true)+30000000000;$status('blocked','無法停止受監督程序，不啟動第二份；30 秒後重試');}
     elseif($now>=$killAfter)$status($stop?'stopping':($restart?'restarting':($seq?'running':'starting')),$stop?'人工停止，等待子程序退出':($restart?'已安排重啟，等待目前工作結束':($seq?'心跳正常':'等待首次心跳')));
     sleep(2);$s=proc_get_status($p);
    }
    if(!$s['running']){$exit=$s['exitcode'];proc_close($p);$p=null;if($reason===''){$reason='子程序退出（exit '.$exit.'）';if($kind==='receiver'){$rs=watchdog_read('receiver-status.json');if(($rs['state']??'')==='error')$reason.='：'.($rs['message']??'接收異常');}}}
   }
   $childPid=0;if(watchdog_requested($kind,'stop'))break;
   $manual=watchdog_requested($kind,'restart');if($manual)watchdog_clear($kind,'restart');
   if($manual){$fail=0;$lastReason=$forced?'管理員要求重啟（超過寬限，已停止子程序樹）':'管理員要求重啟';continue;}
   $recoveries++;$lastReason=$reason;$fail=(hrtime(true)-$started>=120000000000)?1:$fail+1;$delay=watchdog_backoff($fail);
   for($left=$delay;$left>0;$left--){if(watchdog_requested($kind,'stop')||watchdog_requested($kind,'restart'))break;$status('retry_wait',$reason.'；自動重新啟動',$left);sleep(1);}
  }
  $status('stopped','已由管理員停止，自動重啟停用');
 }catch(Throwable $e){$exitCode=1;error_log($e->getMessage());try{$status('error',$e->getMessage());}catch(Throwable $ignored){} }
 finally{
  // On unexpected supervisor failure, attempt controlled cleanup; never start another child on failure.
  if(is_resource($p)){try{watchdog_request($kind,'stop');if(watch_terminate($p))proc_close($p);}catch(Throwable $e){error_log('Watchdog cleanup: '.$e->getMessage());}}
  flock($lock,LOCK_UN);fclose($lock);
 }
 return $exitCode;
}
function watch_child_lock(string $kind):bool {$f=fopen(dirp(watchdog_kind($kind).'.lock'),'c');if(!$f)throw new RuntimeException('無法開啟服務鎖');try{$free=flock($f,LOCK_EX|LOCK_NB);if($free)flock($f,LOCK_UN);return !$free;}finally{fclose($f);}}
