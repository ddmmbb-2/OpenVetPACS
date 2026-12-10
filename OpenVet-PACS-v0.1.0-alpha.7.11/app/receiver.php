<?php
declare(strict_types=1);
require_once __DIR__.'/service.php';
require_once __DIR__.'/local.php';
require_once __DIR__.'/compression.php';
function receive_schema():void {
 compression_schema();
 db()->exec("CREATE TABLE IF NOT EXISTS receipts(path TEXT PRIMARY KEY, sop_uid TEXT NOT NULL, state TEXT NOT NULL DEFAULT 'queued', detail TEXT NOT NULL DEFAULT '', created TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP); CREATE INDEX IF NOT EXISTS receipts_state ON receipts(state,created); CREATE INDEX IF NOT EXISTS instances_sha256 ON instances(sha256); CREATE TABLE IF NOT EXISTS receipt_retry_state(path TEXT PRIMARY KEY, attempts INTEGER NOT NULL DEFAULT 0, next_at INTEGER NOT NULL DEFAULT 0); CREATE TABLE IF NOT EXISTS receipt_observations(path TEXT PRIMARY KEY, bytes INTEGER NOT NULL, mtime INTEGER NOT NULL, stable_since INTEGER NOT NULL);");
}
function receive_setting():array {
 $raw=sql("SELECT value FROM settings WHERE key='receiver_config'")->fetchColumn();
 return receiver_config($raw?jdecode($raw):['ae'=>cfg()['dicom_ae'],'port'=>cfg()['dicom_port'],'ip'=>'']);
}
function ipv4(string $v):string {if(!filter_var($v,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))throw new InvalidArgumentException('請輸入有效 IPv4 位址');return $v;}
function receiver_running():bool { $f=fopen(dirp('receiver.lock'),'c');if(!$f)throw new RuntimeException('無法開啟接收程序鎖');$free=flock($f,LOCK_EX|LOCK_NB);if($free)flock($f,LOCK_UN);fclose($f);return !$free; }
function receiver_status():array {return watchdog_read('receiver-status.json');}
// The IP is only a display hint. Legacy sources/confirmed fields never gate the listener.
function receiver_config(array $c):array {
 $ip=trim((string)($c['ip']??''));
 return ['ae'=>ae((string)$c['ae']),'port'=>port($c['port']),'ip'=>$ip===''?'':ipv4($ip)];
}
function receiver_save(string $a,string $p,string $ip):void {
 if(watchdog_active('receiver'))throw new RuntimeException('請先停止 DICOM 接收服務及自動監督');
 $c=receiver_config(['ae'=>$a,'port'=>$p,'ip'=>$ip]);
 sql("INSERT INTO settings(key,value) VALUES('receiver_config',?) ON CONFLICT(key) DO UPDATE SET value=excluded.value",[jencode($c)]);
}
function receiver_start():string {
 receive_setting();toolpath('storescp');toolpath('dcmdump');
 if(!watchdog_active('worker'))worker_start();return watchdog_start('receiver');
}
function receiver_restart():string {return watchdog_restart('receiver');}
function receiver_stop():string {return watchdog_stop('receiver');}
// Keep the exact request UID and filename, and require a completed association.
// Debug dumps may prefix each line with D: or only the first line (logger layout).
function receipt_name(string $name):bool {return (bool)preg_match('/^[A-Za-z0-9_-][A-Za-z0-9_.-]*\.dcm$/Di',$name);}
function receipt_evidence(string $log):array {
 $fh=@fopen($log,'rb');if(!$fh)return [];$out=[];$active=false;$bad=false;$warn=false;$request='';$name='';$rsp=false;$rspUid='';$success=false;
 // In single-process normal mode a subsequent request or release proves that
 // the previous synchronous save/response returned. Never wait for the entire study.
 $commit=function()use(&$out,&$bad,&$warn,&$request,&$name,&$rsp,&$rspUid,&$success){
  if(!$bad&&$name!==''&&$request!==''&&(!$rsp || ($success&&($rspUid===''||$rspUid===$request))))$out[$name]=$request;
 };
 $reset=function()use(&$bad,&$warn,&$request,&$name,&$rsp,&$rspUid,&$success){$bad=$warn=$rsp=$success=false;$request=$name=$rspUid='';};
 try{while(($line=fgets($fh,65536))!==false){if(!str_ends_with($line,"\n"))break;$line=trim($line);
 // Accept DCMTK's standard severity prefixes, including indented multiline output.
 if(preg_match('/^I:\s*Association Received(?:\b.*)?$/iD',$line)){$active=true;$reset();continue;}if(!$active)continue;
 if(preg_match('/^I:\s*Received Store Request(?:\s|$)/i',$line)){$commit();$reset();continue;}
 if(preg_match('/^I:\s*Association Release(?:\s*\(.*\))?$/iD',$line)){$commit();$active=false;$reset();continue;}
 if(preg_match('/Association Aborted|aborting association/i',$line)){$active=false;$reset();continue;}
 if(preg_match('/^[EF]:/',$line))$bad=true;
 if(preg_match('/^W:/',$line)&&!preg_match('/^W:\s*DcmFileFormat::validateMetaInfo\(\) Meta Information Header is not updated!?$/D',$line)){
  if(preg_match('/overwrite|already exists|cannot write|fail|abort|truncat|corrupt|invalid|mismatch/i',$line))$bad=true;else $warn=true;
 }
 if(preg_match('/^(?:D:\s*)?Message Type\s*:\s*C-STORE RSP\s*$/iD',$line)){$rsp=true;continue;}
 if(preg_match('/^(?:D:\s*)?Affected SOP Instance UID\s*:\s*([0-9.]+)\s*$/D',$line,$m)){try{if($rsp)$rspUid=uid($m[1]);elseif($name==='')$request=uid($m[1]);}catch(Throwable $e){$bad=true;}continue;}
 if($rsp&&preg_match('/^(?:D:\s*)?DIMSE Status\s*:\s*(?:0x)?([0-9a-f]{4})(?:\s*[: ].*)?$/iD',$line,$m)){$success=strtolower($m[1])==='0000';if(!$success)$bad=true;continue;}
 if(preg_match('/^I:\s*storing DICOM file:\s*(.+)$/Di',$line,$m)){$f=basename(str_replace('\\','/',trim($m[1],'"')));if($name!==''||$request===''||!receipt_name($f))$bad=true;else $name=$f;continue;}
 }}finally{fclose($fh);}return $out;
}
function receipt_folders():array {
 $folders=[];foreach(glob(dirp('incoming/scp-*'),GLOB_ONLYDIR)?:[] as $folder)if(preg_match('/^scp-[a-f0-9]{24}$/D',basename($folder))&&!is_link($folder))$folders[]=$folder;return $folders;
}
// Source names are generated by storescp, not supplied by the web client.
function receipt_file(string $rel):string {
 $parts=explode('/',$rel);if(count($parts)!==3||$parts[0]!=='incoming'||!preg_match('/^scp-[a-f0-9]{24}$/D',$parts[1])||!receipt_name($parts[2]))throw new RuntimeException('收件路徑異常');
 $f=dirp($rel);if(!is_file($f)||is_link($f)||is_link(dirname($f)))throw new RuntimeException('收件檔案缺失或路徑異常');return $f;
}
function receipt_paths():array {
 $paths=[];foreach(receipt_folders() as $folder)foreach(new FilesystemIterator($folder,FilesystemIterator::SKIP_DOTS) as $item){$name=$item->getFilename();if($item->isFile()&&!$item->isLink()&&receipt_name($name))$paths[]='incoming/'.basename($folder).'/'.$name;}return $paths;
}
// Time measured from our own observations, not from the file's clock. A future
// mtime (clock skew, filesystem timestamp semantics) cannot block intake forever.
const RECEIPT_QUIET_SECONDS=10;
function receipt_stable(array $previous,array $current,int $now):bool {
 return $current['size']>0&&$previous['size']===$current['size']&&$previous['mtime']===$current['mtime']&&$now-$previous['at']>=RECEIPT_QUIET_SECONDS;
}
function receipt_observe(?array $previous,array $current,int $now):array {
 if(!$previous||$previous['size']!==$current['size']||$previous['mtime']!==$current['mtime']||$previous['at']>$now)return ['size'=>$current['size'],'mtime'=>$current['mtime'],'at'=>$now];
 return $previous;
}
function receipt_scan():array {
 $ready=[];$paths=receipt_paths();$known=[];$observed=[];
 foreach(sql("SELECT path,state,sop_uid FROM receipts WHERE state NOT IN ('indexed','duplicate','conflict')")->fetchAll() as $r)$known[$r['path']]=$r;
 foreach(sql('SELECT path,bytes,mtime,stable_since FROM receipt_observations')->fetchAll() as $o)$observed[$o['path']]=['size'=>(int)$o['bytes'],'mtime'=>(int)$o['mtime'],'at'=>(int)$o['stable_since']];
 // No log parsing in the intake path. The actual dataset and its File Meta are
 // validated independently; old log format/encoding/errors must never stall scans.
 foreach($paths as $rel){if(PHP_SAPI==='cli'&&watchdog_child_stop_requested('worker'))return [];watchdog_pulse('worker');$f=dirp($rel);clearstatcache(true,$f);$st=@stat($f);$now=time();
  if(!isset($known[$rel]))sql("INSERT INTO receipts(path,sop_uid,state,detail) VALUES(?,'','waiting','已發現暫存檔，等待自動核對') ON CONFLICT(path) DO UPDATE SET state='waiting',detail='先前已索引但暫存仍存在，重新核對清理',updated=CURRENT_TIMESTAMP WHERE receipts.state IN ('indexed','duplicate')",[$rel]);
  if(!$st){sql('DELETE FROM receipt_observations WHERE path=?',[$rel]);sql("UPDATE receipts SET state='waiting',detail='檔案暫時無法取得大小或修改時間；將自動重試' WHERE path=? AND state IN ('waiting','queued','review')",[$rel]);continue;}
  $cur=['size'=>(int)$st['size'],'mtime'=>(int)$st['mtime']];$prev=$observed[$rel]??null;$obs=receipt_observe($prev,$cur,$now);
  if($obs!==$prev)sql('INSERT INTO receipt_observations(path,bytes,mtime,stable_since) VALUES(?,?,?,?) ON CONFLICT(path) DO UPDATE SET bytes=excluded.bytes,mtime=excluded.mtime,stable_since=excluded.stable_since',[$rel,$obs['size'],$obs['mtime'],$obs['at']]);
  if($prev!==null&&$obs===$prev&&receipt_stable($obs,$cur,$now)){$ready[$rel]=true;sql("UPDATE receipts SET state='queued',detail='檔案已穩定，等待完整解析',updated=CURRENT_TIMESTAMP WHERE path=? AND state='waiting'",[$rel]);}
  else{$age=max(0,$now-$obs['at']);$detail=$cur['size']===0?'空檔案，等待資料寫入':'檔案已連續未變動 '.$age.' / '.RECEIPT_QUIET_SECONDS.' 秒；自動處理';sql("UPDATE receipts SET detail=? WHERE path=? AND state='waiting'",[$detail,$rel]);}
 }
 foreach(array_diff_key($observed,array_fill_keys($paths,true)) as $rel=>$unused)sql('DELETE FROM receipt_observations WHERE path=?',[$rel]);
 return $ready;
}
function receipt_inventory():array {
 $result=['total'=>0,'untracked'=>0,'waiting'=>0,'queued'=>0,'review'=>0,'conflict'=>0,'cleanup'=>0,'files'=>[]];
 foreach(receipt_paths() as $rel){$r=sql('SELECT state,detail,sop_uid FROM receipts WHERE path=?',[$rel])->fetch();$state=$r['state']??'untracked';$key=in_array($state,['untracked','waiting','queued','review','conflict'],true)?$state:'cleanup';$result['total']++;$result[$key]++;if(count($result['files'])<200)$result['files'][]=['path'=>$rel,'state'=>$key,'bytes'=>@filesize(dirp($rel))?:0,'detail'=>$r['detail']??'Worker 尚未掃描此檔案','uid'=>$r['sop_uid']??''];}return $result;
}
function receipt_pending_count():int {return receipt_inventory()['total'];}
function receipt_retry_all():int {
 // Only server-generated private spool paths are eligible. Worker still checks stability and structure.
 $n=0;foreach(receipt_paths() as $rel){$n+=sql("INSERT INTO receipts(path,sop_uid,state,detail) VALUES(?,'','waiting','重新安排自動核對') ON CONFLICT(path) DO UPDATE SET state='waiting',detail=excluded.detail,updated=CURRENT_TIMESTAMP WHERE receipts.state IN ('waiting','queued','review','recovery_failed','recovery')",[$rel])->rowCount();sql('DELETE FROM receipt_retry_state WHERE path=?',[$rel]);}return $n;
}
function receipt_retry_delay(int $attempt):int {return [1=>10,2=>30,3=>120,4=>300][$attempt]??1800;}
function receipt_full_check(string $file,string $work):string {
 // Read the entire data set (including long values); no pixel transcoding or original modification.
 $r=runtool('dcmdump',['+M','-E','+fo','-Un','+P','0008,0018','+P','0028,0010','+P','0028,0011','+P','7fe0,0010','+P','7fe0,0008','+P','7fe0,0009','+P','0028,7fe0',$file],$work,300);
 return receipt_full_result($r);
}
function receipt_full_result(array $r):string {
 if($r['code']!==0||preg_match('/^\s*(?:E|F):/m',$r['err'])||preg_match('/^\s*W:.*(?:premature end|unexpected end|truncated|cannot read|not enough bytes)/im',$r['err']))throw new RuntimeException('DICOM 完整解析失敗（exit '.$r['code'].'）；診斷 '.$r['log']);
 if(!preg_match('/\(0008,0018\)\s+UI\s+\[([0-9.]+)\]/i',$r['out'],$m))throw new RuntimeException('DICOM 缺少可解析的 SOP UID');
 // Image objects with Rows/Columns need actual pixel data (or a referenced pixel provider).
 if(preg_match('/\(0028,001[01]\)\s+US\s+[1-9][0-9]*/i',$r['out'])&&!preg_match('/\(7fe0,(?:0010|0008|0009)\)|\(0028,7fe0\)/i',$r['out']))throw new RuntimeException('影像缺少 Pixel Data，保留待核對');
 return uid($m[1]);
}
// A byte-identical copy of an already indexed and verified file is a duplicate,
// regardless of the receiver-generated filename. Never infer this from file size.
function receipt_exact_duplicate(string $sha,int $bytes):?array {
 $old=sql('SELECT i.* FROM instances i LEFT JOIN compression_records c ON c.uid=i.uid WHERE (i.sha256=? AND i.bytes=?) OR (c.original_sha=? AND c.original_bytes=?) LIMIT 1',[$sha,$bytes,$sha,$bytes])->fetch();
 if(!$old)return null;
 try{instance_file($old,true);}catch(RuntimeException $e){return null;} // fall back to normal validation/repair
 return $old;
}
function receipt_process():bool {
 $ready=receipt_scan();if(!$ready||watchdog_child_stop_requested('worker'))return false;
 // Failed files retry automatically with backoff (including file locks and disk shortages).
 $rows=sql("SELECT r.*,COALESCE(t.attempts,0) AS attempts FROM receipts r LEFT JOIN receipt_retry_state t ON t.path=r.path WHERE r.state IN ('queued','review','recovery','recovery_failed') AND COALESCE(t.next_at,0)<=CAST(? AS INTEGER) ORDER BY CASE WHEN r.state='queued' THEN 0 ELSE 1 END,r.created,r.path",[time()])->fetchAll();$r=null;foreach($rows as $candidate)if(isset($ready[$candidate['path']])){$r=$candidate;break;}if(!$r)return false;
 $rel=$r['path'];worker_progress('receipt','正在驗證並索引收件：'.basename($rel));$work=dirp('work/scp-'.bin2hex(random_bytes(8)));$snapshot=null;
 try{$f=receipt_file($rel);mkdirp($work);clearstatcache(true,$f);$before=hash_file('sha256',$f);if(!$before)throw new RuntimeException('暫存檔暫時無法讀取');
  $old=receipt_exact_duplicate($before,(int)filesize($f));
  if($old){
   $expected=$old['uid'];$res='duplicate';$detail='已存在：SHA-256 與正式影像完全一致，略過重複解析及儲存';
   sql('UPDATE receipts SET sop_uid=? WHERE path=?',[$expected,$rel]);
  }else{
  // Use a private snapshot, so the validated content is exactly the content indexed.
  $snapshot=$work.'/verify.dcm';$free=disk_free_space($work);if($free===false||$free-filesize($f)<cfg()['min_free_bytes'])throw new RuntimeException('暫存磁碟容量不足');
  if(!copy($f,$snapshot)||hash_file('sha256',$snapshot)!==$before||hash_file('sha256',$f)!==$before)throw new RuntimeException('收件仍在寫入或檔案暫時不可讀');
  $expected=receipt_full_check($snapshot,$work);$logMismatch=$r['sop_uid']!==''&&$r['sop_uid']!==$expected;
  if(hash_file('sha256',$f)!==$before)throw new RuntimeException('核對期間檔案發生變動');
  sql('UPDATE receipts SET sop_uid=? WHERE path=?',[$expected,$rel]);
  $res=ingest($snapshot,$work,0,'c-store',null,$expected,$f);$detail='本地 DICOM 完整解析、必要 UID 及雜湊核對；非 DIMSE 成功或 Storage Commitment 證明';if($logMismatch)$detail.='；舊日誌 UID 不一致，以已驗證的資料集及 File Meta 為準';
  if($res==='duplicate')$detail='已存在：SOP UID 與 SHA-256 一致，不重複儲存';
  if($res==='conflict')$detail='相同 UID 但內容或階層不同，已保留隔離副本，不覆蓋原始影像';
  }
  if(in_array($res,['indexed','duplicate'],true)){if(is_file($f)&&hash_file('sha256',$f)===$before){if(!@unlink($f)){$detail.='；暫存清理將自動重試';$res='review';}}else{$detail.='；來源已變動，保留並重新核對';$res='review';}}
  sql('UPDATE receipts SET state=?,detail=?,updated=CURRENT_TIMESTAMP WHERE path=?',[$res,$detail,$rel]);if($res==='review'){$attempt=(int)$r['attempts']+1;sql('INSERT INTO receipt_retry_state(path,attempts,next_at) VALUES(?,?,?) ON CONFLICT(path) DO UPDATE SET attempts=excluded.attempts,next_at=excluded.next_at',[$rel,$attempt,time()+receipt_retry_delay($attempt)]);}else sql('DELETE FROM receipt_retry_state WHERE path=?',[$rel]);
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();$attempt=(int)$r['attempts']+1;$next=time()+(watchdog_child_stop_requested('worker')?0:receipt_retry_delay($attempt));sql('UPDATE receipts SET state=?,detail=?,updated=CURRENT_TIMESTAMP WHERE path=?',['review',($e instanceof PDOException?'資料庫錯誤':$e->getMessage()).'；第 '.$attempt.' 次，將自動重試；診斷 '.basename($work),$rel]);sql('INSERT INTO receipt_retry_state(path,attempts,next_at) VALUES(?,?,?) ON CONFLICT(path) DO UPDATE SET attempts=excluded.attempts,next_at=excluded.next_at',[$rel,$attempt,$next]);}
 finally{if($snapshot&&is_file($snapshot))@unlink($snapshot);}
 return true;
}
