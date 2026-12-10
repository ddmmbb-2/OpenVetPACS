<?php
declare(strict_types=1);
require_once __DIR__.'/../app/bootstrap.php';
require_once ROOT.'/app/dicomweb.php';
require_once ROOT.'/app/legacy-metadata.php';
header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');
try {
 if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');dw_fail(405,'僅允許 GET');}
 if(!is_file(dirp('pacs.sqlite')))dw_fail(503,'PACS 尚未就緒');
 session_name('OPENVETPACS');ini_set('session.use_strict_mode','1');session_set_cookie_params(['httponly'=>true,'secure'=>(bool)cfg()['secure_cookie'],'samesite'=>'Strict']);session_start();$token=$_SESSION['auth']??'';session_write_close();
 if(!is_string($token)||$token===''||!in_array(sql('SELECT role FROM auth_sessions WHERE token_hash=? AND expires>?',[hash('sha256',$token),time()])->fetchColumn(),['admin','user'],true))dw_fail(401,'請先登入 OpenVet PACS');
 compression_read_guard();
 $path=$_SERVER['PATH_INFO']??'';if(str_starts_with($path,'/legacy/')){legacy_meta_study(dw_path(substr($path,7)));}elseif(trim($path,'/')==='wadouri'){dw_wadouri($_GET);}else{dw_dispatch(dw_path($path),$_GET);}
}catch(Throwable $e){if(!headers_sent()){http_response_code($e instanceof DwError?$e->status:($e instanceof InvalidArgumentException?400:500));header('Content-Type: application/json; charset=utf-8');echo jencode(['error'=>$e instanceof DwError?$e->getMessage():($e instanceof InvalidArgumentException?'查詢參數錯誤':'影像 API 處理失敗，請檢查 DCMTK、SQLite 或儲存檔案')]);}else error_log('OpenVet DICOMweb stream interrupted');}
