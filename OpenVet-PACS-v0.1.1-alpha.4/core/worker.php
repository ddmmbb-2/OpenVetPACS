<?php
require __DIR__.'/../app/dicom.php';if(PHP_SAPI!=='cli')exit(1);require __DIR__.'/../app/receiver.php';
require_once __DIR__.'/supervise.php';require_once __DIR__.'/remote-manager.php';
set_time_limit(0);
$lock=fopen(dirp('worker.lock'),'c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){fwrite(STDERR,"Worker already running\n");exit(1);}
ini_set('log_errors','1');ini_set('error_log',dirp('logs/worker-php.log'));
worker_progress('startup','啟動獨立收件掃描');receive_schema();
$remote=new RemoteManager(watchdog_token($argv));$compression=new RemoteManager(watchdog_token($argv),'compression');
try{
 while(!watchdog_child_stop_requested('worker')){
  clearstatcache();file_put_contents(dirp('worker.heartbeat'),(string)time(),LOCK_EX);$remote->tick();$compression->tick();
  worker_progress('scan','掃描暫存影像（不等待遠端工作）');$didReceive=false;
  try{$didReceive=receipt_process();worker_progress('idle',$didReceive?'已完成一筆收件核對':'掃描完成，等待下一輪');}catch(Throwable $e){worker_progress('scan_error',$e->getMessage());error_log('C-STORE scan failed: '.$e->getMessage());}
  if(in_array('--once',$argv,true))break;if(!$didReceive)sleep(2);
 }
}finally{$remote->stop();$compression->stop();worker_progress('stopped','已正常停止');}
