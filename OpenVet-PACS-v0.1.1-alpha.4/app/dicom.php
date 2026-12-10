<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/compression.php';
require_once __DIR__.'/local.php';
function runtool(string $tool,array $args,string $work,int $timeout=60):array {
 $work=process_directory($work);$out=$work.'/'.bin2hex(random_bytes(6)).'.log';$err=$out.'.err';
 $p=proc_open([toolpath($tool),...$args],[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['file',$out,'w'],2=>['file',$err,'w']],$pipes,$work,null,['bypass_shell'=>true]);
 if(!is_resource($p))throw new RuntimeException('程序啟動失敗');$end=hrtime(true)+$timeout*1000000000;$timed=false;$cancelled=false;
 do{if(function_exists('watchdog_pulse'))watchdog_pulse('worker');$s=proc_get_status($p);if(!$s['running'])break;clearstatcache();if(function_exists('watchdog_child_stop_requested')&&PHP_SAPI==='cli'&&watchdog_token($_SERVER['argv']??[])!==''&&watchdog_child_stop_requested('worker')){$cancelled=true;proc_terminate($p);break;}if(hrtime(true)>$end||@filesize($out)>16777216||@filesize($err)>16777216){$timed=true;proc_terminate($p);break;}usleep(100000);}while(true);
 if($cancelled||$timed){$deadline=hrtime(true)+3000000000;while(proc_get_status($p)['running']&&hrtime(true)<$deadline)usleep(100000);if(proc_get_status($p)['running']){if(PHP_OS_FAMILY!=='Windows')proc_terminate($p,9);else proc_terminate($p);}}
 $exit=proc_close($p);if($cancelled)throw new RuntimeException('背景服務停止／重啟，工作暫存保留');if($timed)throw new RuntimeException('程序逾時或日誌超限；暫存保留');$exit=$s['exitcode']>=0?$s['exitcode']:$exit;
 $stdout=(string)file_get_contents($out);$stderr=(string)file_get_contents($err);return ['code'=>$exit,'out'=>$stdout,'err'=>$stderr,'log'=>basename($out)];
}
function netargs(array $n):array{return ['-aet',ae($n['calling_ae']),'-aec',ae($n['remote_ae']),'-to','10','-ta','20','-td','60'];}
function tagval(array $j,string $tag):string {$v=$j[$tag]['Value'][0]??'';return is_array($v)?(string)($v['Alphabetic']??''):(string)$v;}
// C-FIND responses are datasets, not necessarily Part 10 files.
function findrow(array $j):array {
 $u=uid(trim(tagval($j,'0020000D')));
 return ['uid'=>$u,'patient'=>tagval($j,'00100020'),'name'=>tagval($j,'00100010'),'date'=>tagval($j,'00080020'),'modality'=>implode('\\',$j['00080061']['Value']??[]),'description'=>tagval($j,'00081030'),'count'=>tagval($j,'00201208'),'series'=>tagval($j,'00201206')];
}
function finddump(string $out):array {
 $tags=['0020,000D'=>'uid','0010,0020'=>'patient','0010,0010'=>'name','0008,0020'=>'date','0008,0061'=>'modality','0008,1030'=>'description','0020,1208'=>'count','0020,1206'=>'series'];
 $row=array_fill_keys(array_values($tags),'');
 foreach(preg_split('/\r?\n/',$out) as $line){
  if(!preg_match('/^\s*\(([0-9a-f]{4},[0-9a-f]{4})\)\s+[A-Z]{2}\s+(.*?)\s+#\s*\d+/i',$line,$a))continue;
  $key=$tags[strtoupper($a[1])]??null;if($key===null)continue;
  $v=trim($a[2]);if(str_starts_with($v,'[')&&str_ends_with($v,']'))$v=substr($v,1,-1);elseif(str_starts_with($v,'('))$v='';
  $row[$key]=trim($v);
 }
 $row['uid']=uid($row['uid']);return $row;
}
function findresponse(string $f,string $work):array {
 $diag=[];
 try{$r=runtool('dcm2json',['-fc',$f],$work,20);$diag[]='dcm2json exit '.$r['code'];
  if($r['code']===0){try{return findrow(jdecode($r['out']));}catch(Throwable $e){$diag[]='JSON/UID 無效';}}
 }catch(Throwable $e){$diag[]='dcm2json 無法執行';}
 $args=['-M','-Un','+L'];foreach(['0020,000D','0010,0020','0010,0010','0008,0020','0008,0061','0008,1030','0020,1208','0020,1206'] as $t){$args[]='+P';$args[]=$t;}
 foreach([true,false] as $utf8){
  $label=$utf8?'dcmdump UTF-8':'dcmdump 原始文字';
  try{$r=runtool('dcmdump',[...$args,...($utf8?['+U8']:[]),$f],$work,20);$diag[]=$label.' exit '.$r['code'];if($r['code']!==0)continue;$row=finddump($r['out']);
   // Do not guess a legacy encoding or silently present malformed text as a name.
   foreach(['patient','name','description','modality','date','count','series'] as $k){if(!preg_match('//u',$row[$k])){$row[$k]='';$row['encoding_unreadable']=true;}}
   $row['parse_warning']=implode('；',$diag).($utf8?'；備援解析，請核對資料':'；未確認字元集，請核對名稱與病歷號').(!empty($row['encoding_unreadable'])?'；無法解碼欄位已留空':'');
   return $row;
  }catch(Throwable $e){$diag[]=$label.' 解析或 UID 驗證失敗';}
 }
 throw new RuntimeException('C-FIND 回應解析失敗（'.basename($f).'）：'.implode('；',$diag).'；原始回應及診斷日誌已保留');
}
function queryremote(array $n,array $p,string $work):array {
 $args=['-S','-X','-od',$work,...netargs($n),'-k','0008,0052=STUDY'];
 $tags=['0020,000D'=>'','0010,0020'=>$p['patient']??'','0010,0010'=>$p['name']??'','0008,0020'=>$p['date']??'','0008,0061'=>'','0008,1030'=>'','0020,1208'=>'','0020,1206'=>'','0008,0050'=>'','0008,0005'=>''];
 foreach($tags as $t=>$v){$args[]='-k';$args[]=$t.'='.$v;}
 $r=runtool('findscu',[...$args,host($n['host']),(string)port($n['port'])],$work,180);
 if($r['code']!==0)throw new RuntimeException('C-FIND exit '.$r['code'].'；查看私有工作日誌');
 $rows=[];foreach(glob($work.'/rsp*.dcm')?:[] as $f){$row=findresponse($f,$work);$rows[$row['uid']]=$row;}
 return array_values($rows);
}
function metadata(string $file,string $work):array {
 $tags=['0002,0002','0002,0003','0002,0010','0008,0016','0008,0018','0008,0020','0008,0050','0008,0060','0008,1030','0008,103E','0010,0010','0010,0020','0010,0021','0020,000D','0020,000E','0028,0008'];$args=['-M','-E','+fo','+U8','+p','-Un','+L'];foreach($tags as $t){$args[]='+P';$args[]=$t;}$r=runtool('dcmdump',[...$args,$file],$work,60);if($r['code']!==0){$first=$r['code'];$args=array_values(array_filter($args,fn($a)=>$a!=='+U8'));$r=runtool('dcmdump',[...$args,$file],$work,60);if($r['code']!==0)throw new RuntimeException('DICOM 解析失敗（dcmdump UTF-8 exit '.$first.'；原始編碼 exit '.$r['code'].'）');}$m=[];
 foreach(explode("\n",$r['out']) as $l){if(preg_match('/^\s*\(([0-9a-f]{4},[0-9a-f]{4})\)\s+\w{2}\s+(.*?)\s+#/i',$l,$a)){ $v=trim($a[2]);if(str_starts_with($v,'[')&&str_ends_with($v,']'))$v=substr($v,1,-1);elseif(str_starts_with($v,'('))$v='';$m[strtoupper($a[1])]=$v;}}
 foreach(['0010,0020','0010,0021'] as $t)if(!preg_match('//u',$m[$t]??''))throw new RuntimeException('病歷識別欄位無法解碼，保留待核對');foreach(['0010,0010','0008,1030','0008,103E','0008,0050'] as $t)if(!preg_match('//u',$m[$t]??''))$m[$t]='[原始文字未解碼]';foreach(['0002,0002','0002,0003','0002,0010','0008,0016','0008,0018','0020,000D','0020,000E'] as $t){try{uid($m[$t]??'');}catch(Throwable $e){throw new RuntimeException('DICOM 必要 UID 無效：'.$t);}}if($m['0002,0002']!==$m['0008,0016']||$m['0002,0003']!==$m['0008,0018'])throw new RuntimeException('File Meta 與資料集 SOP UID 不符');return $m;
}
function publish(string $src,string $rel,string $sha):void {
 $dst=dirp($rel);mkdirp(dirname($dst));if(is_file($dst)){if(hash_file('sha256',$dst)!==$sha)throw new RuntimeException('儲存雜湊異常');return;}
 $free=disk_free_space(dirname($dst));if($free===false||$free-filesize($src)<cfg()['min_free_bytes'])throw new RuntimeException('磁碟容量不足');
 $tmp=$dst.'.'.bin2hex(random_bytes(8)).'.part';$i=fopen($src,'rb');$o=fopen($tmp,'xb');if(!$i||!$o)throw new RuntimeException('暫存開啟失敗');try{if(stream_copy_to_stream($i,$o)!==filesize($src)||!fflush($o)||!fsync($o))throw new RuntimeException('檔案複製失敗');}finally{fclose($i);fclose($o);}if(hash_file('sha256',$tmp)!==$sha)throw new RuntimeException('複製雜湊錯誤');if(!rename($tmp,$dst))throw new RuntimeException('檔案發布失敗');
}
function ingest(string $f,string $work,int $job,string $source,?string $expected=null,?string $expectedSop=null,?string $journalSource=null):string {
 compression_schema();$m=metadata($f,$work);$v=fn($t)=>$m[$t]??'';$u=$v('0008,0018');if($expectedSop!==null&&$expectedSop!==$u)throw new RuntimeException('收件請求與 DICOM SOP UID 不符');$st=$v('0020,000D');$se=$v('0020,000E');$sha=hash_file('sha256',$f);if(!$sha)throw new RuntimeException('無法計算雜湊');$bytes=filesize($f);
 // Different File Meta encodings of a verified original may still be duplicates.
 $canonical='';$prior=sql('SELECT original_sha,canonical_sha FROM compression_records WHERE uid=? AND state=\'done\'',[$u])->fetch();
 if($prior&&$prior['original_sha']!==$sha&&$prior['canonical_sha']!==''&&compression_native($v('0002,0010'))){$tmp=$work.'/canonical-'.bin2hex(random_bytes(8)).'.dataset';try{$free=disk_free_space($work);if($bytes<=268435456&&$free!==false&&$free-$bytes*2>=(int)cfg()['min_free_bytes'])$canonical=compression_canonical($f,$tmp,$work,$prior['canonical_sha']);}catch(Throwable $e){}finally{if(is_file($tmp))@unlink($tmp);}}
 $guard=fopen(dirp('ingest.lock'),'c');if(!$guard)throw new RuntimeException('無法開啟索引寫入鎖');
 try{
  while(!flock($guard,LOCK_EX|LOCK_NB)){if(function_exists('watchdog_pulse'))watchdog_pulse('worker');if(function_exists('watchdog_child_stop_requested')&&watchdog_child_stop_requested('worker'))throw new RuntimeException('停止索引，保留暫存');usleep(100000);}
 sql('INSERT INTO ingest_journal(job_id,source_path,sha256,uid,state) VALUES(?,?,?,?,?)',[$job,$journalSource??$f,$sha,$u,'pending']);$j=(int)db()->lastInsertId();
 $old=sql('SELECT * FROM instances WHERE uid=?',[$u])->fetch();$s=sql('SELECT * FROM studies WHERE uid=?',[$st])->fetch();$sr=sql('SELECT * FROM series WHERE uid=?',[$se])->fetch();
 $origin=$old?sql('SELECT original_sha,canonical_sha FROM compression_records WHERE uid=?',[$u])->fetch():false;
 $same=$old&&($old['sha256']===$sha||($origin&&($origin['original_sha']===$sha||($canonical!==''&&hash_equals($origin['canonical_sha'],$canonical)))))&&$old['series_uid']===$se;
 $reason=($expected!==null&&$expected!==$st)?'Study UID 不符':(($old&&!$same)?'SOP UID 內容衝突':(($sr&&$sr['study_uid']!==$st)?'Series UID 歸屬衝突':(($s&&($s['patient_id']!==$v('0010,0020')||$s['issuer']!==$v('0010,0021')))?'Study 病歷識別衝突':'')));
 if($reason){$rel='quarantine/'.$sha.'.dcm';publish($f,$rel,$sha);db()->beginTransaction();sql('INSERT INTO conflicts(job_id,uid,sha256,relpath,reason) VALUES(?,?,?,?,?)',[$job,$u,$sha,$rel,$reason]);sql('UPDATE ingest_journal SET state=? WHERE id=?',['conflict',$j]);db()->commit();return 'conflict';}
 if($same){try{instance_file($old,true);sql('UPDATE ingest_journal SET state=? WHERE id=?',['indexed',$j]);return 'duplicate';}catch(RuntimeException $e){if($old['sha256']!==$sha)throw new RuntimeException('正式壓縮影像缺失或異常，保留重送原檔');}}
 $rel='storage/'.substr($sha,0,2).'/'.substr($sha,2,2).'/'.$sha.'.dcm';publish($f,$rel,$sha);
 db()->beginTransaction();try {sql('INSERT OR IGNORE INTO studies VALUES(?,?,?,?,?,?,?,?)',[$st,$source,$v('0010,0020'),$v('0010,0021'),$v('0010,0010'),$v('0008,0020'),$v('0008,1030'),$v('0008,0050')]);sql('INSERT OR IGNORE INTO series VALUES(?,?,?,?)',[$se,$st,$v('0008,0060'),$v('0008,103E')]);sql('INSERT OR IGNORE INTO instances VALUES(?,?,?,?,?,?,?,?)',[$u,$se,$v('0008,0016'),$v('0002,0010'),$sha,$rel,$bytes,max(1,(int)$v('0028,0008'))]);if(!$old)compression_register($u,$sha,$bytes,$v('0002,0010'),$v('0008,0060'),max(1,(int)$v('0028,0008')));sql('UPDATE ingest_journal SET state=? WHERE id=?',['indexed',$j]);db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}return $old?'duplicate':'indexed';
 }finally{if(db()->inTransaction())db()->rollBack();flock($guard,LOCK_UN);fclose($guard);}
}
