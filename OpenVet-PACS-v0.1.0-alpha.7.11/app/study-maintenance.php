<?php
declare(strict_types=1);
require_once __DIR__.'/dicom.php';
require_once __DIR__.'/share.php';
function maintenance_schema():void {
 db()->exec("CREATE TABLE IF NOT EXISTS study_maintenance(id INTEGER PRIMARY KEY AUTOINCREMENT,study_uid TEXT NOT NULL,kind TEXT NOT NULL,old_id TEXT NOT NULL,new_id TEXT NOT NULL,role TEXT NOT NULL,ip TEXT NOT NULL,expected TEXT NOT NULL,state TEXT NOT NULL DEFAULT 'queued',detail TEXT NOT NULL DEFAULT '',manifest TEXT NOT NULL DEFAULT '',created TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,updated TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP); CREATE UNIQUE INDEX IF NOT EXISTS maintenance_active ON study_maintenance(study_uid) WHERE state IN ('queued','running'); CREATE TABLE IF NOT EXISTS maintenance_cleanup(sha TEXT PRIMARY KEY,archive_rel TEXT NOT NULL);");
}
function maintenance_patient_id(string $v):string {
 if($v!==trim($v)||strlen($v)>64||!preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._\/-]*$/D',$v))throw new InvalidArgumentException('新病歷號限 1–64 個 ASCII 字元（英數開頭，可含空格、點、底線、斜線或連字號）');return $v;
}
function maintenance_fingerprint(array $rows):string{return hash('sha256',jencode(array_column($rows,'uid')));}
function maintenance_request(string $role,string $kind,string $u,string $old,string $new,string $confirm,string $expected):int {
 if($role!=='admin'||!in_array($kind,['correct','delete'],true))throw new RuntimeException('沒有操作權限');
 $u=uid($u);if($kind==='correct'){$new=maintenance_patient_id($new);if($new===$old)throw new RuntimeException('新舊病歷號相同');toolpath('dcmodify');toolpath('dcmconv');}else{$new='';if($confirm!=='DELETE')throw new RuntimeException('請輸入 DELETE 確認整筆檢查刪除');}
 db()->beginTransaction();try{$st=sql('SELECT * FROM studies WHERE uid=?',[$u])->fetch();$rows=study_files($u);if(!$st||$st['patient_id']!==$old||!$rows||!hash_equals(maintenance_fingerprint($rows),$expected))throw new RuntimeException('檢查已變動，請重新開啟明細');
 sql('INSERT INTO study_maintenance(study_uid,kind,old_id,new_id,role,ip,expected) VALUES(?,?,?,?,?,?,?)',[$u,$kind,$old,$new,$role,$_SERVER['REMOTE_ADDR']??'unknown',$expected]);$id=(int)db()->lastInsertId();audit($role,'study maintenance queued #'.$id);db()->commit();return $id;}catch(Throwable $e){db()->rollBack();throw $e;}
}
function maintenance_modify(string $file,array $args,string $work):void {
 $r=runtool('dcmodify',['-nb','+t=',...$args,$file],$work,120);if($r['code']!==0||preg_match('/^\s*(?:E|F):/m',$r['err']))throw new RuntimeException('dcmodify 失敗（exit '.$r['code'].'）');
}
function maintenance_copy(string $src,string $dst):void {if(!copy($src,$dst)||hash_file('sha256',$src)!==hash_file('sha256',$dst))throw new RuntimeException('工作副本建立失敗');}
// Normalize to Explicit VR Little Endian (or unchanged JPEG 2000 syntax).
// Exclude File Meta and ONLY the top-level Patient ID LO element. Once the
// sorted tag order passes Patient ID, hash the entire remainder byte-for-byte,
// including encapsulated pixel fragments and nested sequences.
function maintenance_dataset_hash(string $file):string {
 $f=fopen($file,'rb');if(!$f)throw new RuntimeException('無法讀取驗證檔');try{
 if(strlen(fread($f,128))!==128||fread($f,4)!=='DICM')throw new RuntimeException('驗證檔缺少 Part 10 標頭');
 $h=fread($f,12);if(strlen($h)!==12||substr($h,0,8)!==pack('vv',2,0).'UL'.pack('v',4))throw new RuntimeException('驗證檔 File Meta 長度無效');$len=unpack('V',substr($h,8,4))[1];$size=filesize($file);if($size===false||$len>$size-144||fseek($f,$len,SEEK_CUR)!==0)throw new RuntimeException('驗證檔 File Meta 不完整');
 $ctx=hash_init('sha256');$pos=144+$len;$prev=-1;$seen=false;
 $short=['AE','AS','AT','CS','DA','DS','DT','FL','FD','IS','LO','LT','PN','SH','SL','SS','ST','TM','UI','UL','US'];$long=['OB','OD','OF','OL','OV','OW','SQ','SV','UC','UN','UR','UT','UV'];
 while($pos<$size){$head=fread($f,8);if(strlen($head)!==8)throw new RuntimeException('驗證資料集標頭不完整');$pos+=8;$tag=unpack('vg/ve',substr($head,0,4));$order=$tag['g']*65536+$tag['e'];if($order<=$prev)throw new RuntimeException('驗證資料集標籤順序異常');$prev=$order;
  if($order>0x00100020){hash_update($ctx,$head);if(hash_update_stream($ctx,$f)!==$size-$pos)throw new RuntimeException('驗證資料集不完整');$pos=$size;break;}
  $vr=substr($head,4,2);if(in_array($vr,$short,true))$len=unpack('v',substr($head,6,2))[1];elseif(in_array($vr,$long,true)){$extra=fread($f,4);if(substr($head,6,2)!=="\0\0"||strlen($extra)!==4)throw new RuntimeException('驗證資料集 VR 異常');$head.=$extra;$pos+=4;$len=unpack('V',$extra)[1];}else throw new RuntimeException('驗證資料集 VR 不支援');
  if($len===0xffffffff||$len>$size-$pos||$len%2!==0)throw new RuntimeException('驗證資料集元素長度無效');
  if($order===0x00100020){if($seen||$vr!=='LO'||$len>64||fseek($f,$len,SEEK_CUR)!==0)throw new RuntimeException('Patient ID 欄位無效');$seen=true;}else{hash_update($ctx,$head);if($len&&hash_update_stream($ctx,$f,$len)!==$len)throw new RuntimeException('驗證資料集元素不完整');}$pos+=$len;
 }
 if($pos!==$size)throw new RuntimeException('驗證資料集長度錯誤');return hash_final($ctx);
 }finally{fclose($f);}
}
function maintenance_check_unsigned(string $f,string $work):void {
 $r=runtool('dcmdump',['-M','-E','+fo','+P','0400,0100','+P','FFFA,FFFA','+P','4FFE,0001',$f],$work,60);if($r['code']!==0||preg_match('/\((?:0400,0100|fffa,fffa|4ffe,0001)\)/i',$r['out']))throw new RuntimeException('無法確認無數位簽章，禁止修改');
}
function maintenance_correct_file(array $r,string $old,string $new,string $work,?array $rec):array {
 $src=instance_file($r,true);if((int)$r['bytes']>268435456)throw new RuntimeException('單張修正上限 256 MiB，請由設備修正後重傳');$m=metadata($src,$work);if(($m['0010,0020']??'')!==$old)throw new RuntimeException('影像原病歷號與索引不符');
 // Limit first implementation to native little endian and JPEG 2000 lossless.
 if(!compression_native($m['0002,0010'])&&$m['0002,0010']!==J2K_TS)throw new RuntimeException('本版不支援此 Transfer Syntax 修改，請從設備修正後重傳');
 maintenance_check_unsigned($src,$work);$f=$work.'/corrected.dcm';maintenance_copy($src,$f);maintenance_modify($f,['-i','(0010,0020)='.$new],$work);$n=metadata($f,$work);
 if(($n['0010,0020']??'')!==$new)throw new RuntimeException('新病歷號寫入驗證失敗');foreach($m as $k=>$v)if($k!=='0010,0020'&&($n[$k]??null)!==$v)throw new RuntimeException('必要 Metadata 變動：'.$k);
 // Normalize both datasets, then exclude only the top-level Patient ID.
 $tsargs=compression_native($m['0002,0010'])?['+te']:['+t='];
 foreach(['old'=>$src,'new'=>$f] as $key=>$input){$out=$work.'/'.$key.'.dataset';compression_exec('dcmconv',['+fo','+Fm',...$tsargs,'-g','+e',$input,$out],$work,$out);}
 if(!hash_equals(maintenance_dataset_hash($work.'/old.dataset'),maintenance_dataset_hash($work.'/new.dataset')))throw new RuntimeException('除病歷號外完整資料集不一致');
 $canonical='';if($rec&&$rec['state']==='done'){
  // Keep raw OHIF fallback integrity checks valid after modifying Patient ID.
  $before=$work.'/before';$after=$work.'/after';mkdirp($before);mkdirp($after);
  $raw=compression_raw($src,$before);$a=compression_canonical($raw,$before.'/canonical.dataset',$before,$rec['canonical_sha']);if(!hash_equals($rec['canonical_sha'],$a))throw new RuntimeException('既有壓縮驗證不一致');
  $raw=compression_raw($f,$after);$canonical=compression_canonical($raw,$after.'/canonical.dataset',$after,$rec['canonical_sha']);
 }
 $sha=hash_file('sha256',$f);return ['path'=>$f,'sha'=>$sha,'bytes'=>filesize($f),'canonical'=>$canonical];
}
function maintenance_archive(int $id,string $sha,string $src):string {$rel='quarantine/study-maintenance/'.$id.'/'.$sha.'.dcm';publish($src,$rel,$sha);return $rel;}
function maintenance_remove_work(string $d):void {foreach(glob($d.'/*')?:[] as $f){if(is_dir($f)&&!is_link($f))maintenance_remove_work($f);elseif(is_file($f))@unlink($f);}@rmdir($d);}
function maintenance_tick():bool {
 $j=sql("SELECT * FROM study_maintenance WHERE state='queued' ORDER BY id LIMIT 1")->fetch();if(!$j)return false;$id=(int)$j['id'];$u=$j['study_uid'];$work=null;$guard=null;
 try{
  if(!in_array($j['kind'],['correct','delete'],true)||($j['kind']==='delete'&&$j['role']!=='admin'))throw new RuntimeException('操作權限異常');
  sql("UPDATE study_maintenance SET state='running',detail='核對與準備影像',updated=CURRENT_TIMESTAMP WHERE id=?",[$id]);
  $st=sql('SELECT * FROM studies WHERE uid=?',[$u])->fetch();$rows=study_files($u);if(!$st||$st['patient_id']!==$j['old_id']||!$rows||!hash_equals($j['expected'],maintenance_fingerprint($rows)))throw new RuntimeException('檢查已變動，請重新提出操作');
  if(count($rows)>200)throw new RuntimeException('本版單次最多 200 張，請由管理員另行處理');
  $work=dirp('work/study-maintenance/'.bin2hex(random_bytes(16)));mkdirp($work);$manifest=['study'=>$st,'series'=>sql('SELECT * FROM series WHERE study_uid=?',[$u])->fetchAll(),'instances'=>[]];$changes=[];$cleanup=[];
  foreach($rows as $r){watchdog_pulse('worker');if(watchdog_child_stop_requested('worker'))throw new RuntimeException('背景程序停止');$src=instance_file($r,true);$rec=sql('SELECT * FROM compression_records WHERE uid=?',[$r['uid']])->fetch()?:null;$free=disk_free_space($work);if($free===false||$free-(int)$r['bytes']*12<(int)cfg()['min_free_bytes'])throw new RuntimeException('安全暫存空間不足');
   $ar=maintenance_archive($id,$r['sha256'],$src);$cleanup[$r['sha256']]=$ar;$entry=['row'=>$r,'compression'=>$rec,'archive'=>$ar];
   if($rec&&(int)$rec['cleanup']===1&&$rec['original_sha']!==$r['sha256']){$orig=dirp(compression_rel($rec['original_sha']));if(is_file($orig)){$oa=maintenance_archive($id,$rec['original_sha'],$orig);$cleanup[$rec['original_sha']]=$oa;$entry['original_archive']=$oa;}}
   $manifest['instances'][]=$entry;
   if($j['kind']==='correct'){$w=$work.'/'.count($changes);mkdirp($w);$v=maintenance_correct_file($r,$j['old_id'],maintenance_patient_id($j['new_id']),$w,$rec);$changes[$r['uid']]=$v;}
  }
  $guard=fopen(dirp('ingest.lock'),'c');if(!$guard)throw new RuntimeException('入庫鎖無法開啟');while(!flock($guard,LOCK_EX|LOCK_NB)){watchdog_pulse('worker');if(watchdog_child_stop_requested('worker'))throw new RuntimeException('背景程序停止');usleep(100000);}
  if(study_files($u)!==$rows||sql('SELECT patient_id FROM studies WHERE uid=?',[$u])->fetchColumn()!==$j['old_id'])throw new RuntimeException('準備期間檢查已變動，未執行');
  if(sql("SELECT 1 FROM jobs WHERE kind='get' AND status IN ('queued','running') AND json_valid(payload) AND json_extract(payload,'$.uid')=?",[$u])->fetchColumn())throw new RuntimeException('此檢查仍有遠端傳輸，請完成後重試');
  // Persist the archive manifest before modifying the index, for offline recovery.
  $json=jencode($manifest);$mf=dirp('quarantine/study-maintenance/'.$id.'/manifest.json');if(file_put_contents($mf,$json,LOCK_EX)!==strlen($json))throw new RuntimeException('封存清單寫入失敗');
  foreach($changes as $v)publish($v['path'],compression_rel($v['sha']),$v['sha']);
  db()->beginTransaction();try{
   if($j['kind']==='delete'){
    sql('DELETE FROM share_links WHERE study_uid=?',[$u]);foreach($rows as $r){sql('DELETE FROM compression_records WHERE uid=?',[$r['uid']]);sql('DELETE FROM instances WHERE uid=?',[$r['uid']]);}sql('DELETE FROM series WHERE study_uid=?',[$u]);sql('DELETE FROM studies WHERE uid=?',[$u]);
   }else{
    foreach($manifest['instances'] as $e){$r=$e['row'];$rec=$e['compression'];$v=$changes[$r['uid']];sql('UPDATE instances SET sha256=?,relpath=?,bytes=? WHERE uid=?',[$v['sha'],compression_rel($v['sha']),$v['bytes'],$r['uid']]);
     if($rec&&$rec['state']==='done'){sql("UPDATE compression_records SET original_sha=?,canonical_sha=?,cleanup=0,detail='病歷號已修正；完整資料集及壓縮驗證通過',updated=CURRENT_TIMESTAMP WHERE uid=?",[$v['sha'],$v['canonical'],$r['uid']]);}
     else{sql('DELETE FROM compression_records WHERE uid=?',[$r['uid']]);$mod=sql('SELECT modality FROM series WHERE uid=?',[$r['series_uid']])->fetchColumn();compression_register($r['uid'],$v['sha'],$v['bytes'],$r['transfer_syntax'],(string)$mod,(int)$r['frames']);}
    }sql('UPDATE studies SET patient_id=? WHERE uid=?',[$j['new_id'],$u]);sql('UPDATE share_links SET revoked=? WHERE study_uid=? AND revoked IS NULL',[time(),$u]);
   }
   foreach($cleanup as $sha=>$ar)sql('INSERT INTO maintenance_cleanup(sha,archive_rel) VALUES(?,?) ON CONFLICT(sha) DO UPDATE SET archive_rel=excluded.archive_rel',[$sha,$ar]);
   sql("UPDATE study_maintenance SET state='done',detail=?,manifest=?,updated=CURRENT_TIMESTAMP WHERE id=?",[$j['kind']==='delete'?'已移除整筆檢查索引，可重新傳送；原影像私有封存':'已同步病歷號及 DICOM；既有分享已撤銷',$json,$id]);sql('INSERT INTO audit(role,event,ip) VALUES(?,?,?)',[$j['role'],'study maintenance completed #'.$id,$j['ip']]);db()->commit();
  }catch(Throwable $e){db()->rollBack();throw $e;}
 }catch(Throwable $e){if(!watchdog_child_stop_requested('worker'))sql("UPDATE study_maintenance SET state='failed',detail=?,updated=CURRENT_TIMESTAMP WHERE id=?",[$e instanceof PDOException?'資料庫操作失敗，原索引保留':$e->getMessage(),$id]);}
 finally{if(is_resource($guard)){flock($guard,LOCK_UN);fclose($guard);}if($work)maintenance_remove_work($work);}return true;
}
function maintenance_cleanup():void {
 $read=fopen(dirp('storage-read.lock'),'c');$ingest=fopen(dirp('ingest.lock'),'c');if(!$read||!$ingest){if($read)fclose($read);if($ingest)fclose($ingest);return;}
 try{if(!flock($read,LOCK_EX|LOCK_NB)||!flock($ingest,LOCK_EX|LOCK_NB))return;
 foreach(sql('SELECT * FROM maintenance_cleanup LIMIT 20')->fetchAll() as $r){watchdog_pulse('worker');$sha=$r['sha'];$old=dirp(compression_rel($sha));$ar=dirp($r['archive_rel']);if(!preg_match('~^quarantine/study-maintenance/[0-9]+/'.$sha.'\\.dcm$~D',$r['archive_rel'])||!is_file($ar)||is_link($ar)||hash_file('sha256',$ar)!==$sha)continue;
  if(sql('SELECT 1 FROM instances WHERE sha256=? LIMIT 1',[$sha])->fetchColumn()){sql('DELETE FROM maintenance_cleanup WHERE sha=?',[$sha]);continue;}if(is_file($old)&&(is_link($old)||hash_file('sha256',$old)!==$sha||!@unlink($old)))continue;sql('DELETE FROM maintenance_cleanup WHERE sha=?',[$sha]);
 }
 }finally{flock($ingest,LOCK_UN);flock($read,LOCK_UN);fclose($ingest);fclose($read);}
}
