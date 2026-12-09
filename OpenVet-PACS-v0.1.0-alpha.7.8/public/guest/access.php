<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/guest-share.php';
guest_headers();header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
try {
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');dw_fail(405,'僅允許 POST');}
 if(!is_file(dirp('pacs.sqlite'))||share_setting('share_base')==='')dw_fail(403,'分享未啟用');
 $body=file_get_contents('php://input',false,null,0,1024);$q=json_decode($body?:'',true);$token=$q['token']??'';
 if(!is_string($token)||!($r=share_lookup($token)))dw_fail(403,'分享不存在、已到期或已撤銷');
 header('Content-Type: application/json; charset=utf-8');
 if(!(int)$r['allow_dicom']){echo jencode(['mode'=>'preview']);exit;}
 $handle=guest_handle($token);$study=guest_alias($token,'study',$r['study_uid']);$base=share_base_validate(share_setting('share_base'));
 $cookiePath=rtrim((string)parse_url($base,PHP_URL_PATH),'/').'/guest/';
 if(!setcookie(guest_cookie($handle),$token,['expires'=>0,'path'=>$cookiePath,'secure'=>true,'httponly'=>true,'samesite'=>'Strict']))dw_fail(503,'無法建立閱片憑證');
 echo jencode(['mode'=>'viewer','handle'=>$handle,'study'=>$study]);
}catch(Throwable $e){guest_json_error($e);}
