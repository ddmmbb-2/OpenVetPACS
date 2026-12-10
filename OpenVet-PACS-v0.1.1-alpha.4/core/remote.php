<?php
// Network jobs run in a separate process under the existing Worker service.
define('PACS_REMOTE_CHILD',true);
require __DIR__.'/../app/dicom.php';if(PHP_SAPI!=='cli')exit(1);require __DIR__.'/../app/receiver.php';
set_time_limit(0);
if(watchdog_token($argv)===''||remote_stop_requested())exit(1);
$lock=fopen(dirp('remote.lock'),'c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit(1);
ini_set('log_errors','1');ini_set('error_log',dirp('logs/remote-php.log'));
worker_progress('startup','檢查中斷遠端工作');
require_once __DIR__.'/../app/job-recovery.php';recover_interrupted_jobs();
function finish(int $id,string $status,mixed $result):void{sql('UPDATE jobs SET status=?,result=?,updated=CURRENT_TIMESTAMP WHERE id=?',[$status,jencode($result),$id]);}
echo "OpenVet PACS worker started. Ctrl+C to stop (prefer idle).\n";
while(!remote_stop_requested()){clearstatcache();worker_progress('idle','等待遠端工作');$job=sql("SELECT * FROM jobs WHERE status='queued' ORDER BY id LIMIT 1")->fetch();if(!$job){if(in_array('--once',$argv,true))break;sleep(2);continue;}$id=(int)$job['id'];worker_progress('remote','執行遠端工作 #'.$id.' ('.$job['kind'].')，本機收件索引獨立運作');sql("UPDATE jobs SET status='running',updated=CURRENT_TIMESTAMP WHERE id=?",[$id]);$work=dirp('work/'.$id.'-'.bin2hex(random_bytes(5)));mkdirp($work);
 try{$p=jdecode($job['payload']);$n=node((int)$job['node_id']);switch($job['kind']){
 case 'echo':$r=runtool('echoscu',[...netargs($n),host($n['host']),(string)port($n['port'])],$work,45);finish($id,$r['code']===0?'done':'failed',['exit'=>$r['code']]);break;
 case 'find':$rows=queryremote($n,$p,$work);finish($id,'done',$rows);break;
 case 'get':$u=uid($p['uid']);$incoming=$work.'/received';mkdirp($incoming);$r=runtool('getscu',['-v','-S','+B','-od',$incoming,...netargs($n),'-k','0008,0052=STUDY','-k','0020,000D='.$u,host($n['host']),(string)port($n['port'])],$work,(int)cfg()['get_timeout']);
 $counts=['indexed'=>0,'duplicate'=>0,'conflict'=>0,'failed'=>0];$seen=[];$overwrite=preg_match('/overwrit/i',$r['out']."\n".$r['err'])===1;if($r['code']===0&&!$overwrite){foreach(glob($incoming.'/*')?:[] as $f){if(remote_stop_requested())throw new RuntimeException('工作中斷，暫存保留');watchdog_pulse('worker');if(!is_file($f))continue;try{$res=ingest($f,$work,$id,'node:'.$n['id'],$u);$counts[$res]++;if($res==='indexed'||$res==='duplicate')unlink($f);}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();if(remote_stop_requested())throw $e;$counts['failed']++;}}}
 $expected=$p['count']??'';$count=$counts['indexed']+$counts['duplicate'];$counts['exit']=$r['code'];$counts['expected']=$expected;$counts['count_match']=($expected!==''&&ctype_digit((string)$expected))?($count===(int)$expected):null;$counts['overwrite_warning']=$overwrite;$counts['note']='僅數量核對；未驗證 DIMSE 最終狀態及逐 UID 完整性，請人工確認；getscu 同一工作內重複 UID 可能覆寫暫存';finish($id,($r['code']!==0||$overwrite||$counts['failed']||$counts['conflict']||$count===0)?'failed':'review',$counts);break;
 default:throw new RuntimeException('未知工作類型');}
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();if(!remote_stop_requested())finish($id,'failed',['error'=>$e instanceof PDOException?'資料庫錯誤':$e->getMessage()]);else worker_progress('stopping','遠端工作中斷；保留 running 供下次啟動復原');}echo 'Job '.$id.' finished'.PHP_EOL;if(in_array('--once',$argv,true))break;
}
