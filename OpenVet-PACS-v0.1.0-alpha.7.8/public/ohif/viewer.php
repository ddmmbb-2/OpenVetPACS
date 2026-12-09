<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/legacy-viewer.php';
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
// Legacy bundle injects CSS and may create blob workers or use eval. No remote network resources.
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' blob:; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self' blob: data:; worker-src 'self' blob:; frame-ancestors 'self'; object-src 'none'; base-uri 'none'");
function viewer_error(int $code,string $message):never {http_response_code($code);echo '<!doctype html><meta charset="utf-8"><title>OpenVet PACS</title><p>'.htmlspecialchars($message,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';exit;}
try {
 if(($_SERVER['REQUEST_METHOD']??'')!=='GET')viewer_error(405,'僅允許 GET');
 if(!is_file(dirp('pacs.sqlite')))viewer_error(503,'PACS 尚未就緒');
 session_name('OPENVETPACS');ini_set('session.use_strict_mode','1');session_set_cookie_params(['httponly'=>true,'secure'=>(bool)cfg()['secure_cookie'],'samesite'=>'Strict']);session_start();$token=$_SESSION['auth']??'';session_write_close();
 if(!is_string($token)||$token===''||!in_array(sql('SELECT role FROM auth_sessions WHERE token_hash=? AND expires>?',[hash('sha256',$token),time()])->fetchColumn(),['admin','user'],true))viewer_error(401,'請先登入 OpenVet PACS，再從影像查詢開啟閱片。');
 $uid=legacy_viewer_uid($_SERVER['PATH_INFO']??'');
 if(!sql('SELECT 1 FROM studies WHERE uid=?',[$uid])->fetchColumn())viewer_error(404,'找不到檢查');
 $mods=(string)sql('SELECT group_concat(DISTINCT modality) FROM series WHERE study_uid=?',[$uid])->fetchColumn();
 if(!legacy_study_supported($mods))viewer_error(415,'CT / MRI 請下載原始 DICOM 並使用專用閱片軟體。');
 if(!legacy_viewer_ready())viewer_error(503,'請將 ohif1.03_min.js 放在 public/ohif/');
 $version=(string)filemtime(__DIR__.'/ohif1.03_min.js');
}catch(InvalidArgumentException){viewer_error(400,'閱片路徑錯誤');}catch(Throwable){viewer_error(503,'閱片入口尚未就緒，請確認 PHP 與資料庫。');}
?><!doctype html><html lang="zh-Hant-TW"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>OpenVet PACS 閱片</title><style>html,body,#root{margin:0;width:100%;height:100%;background:#000;color:#eee}#root>p{padding:1rem;font:16px system-ui}</style></head><body><div id="root"><p>正在載入閱片器…</p></div><noscript>請啟用 JavaScript。</noscript><script>
(function(){
 const root=document.getElementById('root');
 const match=location.pathname.match(/^(.*\/ohif\/viewer\.php)\/viewer\/[0-9.]+\/?$/);
 if(!match){root.textContent='閱片網址格式錯誤。';return;}
 const scriptBase=new URL(match[1],location.origin);
 const viewerDir=new URL('./',scriptBase);
 const api=new URL('../dicomweb.php',viewerDir).href;
 const studyUID=location.pathname.match(/\/viewer\/([0-9.]+)\/?$/)[1];
 const metaURL=api+'/legacy/studies/'+studyUID+'/metadata';
 const showError=function(message){root.textContent=message;const p=document.createElement('p');const a=document.createElement('a');a.href=metaURL;a.textContent='查看 Metadata API 回應';a.style.color='#8cd3ff';a.target='_blank';a.rel='noopener';p.appendChild(a);root.appendChild(p);};
 const script=document.createElement('script');
 script.src=new URL('ohif1.03_min.js?v=<?= $version ?>',viewerDir).href;
 script.onerror=function(){root.textContent='無法載入 ohif1.03_min.js，請確認檔案與網站權限。';};
 script.onload=async function(){
  const viewer=window.OHIFViewer||window.OHIFStandaloneViewer;
  if(!viewer||typeof viewer.installViewer!=='function'){root.textContent='OHIF 單檔版本不相容：缺少 installViewer。';return;}
  try{
   const res=await fetch(metaURL,{headers:{Accept:'application/dicom+json'},credentials:'same-origin',cache:'no-store'});
   let data;try{data=await res.json();}catch(e){throw new Error('Metadata HTTP '+res.status+'：不是有效 JSON（請確認 PHP PATH_INFO／反代設定）');}
   if(!res.ok)throw new Error('Metadata HTTP '+res.status+'：'+(data.error||'請檢查 API'));
   if(!Array.isArray(data)||!data.length)throw new Error('Metadata 沒有影像資料');
   const observer=new MutationObserver(function(){if(root.textContent.trim()==='Error: true'){observer.disconnect();showError('OHIF 無法建立閱片資料。Metadata 已取得，請檢查 F12 Console 與 Network 的 WADO-URI 請求。');}});observer.observe(root,{childList:true,subtree:true,characterData:true});
   viewer.installViewer({routerBasename:scriptBase.pathname+'/',showStudyList:false,servers:{dicomWeb:[{name:'OpenVet PACS',type:'dicomWeb',active:true,wadoUriRoot:api+'/wadouri',qidoRoot:api,wadoRoot:api+'/legacy',qidoSupportsIncludeField:false,imageRendering:'wadouri',thumbnailRendering:'wadouri'}]}},'root',function(){});}catch(e){showError('閱片失敗：'+(e.message||String(e)));console.error(e);}
 };
 document.head.appendChild(script);
})();
</script></body></html>
