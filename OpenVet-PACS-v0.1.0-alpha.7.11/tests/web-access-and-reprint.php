<?php
declare(strict_types=1);
require __DIR__.'/../app/web-access.php';
require __DIR__.'/../app/share.php';
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);echo "PASS $message\n";}
foreach(['studies','shares','viewer','download','study_zip'] as $p)check(web_page_allowed('user',$p),'user page '.$p);
foreach(['remote','remote_status','jobs','maintenance','nodes','health','compression','unknown'] as $p)check(!web_page_allowed('user',$p)&&web_page_allowed('admin',$p),'admin-only page '.$p);
foreach(['share_create','share_expiry','share_revoke','logout'] as $a)check(web_action_allowed('user',$a),'user action '.$a);
foreach(['find','get','retry','echo','study_correct','study_delete','share_settings','node_save','node_toggle','receiver_save','receiver_start','receiver_restart','receiver_stop','receipt_retry','worker_start','worker_stop','worker_restart','cli_save','compression_save','compression_retry','unknown'] as $a)check(!web_action_allowed('user',$a)&&web_action_allowed('admin',$a),'admin-only action '.$a);
check(!web_page_allowed('guest','shares')&&!web_action_allowed('guest','share_create'),'guest cannot manage');
$n=str_repeat('a',64);$k=str_repeat('b',32);$t=share_token_from_nonce($n,$k);check(strlen($t)===64&&$t===share_token_from_nonce($n,$k),'same nonce and key reproduce token');check($t!==share_token_from_nonce(str_repeat('c',64),$k),'nonce isolates shares');check($t!==share_token_from_nonce($n,str_repeat('d',32)),'key isolates installations');
$r=['id'=>5,'token_hash'=>hash('sha256',$t),'print_nonce'=>null];$legacy=['id'=>5,'url'=>'https://example.org/share.php#'.$t];check(share_print_token($r,$legacy)===$t,'legacy session token preserved');
foreach([null,['id'=>6,'url'=>$legacy['url']],['id'=>5,'url'=>'https://example.org/share.php#'.str_repeat('e',64)]] as $bad){$rejected=false;try{share_print_token($r,$bad);}catch(RuntimeException){$rejected=true;}check($rejected,'unrecoverable or wrong legacy token rejected');}
