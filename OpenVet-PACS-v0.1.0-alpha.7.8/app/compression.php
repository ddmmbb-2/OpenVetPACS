<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
const J2K_TS='1.2.840.10008.1.2.4.90';
function compression_schema():void {
 db()->exec("CREATE TABLE IF NOT EXISTS compression_records(uid TEXT PRIMARY KEY REFERENCES instances(uid), original_sha TEXT NOT NULL, original_bytes INTEGER NOT NULL, original_ts TEXT NOT NULL, state TEXT NOT NULL, detail TEXT NOT NULL DEFAULT '', cleanup INTEGER NOT NULL DEFAULT 0, canonical_sha TEXT NOT NULL DEFAULT '', updated TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP); CREATE INDEX IF NOT EXISTS compression_queue ON compression_records(state,updated); CREATE INDEX IF NOT EXISTS compression_original_sha ON compression_records(original_sha);");
}
function compression_setting(string $key,string $default='0'):string { $v=sql('SELECT value FROM settings WHERE key=?',[$key])->fetchColumn();return $v===false?$default:(string)$v; }
function compression_enabled():bool{return compression_setting('jpeg2000_enabled')==='1';}
function compression_native(string $ts):bool{return in_array($ts,['1.2.840.10008.1.2','1.2.840.10008.1.2.1'],true);}
function compression_rel(string $sha):string {if(!preg_match('/^[a-f0-9]{64}$/D',$sha))throw new RuntimeException('壓縮雜湊無效');return 'storage/'.substr($sha,0,2).'/'.substr($sha,2,2).'/'.$sha.'.dcm';}
function compression_register(string $u,string $sha,int $bytes,string $ts,string $mod,int $frames):void {
 $state=!compression_enabled()?'disabled':(!compression_native($ts)||!in_array($mod,['DX','CR'],true)||$frames!==1?'skipped':'queued');
 sql('INSERT INTO compression_records(uid,original_sha,original_bytes,original_ts,state,detail) VALUES(?,?,?,?,?,?)',[$u,$sha,$bytes,$ts,$state,$state==='skipped'?'非未壓縮單影格 DX/CR，保留原格式':'']);
}
function compression_state(string $u,string $state,string $detail):void {sql('UPDATE compression_records SET state=?,detail=?,updated=CURRENT_TIMESTAMP WHERE uid=?',[$state,$detail,$u]);}
// Hold a shared lock for the whole HTTP request, before obtaining file index rows.
// Cleanup never waits for readers; old paths remain valid until all readers exit.
function compression_read_guard():void {static $lock=null;if(is_resource($lock))return;$lock=fopen(dirp('storage-read.lock'),'c');if(!$lock||!flock($lock,LOCK_SH))throw new RuntimeException('無法取得影像讀取鎖');}
function compression_cleanup():void {
 $g=fopen(dirp('storage-read.lock'),'c');if(!$g)return;
 try{if(!flock($g,LOCK_EX|LOCK_NB))return;
 foreach(sql('SELECT c.*,i.sha256,i.relpath,i.bytes FROM compression_records c JOIN instances i ON i.uid=c.uid WHERE c.cleanup=1 LIMIT 20')->fetchAll() as $r){
  if($r['state']!=='done'||$r['original_sha']===$r['sha256'])continue;
  try{instance_file($r,true);$old=dirp(compression_rel($r['original_sha']));if(sql('SELECT 1 FROM instances WHERE sha256=? LIMIT 1',[$r['original_sha']])->fetchColumn())continue;
   if(is_file($old)){if(is_link($old)||hash_file('sha256',$old)!==$r['original_sha']||!@unlink($old))continue;}
   sql('UPDATE compression_records SET cleanup=0 WHERE uid=? AND cleanup=1',[$r['uid']]);
  }catch(Throwable $e){error_log('JPEG2000 cleanup deferred');}
 }
 }finally{flock($g,LOCK_UN);fclose($g);}
}
function compression_tools_ready():bool {try{toolpath('gdcmconv');toolpath('dcmconv');return true;}catch(Throwable $e){return false;}}
function compression_work():string {$d=dirp('work/jpeg2000/'.bin2hex(random_bytes(16)));mkdirp($d);return $d;}
function compression_remove_work(string $d):void {foreach(glob($d.'/*')?:[] as $f)if(is_file($f))@unlink($f);@rmdir($d);}
function compression_exec(string $tool,array $args,string $work,string $out,int $timeout=120):void {
 $r=runtool($tool,$args,$work,$timeout);clearstatcache(true,$out);if($r['code']!==0||preg_match('/^\s*(?:E|F):/m',$r['err'])||!is_file($out)||filesize($out)<1)throw new RuntimeException($tool.' 執行失敗（exit '.$r['code'].'）');
}
// Normalize full dataset (including Pixel Data, sequences, private tags), not just
// a handful of tags. File Meta, group lengths and trailing padding are excluded.
// Only classic CR and DX SOP classes allow this narrow single-frame equivalence.
function compression_classic_dxcr(string $sop):bool {
 return in_array($sop,['1.2.840.10008.5.1.4.1.1.1','1.2.840.10008.5.1.4.1.1.1.1','1.2.840.10008.5.1.4.1.1.1.1.1'],true);
}
function compression_single_frame(array $m):bool {
 return !array_key_exists('0028,0008',$m)||preg_match('/^\s*\+?0*1\s*$/D',$m['0028,0008'])===1;
}
// Hash a DCMTK-normalized Explicit VR Little Endian dataset, ignoring only
// a top-level Number of Frames IS value of exactly 1. All other bytes,
// including nested sequences, private tags and full Pixel Data, are hashed.
// Fail closed on malformed or undefined-length top-level elements.
function compression_single_frame_hash(string $file):string {
 $f=fopen($file,'rb');if(!$f)throw new RuntimeException('無法讀取正規化資料集');
 try{$size=filesize($file);if($size===false||$size<8)throw new RuntimeException('正規化資料集無效');$ctx=hash_init('sha256');$seen=false;$pos=0;
  $short=['AE','AS','AT','CS','DA','DS','DT','FL','FD','IS','LO','LT','PN','SH','SL','SS','ST','TM','UI','UL','US'];
  $long=['OB','OD','OF','OL','OV','OW','SQ','SV','UC','UN','UR','UT','UV'];
  while($pos<$size){$head=fread($f,8);if(strlen($head)!==8)throw new RuntimeException('資料集標頭不完整');$pos+=8;$tag=substr($head,0,4);$vr=substr($head,4,2);
   if(in_array($vr,$long,true)){if(substr($head,6,2)!=="\0\0")throw new RuntimeException('資料集 VR 無效');$extra=fread($f,4);if(strlen($extra)!==4)throw new RuntimeException('資料集長度不完整');$pos+=4;$head.=$extra;$len=unpack('V',$extra)[1];}
   elseif(in_array($vr,$short,true)){$len=unpack('v',substr($head,6,2))[1];}else throw new RuntimeException('資料集 VR 不支援');
   if($len===0xffffffff||$len>$size-$pos||$len%2!==0)throw new RuntimeException('資料集元素長度無效');
   if($tag===pack('vv',0x0028,0x0008)){if($seen||$vr!=='IS'||$len<2||$len>12)throw new RuntimeException('影格數欄位無效');$seen=true;$value=fread($f,$len);if(strlen($value)!==$len||!compression_single_frame(['0028,0008'=>$value]))throw new RuntimeException('不是有效單影格');}
   else{hash_update($ctx,$head);$left=$len;while($left>0){$chunk=fread($f,min($left,1048576));if($chunk===false||$chunk==='')throw new RuntimeException('資料集內容不完整');hash_update($ctx,$chunk);$left-=strlen($chunk);}}
   $pos+=$len;
  }
  return 'sf1:'.hash_final($ctx);
 }finally{fclose($f);}
}
function compression_canonical(string $src,string $out,string $work,string $expected=''):string {
 compression_exec('dcmconv',['+fo','-F','+te','-g','+e',$src,$out],$work,$out);
 if(str_starts_with($expected,'sf1:'))return compression_single_frame_hash($out);
 $sha=hash_file('sha256',$out);if(!$sha)throw new RuntimeException('完整資料集雜湊失敗');return $sha;
}
function compression_raw(string $src,string $work):string {
 $out=$work.'/decoded.dcm';compression_exec('gdcmconv',['--raw','--explicit',$src,$out],$work,$out);$m=metadata($out,$work);if($m['0002,0010']!=='1.2.840.10008.1.2.1')throw new RuntimeException('解壓輸出不是 Explicit VR Little Endian');return $out;
}
function compression_validate(string $src,string $work):array {
 $m=metadata($src,$work);if(!compression_native($m['0002,0010'])||!in_array($m['0008,0060']??'',['DX','CR'],true)||!compression_single_frame($m))return ['state'=>'skipped','detail'=>'非未壓縮單影格 DX/CR'];$out=$work.'/compressed.dcm';$size=filesize($src);$free=disk_free_space($work);
 if($size===false||$size>268435456||$free===false||$free-$size*6<(int)cfg()['min_free_bytes'])throw new RuntimeException('影像或暫存容量超過本版安全限制');
 // Only monochrome DX/CR, 8/16-bit, single-frame. Skip unsupported cases.
 $tags=['0028,0002','0028,0004','0028,0100','0028,0010','0028,0011','0400,0100','FFFA,FFFA'];$args=['-M','-E','+fo','+p','-Un','+L'];foreach($tags as $t){$args[]='+P';$args[]=$t;}
 $r=runtool('dcmdump',[...$args,$src],$work,60);if($r['code']!==0)throw new RuntimeException('像素格式檢查失敗');$v=[];foreach(explode("\n",$r['out']) as $l)if(preg_match('/^\s*\(([0-9a-f]{4},[0-9a-f]{4})\)\s+\w{2}\s+(.*?)\s+#/i',$l,$a))$v[strtoupper($a[1])]=trim($a[2],' []');
 if(isset($v['0400,0100'])||isset($v['FFFA,FFFA'])||($v['0028,0002']??'')!=='1'||!in_array($v['0028,0004']??'',['MONOCHROME1','MONOCHROME2'],true)||!in_array($v['0028,0100']??'',['8','16'],true)||!ctype_digit($v['0028,0010']??'')||!ctype_digit($v['0028,0011']??'')||(int)$v['0028,0010']<1||(int)$v['0028,0011']<1||(int)$v['0028,0010']*(int)$v['0028,0011']*(int)$v['0028,0100']/8>$size) return ['state'=>'skipped','detail'=>'非支援的單色 8/16-bit 影像或含簽章，保留原檔'];
 compression_exec('gdcmconv',['--j2k',$src,$out],$work,$out);$n=metadata($out,$work);
 if($n['0002,0010']!==J2K_TS)throw new RuntimeException('輸出 Transfer Syntax 非 JPEG 2000 Lossless Only');
 $classic=compression_classic_dxcr($m['0008,0016']);
 if(!compression_single_frame($n))throw new RuntimeException('壓縮後影格數不是 1');
 foreach($m as $k=>$val)if($k!=='0002,0010'&& !($classic&&$k==='0028,0008') &&($n[$k]??null)!==$val)throw new RuntimeException('必要 Metadata 不一致：'.$k);
 if(filesize($out)>=$size)return ['state'=>'skipped','detail'=>'壓縮後未縮小，保留原檔'];
 $decoded=compression_raw($out,$work);$a=compression_canonical($src,$work.'/before.dataset',$work);$b=compression_canonical($decoded,$work.'/after.dataset',$work);
 $detail='完整資料集往返 SHA-256 一致';
 if(!hash_equals($a,$b)||($classic&&($m['0028,0008']??null)!==($n['0028,0008']??null))){
  if(!$classic)throw new RuntimeException('解壓後完整資料集（含像素）不一致，保留原檔');
  $a=compression_single_frame_hash($work.'/before.dataset');$b=compression_single_frame_hash($work.'/after.dataset');
  if(!hash_equals($a,$b))throw new RuntimeException('解壓後完整資料集（含像素）不一致（已排除單影格數差異），保留原檔');
  $detail='單影格欄位等效；其餘完整資料集往返 SHA-256 一致';
 }
 $sha=hash_file('sha256',$out);if(!$sha)throw new RuntimeException('輸出雜湊失敗');return ['state'=>'done','path'=>$out,'sha'=>$sha,'bytes'=>filesize($out),'canonical_sha'=>$a,'detail'=>$detail];
}
function compression_tick():bool {
 $r=sql("SELECT c.*,i.sha256,i.relpath,i.bytes,i.transfer_syntax,i.series_uid,i.sop_class,i.frames FROM compression_records c JOIN instances i ON i.uid=c.uid WHERE c.state='queued' ORDER BY c.updated,c.uid LIMIT 1")->fetch();if(!$r)return false;$u=$r['uid'];
 if(!compression_enabled()){compression_state($u,'disabled','已停用自動壓縮');return true;}
 if(!compression_tools_ready()){compression_state($u,'failed','缺少 gdcmconv 或 dcmconv，原始影像已入庫');return true;}
 $work=null;try{
  if($r['sha256']!==$r['original_sha']||!compression_native($r['transfer_syntax']))throw new RuntimeException('正式影像已變動，停止壓縮');
  compression_state($u,'running','JPEG 2000 壓縮及完整往返驗證');$src=instance_file($r,true);$work=compression_work();$v=compression_validate($src,$work);
  if($v['state']!=='done'){compression_state($u,$v['state'],$v['detail']);return true;}
  if(watchdog_child_stop_requested('worker'))throw new RuntimeException('背景服務停止');
  // Serialize file publication with ingest. Do not hold SQLite during external tools.
  $guard=fopen(dirp('ingest.lock'),'c');if(!$guard)throw new RuntimeException('無法取得入庫鎖');
  try{while(!flock($guard,LOCK_EX|LOCK_NB)){watchdog_pulse('worker');if(watchdog_child_stop_requested('worker'))throw new RuntimeException('背景服務停止');usleep(100000);}
   if(!compression_enabled()){compression_state($u,'disabled','已停用自動壓縮');return true;}
   if(sql('SELECT sha256 FROM instances WHERE uid=?',[$u])->fetchColumn()!==$r['original_sha']||hash_file('sha256',$src)!==$r['original_sha'])throw new RuntimeException('來源已變動');
   $rel=compression_rel($v['sha']);publish($v['path'],$rel,$v['sha']);db()->beginTransaction();
   try{if(sql('UPDATE instances SET sha256=?,relpath=?,bytes=?,transfer_syntax=? WHERE uid=? AND sha256=?',[$v['sha'],$rel,$v['bytes'],J2K_TS,$u,$r['original_sha']])->rowCount()!==1)throw new RuntimeException('索引已變動');sql("UPDATE compression_records SET state='done',detail=?,canonical_sha=?,cleanup=1,updated=CURRENT_TIMESTAMP WHERE uid=?",[$v['detail'],$v['canonical_sha'],$u]);db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}
  }finally{flock($guard,LOCK_UN);fclose($guard);}
 }catch(Throwable $e){if(!watchdog_child_stop_requested('worker'))compression_state($u,'failed',$e instanceof PDOException?'資料庫錯誤，原檔保留':$e->getMessage());}
 finally{if($work!==null)compression_remove_work($work);}
 return true;
}
// On-demand compatibility decoding is limited to our verified single-frame
// compressed records. Do not accept arbitrary DICOM expansion from guests.
function compression_view_raw(array $r,string $src,string $work):string {
 compression_schema();$rec=sql("SELECT original_bytes,canonical_sha FROM compression_records WHERE uid=? AND state='done'",[$r['uid']])->fetch();
 if(!$rec||$r['transfer_syntax']!==J2K_TS||(int)$rec['original_bytes']>268435456)throw new RuntimeException('此 JPEG 2000 影像未經本系統無損驗證，請使用支援的閱片器');
 $free=disk_free_space($work);if($free===false||$free-(int)$rec['original_bytes']*3<(int)cfg()['min_free_bytes'])throw new RuntimeException('解壓暫存容量不足');
 $raw=compression_raw($src,$work);$m=metadata($raw,$work);if($m['0008,0018']!==$r['uid']||$m['0020,000E']!==$r['series_uid']||$m['0008,0016']!==$r['sop_class'])throw new RuntimeException('解壓 UID 不符');
 if(!hash_equals($rec['canonical_sha'],compression_canonical($raw,$work.'/view.dataset',$work,$rec['canonical_sha'])))throw new RuntimeException('解壓資料集驗證失敗');return $raw;
}
function compression_view_lock(){ $g=fopen(dirp('jpeg2000-decode.lock'),'c');if(!$g)throw new RuntimeException('無法開啟解壓鎖');$end=hrtime(true)+20000000000;do{if(flock($g,LOCK_EX|LOCK_NB))return $g;usleep(100000);}while(hrtime(true)<$end);fclose($g);throw new RuntimeException('另一張影像正在解壓，請重新載入'); }
function compression_verified(string $u):bool { $exists=sql("SELECT 1 FROM sqlite_master WHERE type='table' AND name='compression_records'")->fetchColumn();return $exists&&sql("SELECT 1 FROM compression_records WHERE uid=? AND state='done'",[$u])->fetchColumn()!==false; }

