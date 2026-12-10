<?php
declare(strict_types=1);
require_once __DIR__.'/dicomweb.php';
// The standalone bundle needs a small set of top-level attributes, not bulk pixel data.
function legacy_meta_tags():array {
 return explode(' ','00080005 00080008 00080016 00080018 00080020 00080021 0008002A 00080030 00080031 00080050 00080060 00080061 00080080 00081030 0008103E 00100010 00100020 00100021 00101010 00101020 00101030 00180010 00180050 00180086 00180088 00181063 00181065 00181164 00185101 0020000D 0020000E 00200010 00200011 00200013 00200032 00200037 00200052 00200062 00201041 00201208 00280002 00280004 00280006 00280008 00280009 00280010 00280011 00280030 00280034 00280100 00280101 00280102 00280103 00280106 00280107 00281050 00281051 00281052 00281053 00281054 00282110 00282111 00282112 00282114');
}
function legacy_meta_parse(string $out):array {
 $tags=array_flip(legacy_meta_tags());$j=[];
 foreach(preg_split('/\r?\n/',$out) as $line){
  // +p prefixes nested attributes with the sequence path; never use them as top-level values.
  if(!preg_match('/^\s*\(([0-9a-f]{4}),([0-9a-f]{4})\)\s+([A-Z]{2})\s+(.*?)\s+#\s*\d+/i',$line,$m))continue;
  $tag=strtoupper($m[1].$m[2]);if(!isset($tags[$tag])||isset($j[$tag]))continue;
  $vr=strtoupper($m[3]);$v=trim($m[4]);if(str_starts_with($v,'(')&&$vr!=='AT'){$j[$tag]=['vr'=>$vr];continue;}
  if(str_starts_with($v,'[')&&str_ends_with($v,']'))$v=substr($v,1,-1);
  if($v===''||!preg_match('//u',$v)){$j[$tag]=['vr'=>$vr];continue;}
  $values=in_array($vr,['LT','ST','UT','UR'],true)?[$v]:explode('\\',$v);
  if($vr==='PN')$values=array_map(fn($x)=>['Alphabetic'=>explode('=',$x)[0]],$values);
  elseif(in_array($vr,['US','SS','UL','SL','IS','DS','FL','FD'],true)){
   if(count(array_filter($values,'is_numeric'))!==count($values))continue;
   $values=array_map(fn($x)=>in_array($vr,['DS','FL','FD'],true)?(float)$x:(int)$x,$values);
  }elseif($vr==='AT'){$values=array_map(fn($x)=>strtoupper(str_replace(['(',')',','],'',$x)),$values);if(count(array_filter($values,fn($x)=>preg_match('/^[A-F0-9]{8}$/D',$x)))!==count($values))continue;}
  $j[$tag]=['vr'=>$vr,'Value'=>$values];
 }
 return $j;
}
function legacy_meta_validate(array $j,array $r):array {
 foreach(['00080018'=>'uid','0020000E'=>'series_uid','0020000D'=>'study_uid','00080016'=>'sop_class'] as $tag=>$key)if(tagval($j,$tag)!==$r[$key])dw_fail(422,'2D Metadata UID 與索引不一致');
 foreach(['00280010','00280011','00280002','00280100','00280101','00280102','00280103'] as $tag){if(tagval($j,$tag)===''||!is_numeric(tagval($j,$tag)))dw_fail(422,'2D Metadata 缺少必要影像欄位 '.$tag);}
 if((int)tagval($j,'00280010')<1||(int)tagval($j,'00280011')<1||(int)tagval($j,'00280002')<1||(int)tagval($j,'00280100')<1||tagval($j,'00280004')==='')dw_fail(422,'2D Metadata 影像尺寸或格式無效');
 if(!in_array(tagval($j,'00280004'),['MONOCHROME1','MONOCHROME2','RGB','YBR_FULL','YBR_FULL_422'],true))dw_fail(406,'此 2D 影像色彩格式尚未支援，請下載原始 DICOM');
 return $j;
}
function legacy_meta_one(array $r,string $dir):array {
 $f=instance_file($r,false);$args=['-M','-E','+fo','+p','-Un','+L'];foreach(legacy_meta_tags() as $t){$args[]='+P';$args[]=substr($t,0,4).','.substr($t,4);}
 $res=runtool('dcmdump',[...$args,'+U8',$f],$dir,60);
 if($res['code']!==0){$res=runtool('dcmdump',[...$args,$f],$dir,60);if($res['code']!==0)dw_fail(422,'DCMTK 2D Metadata 解析失敗（dcmdump exit '.$res['code'].'）');}
 $j=legacy_meta_parse($res['out']);return legacy_meta_validate($j,$r);
}
function legacy_meta_study(array $route,?callable $authorize=null,?callable $transform=null):void {
 [$kind,$st,$se,$in]=$route;if($kind!=='metadata')dw_fail(404,'未知 2D Metadata 端點');
 if(!dw_accept('application/dicom+json')&&!dw_accept('application/json'))dw_fail(406,'不支援 Metadata 格式');
 $rows=dw_rows($st,$se,$in);$all=[];$total=0;
 foreach($rows as $r){$dir=dw_work();try{$m=legacy_meta_one($r,$dir);$total+=strlen(jencode($m));if($total>33554432)dw_fail(413,'2D Metadata 過大');$all[]=$transform!==null?$transform($m):$m;}finally{dw_cleanup($dir);}}
 if($authorize!==null)$authorize();
 dw_json($all);
}
