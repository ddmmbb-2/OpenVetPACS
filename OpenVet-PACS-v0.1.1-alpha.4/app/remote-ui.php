<?php
declare(strict_types=1);
// UI tracking only. The persistent jobs table and worker remain authoritative.
function remote_status_label(string $status): string {
 return match($status){'queued'=>'等待中','running'=>'處理中','done'=>'完成','review'=>'已處理，待核對','failed'=>'失敗','interrupted'=>'已中斷',default=>'未知'};
}
function remote_search_defaults(?array $job,array $query=[]):array {
 $p=$job?jdecode($job['payload']):[];$today=date('Y-m-d');
 $date=(string)($p['date']??'');$parts=explode('-',$date,2);
 $fmt=fn($d)=>preg_match('/^\d{8}$/D',$d)?substr($d,0,4).'-'.substr($d,4,2).'-'.substr($d,6,2):'';
 return ['node'=>(int)($job['node_id']??0),'from'=>$job?$fmt($parts[0]):($query['from']??$today),'to'=>$job?$fmt($parts[1]??$parts[0]):($query['to']??$today),'patient'=>(string)($p['patient']??''),'name'=>(string)($p['name']??'')];
}
function remote_tracked(int $findId):array {
 $map=$_SESSION['remote_imports'][$findId]??[];return is_array($map)?$map:[];
}
function remote_track(int $findId,array $map):void {
 $_SESSION['remote_imports']??=[];
 unset($_SESSION['remote_imports'][$findId]);$_SESSION['remote_imports'][$findId]=$map;
 while(count($_SESSION['remote_imports'])>10){$first=array_key_first($_SESSION['remote_imports']);unset($_SESSION['remote_imports'][$first]);}
}
function remote_progress(int $findId):array {
 $map=remote_tracked($findId);$items=[];
 if(!$map)return $items;
 foreach(array_chunk(array_values($map),400) as $ids){
  $jobs=sql('SELECT id,status,result,payload FROM jobs WHERE kind=\'get\' AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids)->fetchAll();
  foreach($jobs as $j){$p=jdecode($j['payload']);$u=$p['uid']??'';if(($map[$u]??null)!==(int)$j['id'])continue;
   $status=$j['status'];$label=remote_status_label($status);$detail='';
   if(in_array($status,['review','failed'],true)){
    try{$r=jdecode($j['result']);if(isset($r['indexed'])){$label=($status==='review'?'已入庫，待核對':'匯入異常').' · 新增 '.(int)$r['indexed'].' / 已存在 '.(int)($r['duplicate']??0);if(($r['count_match']??null)===false)$label.=' · 數量不符';if(($r['failed']??0)||($r['conflict']??0))$label.=' · 失敗/衝突 '.((int)($r['failed']??0)+(int)($r['conflict']??0));} $detail=(string)($r['error']??$r['note']??'');}catch(Throwable $e){}
   }
   $items[]=['uid'=>$u,'id'=>(int)$j['id'],'status'=>$status,'label'=>$label,'detail'=>$detail];
  }
 }
 return $items;
}
