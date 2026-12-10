<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/receiver.php';
$lock=fopen(dirp('receiver.lock'),'c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit(1);
function status_write(string $state,string $message):void {file_put_contents(dirp('receiver-status.json'),jencode(['state'=>$state,'message'=>$message,'at'=>time()]),LOCK_EX);}
set_time_limit(0);watchdog_pulse('receiver',true);
$p=null;$folder='';$failed=false;
try{
 receive_schema();$c=receive_setting();
 if(disk_free_space(dirp())<cfg()['min_free_bytes'])throw new RuntimeException('磁碟剩餘容量不足');
 $folder=dirp('incoming/scp-'.bin2hex(random_bytes(12)));mkdirp($folder);$folder=process_directory($folder);
 // Normal mode logs exact filenames and checks command/dataset UID. Same transfer syntax, no lossy re-encoding.
 $args=[toolpath('storescp'),'-v','--single-process','+uf','-fe','.dcm','-aet',ae($c['ae']),'-od',$folder,'-ta','20','-td','60',(string)port($c['port'])];
 $p=proc_open($args,[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['file',$folder.'/stdout.log','w'],2=>['file',$folder.'/receive.log','w']],$pipes,$folder,null,['bypass_shell'=>true]);if(!is_resource($p))throw new RuntimeException('storescp 啟動失敗');
 usleep(600000);$s=proc_get_status($p);if(!$s['running'])throw new RuntimeException('storescp 無法監聽：請檢查 PORT 是否占用、工具版本與私有收件日誌');status_write('running','程序運行中；C-ECHO 尚須實測');
 while(true){watchdog_pulse('receiver');clearstatcache();$s=proc_get_status($p);if(!$s['running'])throw new RuntimeException('storescp 已異常退出，請檢查私有收件日誌');
 if(watchdog_child_stop_requested('receiver')){status_write('stopping','停止接收；傳輸中的檔案保留待核對');break;}
 if(disk_free_space($folder)<cfg()['min_free_bytes'])throw new RuntimeException('磁碟容量低於保留值，停止接收');
 // Info-level logs are advisory, not a reason to stop accepting images. Disk guard remains active.
 usleep(250000);
 }
}catch(Throwable $e){$failed=true;status_write('error',$e->getMessage());}
finally{if(is_resource($p)){ $s=proc_get_status($p);if($s['running'])proc_terminate($p);proc_close($p); }if(watchdog_child_stop_requested('receiver')){if((receiver_status()['state']??'')!=='error')status_write('stopped','接收程序已停止');}flock($lock,LOCK_UN);fclose($lock);}
exit($failed?1:0);
