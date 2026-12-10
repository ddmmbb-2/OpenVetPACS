<?php
// Independent child of the existing Worker Windows Service. Never modifies DIMSE.
define('PACS_COMPRESSION_CHILD',true);
require __DIR__.'/../app/dicom.php';if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../app/service.php';
require_once __DIR__.'/../app/study-maintenance.php';
if(watchdog_token($argv)===''||watchdog_child_stop_requested('worker'))exit(1);
$lock=fopen(dirp('compression.lock'),'c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit(1);
set_time_limit(0);ini_set('log_errors','1');ini_set('error_log',dirp('logs/compression-php.log'));
compression_schema();share_schema();maintenance_schema();sql("UPDATE study_maintenance SET state='queued',detail='前次程序中斷，重新核對' WHERE state='running'");sql("UPDATE compression_records SET state='queued',detail='前次程序中斷，重新核對' WHERE state='running'");
while(!watchdog_child_stop_requested('worker')){
 clearstatcache();watchdog_pulse('worker');
 try{compression_cleanup();maintenance_cleanup();$did=maintenance_tick();if(!$did)$did=compression_tick();}catch(Throwable $e){error_log('Compression cycle error: '.$e->getMessage());$did=false;}
 if(!$did)sleep(2);
}
