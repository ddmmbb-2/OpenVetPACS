<?php
declare(strict_types=1);
require_once __DIR__.'/../app/share.php';
header('Cache-Control: private, no-store, max-age=0');header('Referrer-Policy: no-referrer');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow, noarchive');header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' blob:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'; object-src 'none'");
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);header('Allow: GET');exit;}
$action=$_GET['action']??'';
if($action!==''){
 require_once ROOT.'/app/guest-share.php';
 $fail=function(int $code,string $msg):never{http_response_code($code);header('Content-Type: application/json; charset=utf-8');echo jencode(['error'=>$msg]);exit;};
 try{
  if(!is_file(dirp('pacs.sqlite'))||share_setting('share_base')==='')$fail(404,'分享未啟用');
  $token=$_SERVER['HTTP_X_OPENVET_SHARE']??'';if(!is_string($token)||!($link=share_lookup($token)))$fail(403,'分享不存在、已到期或已撤銷');
  if(!empty($link['allow_dicom']))$fail(403,'請使用線上閱片器');
  compression_read_guard();
  $u=$link['study_uid'];$st=share_study($u);
  if($action==='list'){
   $images=sql("SELECT i.uid FROM instances i JOIN series s ON s.uid=i.series_uid WHERE s.study_uid=? AND s.modality IN ('DX','CR') AND i.frames=1 ORDER BY s.uid,i.uid LIMIT 200",[$u])->fetchAll(PDO::FETCH_COLUMN);
   header('Content-Type: application/json; charset=utf-8');echo jencode(['hospital'=>share_setting('share_hospital')?:'OpenVet PACS','date'=>$st['study_date'],'expires'=>(int)$link['expires'],'expiryDate'=>share_date((int)$link['expires']),'images'=>array_map(fn($real)=>guest_alias($token,'instance',$real),$images)]);exit;
  }
  if($action!=='image')$fail(404,'未知操作');
  $image=$_GET['uid']??'';if(!is_string($image))$fail(404,'找不到影像');
  $candidates=sql("SELECT i.uid FROM instances i JOIN series s ON s.uid=i.series_uid WHERE s.study_uid=? AND s.modality IN ('DX','CR') AND i.frames=1 ORDER BY s.uid,i.uid LIMIT 200",[$u])->fetchAll(PDO::FETCH_COLUMN);
  try{$real=guest_resolve($token,'instance',$image,$candidates);}catch(DwError){$fail(404,'找不到影像');}
  if(!($r=share_instance($u,$real)))$fail(404,'找不到影像');
  // Limit simultaneous decoder invocations across all guest requests. No public image cache.
  $lock=fopen(dirp('share-render.lock'),'c');if(!$lock)$fail(503,'影像服務暫時無法使用');
  if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);header('Retry-After: 2');$fail(429,'影像處理中，請稍後重試');}
  $dir=null;$err=null;
  try{
   if((int)$r['bytes']>67108864)throw new RuntimeException('影像超過預覽大小限制');
   $src=instance_file($r,true);$dir=dw_work();$out=$dir.'/preview.png';
   if($r['transfer_syntax']===J2K_TS){$decodeLock=compression_view_lock();try{$src=compression_view_raw($r,$src,$dir);}finally{flock($decodeLock,LOCK_UN);fclose($decodeLock);}}
   $result=runtool('dcmj2pnm',['+F','1','+Wm','+on',$src,$out],$dir,25);
   clearstatcache(true,$out);if($result['code']!==0||!is_file($out)||filesize($out)>33554432||filesize($out)<8)throw new RuntimeException('影像格式不支援或轉換失敗');
   $f=fopen($out,'rb');if(!$f)throw new RuntimeException('無法讀取預覽');$sig=fread($f,8);fclose($f);if($sig!=="\x89PNG\r\n\x1a\n")throw new RuntimeException('預覽格式錯誤');
   if(!share_lookup($token)||share_setting('share_base')===''){$err=[403,'分享已到期或撤銷'];}else{header('Content-Type: image/png');header('Content-Length: '.filesize($out));readfile($out);}
  }catch(Throwable $e){$err=[503,'無法產生影像預覽，請聯絡院方確認 DCMTK 與影像格式'];}finally{if($dir!==null)dw_cleanup($dir);flock($lock,LOCK_UN);fclose($lock);}
  if($err&&!headers_sent())$fail($err[0],$err[1]);exit;
 }catch(InvalidArgumentException){$fail(404,'找不到影像');}catch(Throwable){$fail(503,'分享暫時無法使用');}
}
?><!doctype html><html lang="zh-Hant-TW"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>影像分享</title><link rel="stylesheet" href="share.css"><script defer src="share-guest.js?v=7.4"></script></head><body class="guest-body"><header class="guest-header"><div><small id="hospital">OpenVet PACS</small><h1>影像分享</h1><p id="details"></p></div><span id="position"></span></header><main class="guest-main"><p id="status" role="status">正在驗證分享連結…</p><div id="image-box" hidden><img id="preview" alt="指定檢查影像預覽"></div><div id="controls" hidden class="guest-controls"><button id="previous">上一張</button><button id="retry">重新載入</button><button id="next">下一張</button></div><p class="guest-note">僅供影像預覽，不作正式診斷用途。請妥善保管分享連結。</p></main></body></html>
