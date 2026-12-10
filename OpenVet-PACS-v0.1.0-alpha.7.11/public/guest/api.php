<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/guest-share.php';
require_once ROOT.'/app/legacy-metadata.php';
guest_headers();header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
try {
 if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');dw_fail(405,'僅允許 GET');}
 [$handle,$path]=guest_path($_SERVER['PATH_INFO']??'');$r=guest_authorize($handle);$study=$r['study_uid'];
 compression_read_guard();
 $check=fn()=>guest_authorize($handle);
 $alias=fn(array $m)=>guest_alias_metadata($m,$r['guest_token']);
 if($path==='/status'){header('Content-Type: application/json; charset=utf-8');echo jencode(['expiryDate'=>share_date((int)$r['expires'])]);exit;}
 // Limit ZIP to the exact study held by the server-side authorization, never request UID.
 if($path==='/zip'){send_study_zip($study,'guest',$check,'OpenVet-DICOM.zip');}
 [$action,$route,$q]=guest_route($path,$_GET,$r,guest_ids($r));
 if($action==='wado'){dw_wadouri($q,$check);}
 elseif($action==='legacy'){legacy_meta_study($route,$check,$alias);}
 else{if(!dw_accept('application/dicom+json')&&!dw_accept('application/json'))dw_fail(406,'不支援的查詢格式');$data=dw_qido($route[0],$route[1],$route[2],$q);$check();dw_json(array_map($alias,$data));}
}catch(Throwable $e){guest_json_error($e);}
