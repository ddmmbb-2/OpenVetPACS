<?php
declare(strict_types=1);
require_once __DIR__.'/local.php';
require_once __DIR__.'/dicom.php';
class DwError extends RuntimeException {public function __construct(public int $status,string $message){parent::__construct($message);}}
function dw_fail(int $status,string $message):never{throw new DwError($status,$message);}
function dw_attr(string $vr,mixed $v):array {return $v===''||$v===null?['vr'=>$vr]:['vr'=>$vr,'Value'=>$vr==='PN'?[['Alphabetic'=>(string)$v]]:(is_array($v)?array_values($v):[$v])];}
function dw_study(array $r):array{return ['0020000D'=>dw_attr('UI',$r['uid']),'00100010'=>dw_attr('PN',$r['patient_name']),'00100020'=>dw_attr('LO',$r['patient_id']),'00100021'=>dw_attr('LO',$r['issuer']),'00080020'=>dw_attr('DA',$r['study_date']),'00080030'=>dw_attr('TM',''),'00080050'=>dw_attr('SH',$r['accession']),'00081030'=>dw_attr('LO',$r['description']),'00080061'=>dw_attr('CS',$r['modalities']!==''?explode(',',$r['modalities']):[]),'00201206'=>dw_attr('IS',(int)$r['series_count']),'00201208'=>dw_attr('IS',(int)$r['image_count']),'00200010'=>dw_attr('SH','')];}
function dw_series(array $r):array{return ['0020000D'=>dw_attr('UI',$r['study_uid']),'0020000E'=>dw_attr('UI',$r['uid']),'00080060'=>dw_attr('CS',$r['modality']),'0008103E'=>dw_attr('LO',$r['description']),'00200011'=>dw_attr('IS',''),'00201209'=>dw_attr('IS',(int)$r['image_count'])];}
function dw_instance(array $r):array{return ['0020000D'=>dw_attr('UI',$r['study_uid']),'0020000E'=>dw_attr('UI',$r['series_uid']),'00080018'=>dw_attr('UI',$r['uid']),'00080016'=>dw_attr('UI',$r['sop_class']),'00280008'=>dw_attr('IS',(int)$r['frames']),'00200013'=>dw_attr('IS','')];}
function dw_path(string $path):array {
 if(strlen($path)>600)dw_fail(400,'路徑過長');$p=explode('/',trim($path,'/'));$n=count($p);
 if($p[0]!=='studies')dw_fail(404,'未知端點');
 if($n===1)return ['studies',null,null,null,null];
 try{$st=uid($p[1]);$se=$n>=4&&$p[2]==='series'?uid($p[3]):null;$in=$n>=6&&$p[4]==='instances'&&$se!==null?uid($p[5]):null;}catch(Throwable){dw_fail(400,'UID 格式錯誤');}
 if($n===2)return ['retrieve',$st,null,null,null];
 if($n===3&&$p[2]==='metadata')return ['metadata',$st,null,null,null];
 if($n===3&&$p[2]==='series')return ['series',$st,null,null,null];
 if($n===3&&$p[2]==='instances')return ['instances',$st,null,null,null];
 if($se!==null){if($n===4)return ['retrieve',$st,$se,null,null];if($n===5&&$p[4]==='metadata')return ['metadata',$st,$se,null,null];if($n===5&&$p[4]==='instances')return ['instances',$st,$se,null,null];}
 if($in!==null){if($n===6)return ['retrieve',$st,$se,$in,null];if($n===7&&$p[6]==='metadata')return ['metadata',$st,$se,$in,null];if($n===8&&$p[6]==='frames'&&preg_match('/^[1-9][0-9]{0,6}(,[1-9][0-9]{0,6}){0,63}$/D',$p[7]))return ['frames',$st,$se,$in,array_map('intval',explode(',',$p[7]))];}
 dw_fail(404,'未知端點');
}
function dw_param(array $q,string ...$keys):string {foreach($keys as $k)if(isset($q[$k])){if(!is_string($q[$k])||strlen($q[$k])>512)dw_fail(400,'查詢參數不合法');return $q[$k];}return '';}
function dw_page(array $q):string {$l=dw_param($q,'limit');$o=dw_param($q,'offset');if(($l!==''&&!ctype_digit($l))||($o!==''&&!ctype_digit($o)))dw_fail(400,'分頁參數錯誤');return ' LIMIT '.max(1,min(1000,$l===''?1000:(int)$l)).' OFFSET '.min(10000000,(int)$o);}
function dw_pattern(string $v):string{return strtr($v,['\\'=>'\\\\','%'=>'\\%','_'=>'\\_','*'=>'%','?'=>'_']);}
function dw_qido(string $kind,?string $st,?string $se,array $q):array {
 $w=[];$a=[];$add=function($s,$v)use(&$w,&$a){$w[]=$s;$a[]=$v;};$filter=function($col,$v)use($add){if($v!=='')$add($col." LIKE ? ESCAPE '\\'",dw_pattern($v));};
 if($kind==='studies'){
  foreach(['PatientName'=>['s.patient_name','00100010'],'PatientID'=>['s.patient_id','00100020'],'AccessionNumber'=>['s.accession','00080050'],'StudyDescription'=>['s.description','00081030']] as $k=>[$col,$tag])$filter($col,dw_param($q,$k,$tag));
  $v=dw_param($q,'StudyInstanceUID','0020000D');if($v!==''){$ids=explode(',',$v);if(count($ids)>100)dw_fail(400,'UID 過多');foreach($ids as $id)uid($id);$w[]='s.uid IN ('.implode(',',array_fill(0,count($ids),'?')).')';array_push($a,...$ids);}
  $v=dw_param($q,'StudyDate','00080020');if($v!==''){if(!preg_match('/^(?:\d{8}|\d{0,8}-\d{0,8})$/D',$v))dw_fail(400,'日期格式錯誤');$d=explode('-',$v);foreach($d as $d1)if($d1!==''&&(strlen($d1)!==8||!checkdate((int)substr($d1,4,2),(int)substr($d1,6,2),(int)substr($d1,0,4))))dw_fail(400,'日期格式錯誤');if(count($d)===1)$add('s.study_date=?',$v);else{if($d[0]!=='')$add('s.study_date>=?',$d[0]);if($d[1]!=='')$add('s.study_date<=?',$d[1]);}}
  $v=dw_param($q,'ModalitiesInStudy','00080061');if($v!==''){$ms=explode(',',$v);$w[]='EXISTS(SELECT 1 FROM series sm WHERE sm.study_uid=s.uid AND sm.modality IN ('.implode(',',array_fill(0,count($ms),'?')).'))';array_push($a,...$ms);}
  $base='SELECT s.*,(SELECT count(*) FROM series WHERE study_uid=s.uid) series_count,(SELECT count(*) FROM instances i JOIN series se ON se.uid=i.series_uid WHERE se.study_uid=s.uid) image_count,COALESCE((SELECT group_concat(DISTINCT modality) FROM series WHERE study_uid=s.uid),\'\') modalities FROM studies s';$sort='s.study_date DESC,s.uid';$map='dw_study';
 }elseif($kind==='series'){$add('se.study_uid=?',$st);$v=dw_param($q,'SeriesInstanceUID','0020000E');if($v!=='')$add('se.uid=?',uid($v));$filter('se.modality',dw_param($q,'Modality','00080060'));$base='SELECT se.*,(SELECT count(*) FROM instances WHERE series_uid=se.uid) image_count FROM series se';$sort='se.uid';$map='dw_series';}
 else{$add('se.study_uid=?',$st);if($se!==null)$add('i.series_uid=?',$se);$v=dw_param($q,'SOPInstanceUID','00080018');if($v!=='')$add('i.uid=?',uid($v));$base='SELECT i.*,se.study_uid FROM instances i JOIN series se ON se.uid=i.series_uid';$sort='i.uid';$map='dw_instance';}
 return array_map($map,sql($base.($w?' WHERE '.implode(' AND ',$w):'').' ORDER BY '.$sort.dw_page($q),$a)->fetchAll());
}
function dw_rows(string $st,?string $se,?string $in):array {$w='se.study_uid=?';$a=[$st];if($se!==null){$w.=' AND i.series_uid=?';$a[]=$se;}if($in!==null){$w.=' AND i.uid=?';$a[]=$in;}$r=sql('SELECT i.*,se.study_uid FROM instances i JOIN series se ON se.uid=i.series_uid WHERE '.$w.' ORDER BY i.series_uid,i.uid LIMIT 10001',$a)->fetchAll();if(!$r)dw_fail(404,'找不到已索引影像');if(count($r)>10000)dw_fail(413,'檢查過大，請以序列取得');return $r;}
function dw_json(array $r):void{header('Content-Type: application/dicom+json');echo jencode($r);}
function dw_accept(string $type,?string $ts=null):bool { $a=$_SERVER['HTTP_ACCEPT']??'*/*';foreach(explode(',',$a) as $part){if(preg_match('/;\s*q\s*=\s*0(?:\.0*)?\s*(?:;|$)/i',$part))continue;$m=strtolower(trim(explode(';',$part)[0]));if($m==='*/*'||$m==='application/*'||$m===$type||($m==='multipart/related'&&preg_match('/;\s*type\s*=\s*"?'.preg_quote($type,'/').'"?(?:\s*;|\s*$)/i',$part))){if($ts!==null&&preg_match('/;\s*transfer-syntax\s*=\s*"?([^";\s]+)/i',$part,$x)&&$x[1]!=='*'&&$x[1]!==$ts)continue;return true;}}return false;}
function dw_work():string {$dir=dirp('work/dicomweb');mkdirp($dir);$free=disk_free_space($dir);if($free===false||$free<(int)(cfg()['min_free_bytes']??0)+67108864)dw_fail(507,'暫存磁碟容量不足');$p=$dir.'/'.bin2hex(random_bytes(16));mkdirp($p);return $p;}
function dw_cleanup(string $dir):void {foreach(scandir($dir)?:[] as $x){if($x==='.'||$x==='..')continue;$p=$dir.'/'.$x;if(is_dir($p)&&!is_link($p))dw_cleanup($p);else @unlink($p);}@rmdir($dir);}
function dw_meta(array $r,string $dir):array {
 $f=instance_file($r,false);$res=runtool('dcm2json',['+b','--bulk-size','65536',$f],$dir,60);
 if($res['code']!==0)dw_fail(422,'DCMTK 無法轉換 DICOM Metadata（需支援 +b / --bulk-size）');$j=jdecode($res['out']);
 foreach(['00080018'=>'uid','0020000E'=>'series_uid','0020000D'=>'study_uid','00080016'=>'sop_class'] as $tag=>$key)if(tagval($j,$tag)!==$r[$key])dw_fail(422,'Metadata 與索引 UID 不一致');
 foreach(array_keys($j) as $tag)if(str_starts_with((string)$tag,'0002')||in_array((string)$tag,['7FE00010','7FE00008','7FE00009'],true))unset($j[$tag]);
 // Never expose filesystem paths, placeholder URIs, or silently drop non-pixel bulk data.
 $check=function(array $data)use(&$check):void{foreach($data as $attr){if(!is_array($attr))continue;if(isset($attr['BulkDataURI']))dw_fail(406,'本版尚不支援非 Pixel Data 的大型 BulkData');if(($attr['vr']??'')==='SQ')foreach($attr['Value']??[] as $item)if(is_array($item))$check($item);}};$check($j);return $j;
}
function dw_frame_layout(array $j,int $frames,int $size):int {
 $rows=(int)tagval($j,'00280010');$cols=(int)tagval($j,'00280011');$bits=(int)tagval($j,'00280100');$samples=(int)tagval($j,'00280002');$photo=tagval($j,'00280004');$n=tagval($j,'00280008');
 if($rows<1||$cols<1||$rows>65535||$cols>65535||!in_array($bits,[8,16],true)||$samples!==1||!in_array($photo,['MONOCHROME1','MONOCHROME2'],true)||$frames<1||($n!==''&&(int)$n!==$frames))dw_fail(406,'首版僅支援未壓縮 8/16-bit 單色影格');$bytes=$rows*$cols*intdiv($bits,8);$expected=$bytes*$frames;if($expected!==$size&&!(($expected%2)===1&&$expected+1===$size))dw_fail(422,'Pixel Data 長度與影格資料不符');return $bytes;
}
function dw_multipart(string $type,array $parts):void {
 $boundary='openvet-'.bin2hex(random_bytes(16));header('Content-Type: multipart/related; type="'.$type.'"; boundary="'.$boundary.'"');header('X-Accel-Buffering: no');while(ob_get_level()>0)ob_end_clean();
 foreach($parts as $p){$f=fopen($p['file'],'rb');if(!$f)throw new RuntimeException('讀取失敗');try{if(fseek($f,$p['offset'])!==0)throw new RuntimeException('影像位置錯誤');echo '--'.$boundary."\r\nContent-Type: ".$p['type']."\r\nContent-Length: ".$p['length']."\r\n\r\n";$n=$p['length'];while($n>0&&!feof($f)){ $b=fread($f,min(1048576,$n));if($b===false||$b==='')throw new RuntimeException('串流中斷');echo $b;$n-=strlen($b);}if($n!==0)throw new RuntimeException('影像長度錯誤');echo "\r\n";}finally{fclose($f);}}
 echo '--'.$boundary."--\r\n";
}
function dw_dispatch(array $route,array $q):void {
 [$kind,$st,$se,$in,$frames]=$route;if(in_array($kind,['studies','series','instances'],true)){if(!dw_accept('application/dicom+json')&&!dw_accept('application/json'))dw_fail(406,'不支援的查詢格式');dw_json(dw_qido($kind,$st,$se,$q));return;}
 $rows=dw_rows($st,$se,$in);
 if($kind==='retrieve'){$parts=[];foreach($rows as $r){if(!dw_accept('application/dicom',$r['transfer_syntax']))dw_fail(406,'不支援要求的 Transfer Syntax；原檔不轉碼');$parts[]=['file'=>instance_file($r),'offset'=>0,'length'=>(int)$r['bytes'],'type'=>'application/dicom; transfer-syntax='.$r['transfer_syntax']];}dw_multipart('application/dicom',$parts);return;}
 if($kind==='metadata'){
  if(!dw_accept('application/dicom+json')&&!dw_accept('application/json'))dw_fail(406,'不支援的 Metadata 格式');$all=[];$total=0;
  foreach($rows as $r){$dir=dw_work();try{$m=dw_meta($r,$dir);$total+=strlen(jencode($m));if($total>33554432)dw_fail(413,'Metadata 過大，請依序列取得');$all[]=$m;}finally{dw_cleanup($dir);}}
  dw_json($all);return;
 }
 $r=$rows[0];$ts=$r['transfer_syntax'];if(!in_array($ts,['1.2.840.10008.1.2','1.2.840.10008.1.2.1'],true)||!dw_accept('application/octet-stream','1.2.840.10008.1.2.1'))dw_fail(406,'首版影格 API 僅支援未壓縮 Little Endian；仍可下載原始 DICOM');foreach($frames as $n)if($n<1||$n>(int)$r['frames'])dw_fail(404,'影格超出範圍');
 $dir=dw_work();try{$f=instance_file($r);$free=disk_free_space($dir);if($free===false||$free-(int)$r['bytes']*2<(int)(cfg()['min_free_bytes']??0))dw_fail(507,'影格暫存容量不足');$m=dw_meta($r,$dir);$pixelDir=$dir.'/pixel';mkdirp($pixelDir);$res=runtool('dcmdump',['+P','7fe0,0010','+W',$pixelDir,$f],$dir,60);$raw=glob($pixelDir.'/*.raw')?:[];if($res['code']!==0||count($raw)!==1)dw_fail(422,'DCMTK Pixel Data 提取失敗或含多組 Pixel Data');$bytes=dw_frame_layout($m,(int)$r['frames'],(int)filesize($raw[0]));$parts=[];foreach($frames as $n)$parts[]=['file'=>$raw[0],'offset'=>($n-1)*$bytes,'length'=>$bytes,'type'=>'application/octet-stream'];dw_multipart('application/octet-stream',$parts);}finally{dw_cleanup($dir);}
}

