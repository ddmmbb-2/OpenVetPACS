<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/guest-share.php';
guest_headers();
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' blob:; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self' blob: data:; worker-src 'self' blob:; frame-ancestors 'none'; object-src 'none'; base-uri 'none'; form-action 'none'");
try{
 if(($_SERVER['REQUEST_METHOD']??'')!=='GET')dw_fail(405,'僅允許 GET');
 [$handle,$path]=guest_path($_SERVER['PATH_INFO']??'');$alias=legacy_viewer_uid($path);$r=guest_authorize($handle);if(!hash_equals(guest_study_alias($r),$alias))dw_fail(403,'不允許存取其他檢查');
 if(!legacy_viewer_ready())dw_fail(503,'院方尚未安裝線上閱片器');
 share_study($r['study_uid']);$version=(string)filemtime(ROOT.'/public/ohif/ohif1.03_min.js');
}catch(Throwable $e){http_response_code($e instanceof DwError?$e->status:503);echo '<!doctype html><meta charset="utf-8"><title>影像分享</title><p>分享不存在、已到期、已撤銷或暫時無法使用。請重新掃描 QR Code 或聯絡院方。</p>';exit;}
?><!doctype html><html lang="zh-Hant-TW"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>OpenVet PACS 影像分享</title><style>html,body{margin:0;width:100%;height:100%;background:#000;color:#eee}body{display:flex;flex-direction:column}#share-bar{box-sizing:border-box;flex:none;min-height:48px;padding:6px 12px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;background:#18242f;color:#eef4fa;font:14px system-ui;z-index:10000}#share-bar a{margin-left:auto;color:#fff;background:#28688a;padding:7px 12px;border-radius:5px;text-decoration:none;font-weight:600}#root{flex:1;min-height:0;width:100%;position:relative;overflow:auto}#root>p{padding:1rem;font:16px system-ui}#expiry{font-size:12px;color:#cbd5df}#zip[hidden]{display:none}</style></head><body><div id="share-bar"><strong>影像分享</strong><span id="expiry">有效至 <?=htmlspecialchars(share_date((int)$r['expires']),ENT_QUOTES,'UTF-8')?></span><a id="zip" href="#" download>下載 DICOM ZIP</a></div><div id="root"><p>正在載入閱片器…</p></div><noscript>請啟用 JavaScript。</noscript><script>
(function(){
 const root=document.getElementById('root');
 const match=location.pathname.match(/^(.*\/guest\/)viewer\.php\/([a-f0-9]{32})\/viewer\/([0-9.]+)\/?$/);
 if(!match){root.textContent='閱片網址格式錯誤。';return;}
 const guestDir=new URL(match[1],location.origin);
 const scriptBase=new URL('viewer.php/'+match[2],guestDir);
 const viewerDir=new URL('../ohif/',guestDir);
 const api=new URL('api.php/'+match[2],guestDir).href;
 const studyUID=match[3];
 const download=document.getElementById('zip');download.href=api+'/zip';
 let stopped=false;
 const invalidate=message=>{stopped=true;download.removeAttribute('href');download.hidden=true;document.getElementById('expiry').textContent=message;root.replaceChildren();root.textContent=message;};
 async function verify(){try{const res=await fetch(api+'/status',{credentials:'same-origin',cache:'no-store'});if(!res.ok){invalidate('分享已失效或暫時無法確認，請重新掃描 QR Code。');return;}const d=await res.json();document.getElementById('expiry').textContent='有效至 '+d.expiryDate;if(!stopped)setTimeout(verify,15000);}catch(e){invalidate('無法確認分享有效性，請重新掃描 QR Code。');}}
 verify();
 const metaURL=api+'/legacy/studies/'+studyUID+'/metadata';
 const showError=function(message){if(!stopped)root.textContent=message;};
 const script=document.createElement('script');
 script.src=new URL('ohif1.03_min.js?v=<?= $version ?>',viewerDir).href;
 script.onerror=function(){root.textContent='無法載入 ohif1.03_min.js，請確認檔案與網站權限。';};
 script.onload=async function(){
  if(stopped)return;
  const viewer=window.OHIFViewer||window.OHIFStandaloneViewer;
  if(!viewer||typeof viewer.installViewer!=='function'){root.textContent='OHIF 單檔版本不相容：缺少 installViewer。';return;}
  try{
   const res=await fetch(metaURL,{headers:{Accept:'application/dicom+json'},credentials:'same-origin',cache:'no-store'});
   let data;try{data=await res.json();}catch(e){throw new Error('Metadata HTTP '+res.status+'：不是有效 JSON（請確認 PHP PATH_INFO／反代設定）');}
   if(!res.ok)throw new Error('Metadata HTTP '+res.status+'：'+(data.error||'請檢查 API'));
   if(stopped)return;
   if(!Array.isArray(data)||!data.length)throw new Error('Metadata 沒有影像資料');
   const observer=new MutationObserver(function(){if(root.textContent.trim()==='Error: true'){observer.disconnect();showError('OHIF 無法建立閱片資料。請聯絡院方，或下載 DICOM ZIP 使用其他閱片器。');}});observer.observe(root,{childList:true,subtree:true,characterData:true});
   viewer.installViewer({routerBasename:scriptBase.pathname+'/',showStudyList:false,servers:{dicomWeb:[{name:'OpenVet PACS',type:'dicomWeb',active:true,wadoUriRoot:api+'/wadouri',qidoRoot:api,wadoRoot:api+'/legacy',qidoSupportsIncludeField:false,imageRendering:'wadouri',thumbnailRendering:'wadouri'}]}},'root',function(){});}catch(e){showError('閱片失敗：'+(e.message||String(e)));console.error(e);}
 };
 document.head.appendChild(script);
})();
</script></body></html>
