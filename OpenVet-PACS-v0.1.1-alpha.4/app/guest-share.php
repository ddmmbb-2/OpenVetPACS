<?php
declare(strict_types=1);
require_once __DIR__.'/share.php';
require_once __DIR__.'/dicomweb.php';
function guest_headers():void {
 header('Cache-Control: private, no-store, max-age=0');header('Referrer-Policy: no-referrer');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow, noarchive');header('X-Frame-Options: DENY');
}
// Per-share opaque aliases derived from the random 256-bit QR credential.
// No public sequence number or original UID; aliases are not credentials.
function guest_handle(string $token):string{return substr(hash_hmac('sha256','openvet:guest:handle:v1',$token),0,32);}
function guest_alias(string $token,string $kind,string $real):string {
 // 2.25 decimal UID syntax keeps the legacy OHIF router / DICOM JSON compatible.
 $bytes=substr(hash_hmac('sha256','openvet:guest:uid:v1:'.$kind.':'.$real,$token,true),0,16);
 $decimal='0';foreach(unpack('C*',$bytes) as $b){$carry=$b;$next='';for($i=strlen($decimal)-1;$i>=0;$i--){$n=((int)$decimal[$i])*256+$carry;$next=($n%10).$next;$carry=intdiv($n,10);}while($carry){$next=($carry%10).$next;$carry=intdiv($carry,10);}$decimal=ltrim($next,'0')?:'0';}return '2.25.'.$decimal;
}
function guest_path(string $p):array {
 if(!preg_match('~^/([a-f0-9]{32})(/.*)$~D',$p,$m))dw_fail(404,'分享路徑錯誤');return [$m[1],$m[2]];
}
function guest_cookie(string $handle):string{return 'OPENVETSHARE_'.$handle;}
function guest_authorize(string $handle):array {
 if(!is_file(dirp('pacs.sqlite'))||share_setting('share_base')==='')dw_fail(403,'分享未啟用');
 $token=$_COOKIE[guest_cookie($handle)]??'';$r=is_string($token)?share_lookup($token):null;
 if(!$r||!hash_equals(guest_handle($token),$handle)||!(int)$r['allow_dicom'])dw_fail(403,'分享不存在、已到期、已撤銷或無此檢查權限');
 $r['guest_token']=$token;return $r;
}
function guest_resolve(string $token,string $kind,string $alias,array $candidates):string {
 $real=null;foreach($candidates as $candidate){$candidate=(string)$candidate;if(hash_equals(guest_alias($token,$kind,$candidate),$alias)){if($real!==null&&$real!==$candidate)dw_fail(503,'分享識別衝突');$real=$candidate;}}
 if($real===null)dw_fail(403,'不允許存取其他檢查或影像');return $real;
}
function guest_study_alias(array $r):string{return guest_alias($r['guest_token'],'study',$r['study_uid']);}
function guest_ids(array $r):array {
 $rows=sql('SELECT s.uid AS series_uid,i.uid AS instance_uid FROM series s LEFT JOIN instances i ON i.series_uid=s.uid WHERE s.study_uid=?',[$r['study_uid']])->fetchAll();$series=[];$instances=[];
 foreach($rows as $row){$s=$row['series_uid'];$series[$s]=$s;if($row['instance_uid']!==null)$instances[$s][]=$row['instance_uid'];}return [array_values($series),$instances];
}
function guest_alias_metadata(array $data,string $token):array {
 // Preserve SOP Class / Transfer Syntax. Alias identity and frame of reference only.
 foreach(['0020000D'=>'study','0020000E'=>'series','00080018'=>'instance','00200052'=>'frame'] as $tag=>$kind){if(isset($data[$tag]['Value']))$data[$tag]['Value']=array_map(fn($v)=>guest_alias($token,$kind,(string)$v),$data[$tag]['Value']);}return $data;
}
function guest_route(string $path,array $q,array $r,array $ids):array {
 $token=$r['guest_token'];$study=$r['study_uid'];[$series,$instances]=$ids;
 $resolveStudy=fn(string $v)=>guest_resolve($token,'study',$v,[$study]);
 $resolveSeries=fn(string $v)=>guest_resolve($token,'series',$v,$series);
 $resolveInstance=fn(string $v,?string $s)=>guest_resolve($token,'instance',$v,$s===null?array_merge([], ...array_values($instances)):($instances[$s]??[]));
 if($path==='/wadouri') {[$st,$se,$in]=dw_wado_keys($q);$q['studyUID']=$resolveStudy($st);$q['seriesUID']=$resolveSeries($se);$q['objectUID']=$resolveInstance($in,$q['seriesUID']);return ['wado',null,$q];}
 $legacy=str_starts_with($path,'/legacy/');$route=dw_path($legacy?substr($path,7):$path);[$kind,$st,$se,$in]=$route;
 if($kind==='studies'&&!$legacy){return ['qido',$route,['StudyInstanceUID'=>$study,'limit'=>'1']];}
 $route[1]=$resolveStudy($st);if($se!==null)$route[2]=$resolveSeries($se);if($in!==null)$route[3]=$resolveInstance($in,$route[2]);
 if($legacy&&$kind==='metadata')return ['legacy',$route,[]];
 if(!$legacy&&in_array($kind,['series','instances'],true)){
  // Translate identity filters instead of forwarding raw client UID filters.
  foreach(['SeriesInstanceUID'=>['0020000E',$resolveSeries],'SOPInstanceUID'=>['00080018',fn($v)=>$resolveInstance($v,$route[2])]] as $key=>[$tag,$resolver]){
   $v=dw_param($q,$key,$tag);unset($q[$tag],$q[$key]);if($v!=='')$q[$key]=$resolver($v);
  }return ['qido',$route,$q];
 }
 dw_fail(404,'此端點未對分享開放');
}
function guest_json_error(Throwable $e):void {if(!headers_sent()){http_response_code($e instanceof DwError?$e->status:($e instanceof InvalidArgumentException?400:503));header('Content-Type: application/json; charset=utf-8');echo jencode(['error'=>$e instanceof DwError?$e->getMessage():'分享暫時無法使用，請聯絡院方']);}}