// Legacy OHIF uses WADO-URI: return a single original Part 10 DICOM, not multipart.
function dw_wado_keys(array $q):array {
 if(strtoupper(dw_param($q,'requestType'))!=='WADO')dw_fail(400,'requestType 必須為 WADO');
 $type=dw_param($q,'contentType');if($type!==''&&strtolower($type)!=='application/dicom')dw_fail(406,'本端點僅提供原始 DICOM');
 foreach(['frameNumber','rows','columns','region','windowCenter','windowWidth','imageQuality','anonymize','presentationUID','presentationSeriesUID'] as $key)if(isset($q[$key])&&$q[$key]!=='')dw_fail(406,'本端點不提供影像轉換');
 try{return [uid(dw_param($q,'studyUID')),uid(dw_param($q,'seriesUID')),uid(dw_param($q,'objectUID'))];}catch(InvalidArgumentException){dw_fail(400,'WADO UID 格式錯誤');}
}
function dw_wadouri(array $q,?callable $authorize=null):void {
 [$st,$se,$in]=dw_wado_keys($q);$r=dw_rows($st,$se,$in)[0];$ts=dw_param($q,'transferSyntax');$rawTs='1.2.840.10008.1.2.1';
 $useRaw=$r['transfer_syntax']===J2K_TS&&compression_verified($r['uid'])&&($ts===$rawTs||(($ts===''||$ts==='*')&&compression_setting('jpeg2000_view','direct')==='raw'&&dw_accept('application/dicom',$rawTs)));
 $served=$useRaw?$rawTs:$r['transfer_syntax'];if(($ts!==''&&$ts!=='*'&&$ts!==$served)||!dw_accept('application/dicom',$served))dw_fail(406,'不支援要求的 Transfer Syntax');
 $f=instance_file($r);$work=null;$lock=null;$fp=null;
 try{if($useRaw){$lock=compression_view_lock();$work=dw_work();$f=compression_view_raw($r,$f,$work);}
  $fp=fopen($f,'rb');if(!$fp)dw_fail(500,'影像讀取失敗');if($authorize!==null)$authorize();header('Content-Type: application/dicom');header('Content-Length: '.filesize($f));header('X-Accel-Buffering: no');while(ob_get_level()>0)ob_end_clean();fpassthru($fp);
 }finally{if(is_resource($fp))fclose($fp);if($work!==null)dw_cleanup($work);if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
}
