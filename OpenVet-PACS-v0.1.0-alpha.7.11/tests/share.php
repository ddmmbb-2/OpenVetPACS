<?php
declare(strict_types=1);
require __DIR__.'/../app/share.php';
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
check(share_default_date(new DateTimeImmutable('2026-10-31'))==='2027-02-28','calendar month clamping');
$now=(new DateTimeImmutable('2026-12-09 10:00:00'))->getTimestamp();$end=share_expiry('2026-12-09',$now);
check(date('Y-m-d H:i:s',$end)==='2026-12-10 00:00:00','Taiwan end of day');
check(share_status(['expires'=>$end,'revoked'=>null],$end-1)==='有效','valid before boundary');
check(share_status(['expires'=>$end,'revoked'=>null],$end)==='已到期','expired at boundary');
check(share_status(['expires'=>$end,'revoked'=>$now],$now)==='已撤銷','revoke overrides expiry');
foreach(['','2026-12-08','2026-02-30','2030-01-01'] as $d){try{share_expiry($d,$now);throw new LogicException('accepted bad expiry');}catch(InvalidArgumentException){check(true,'reject invalid expiry');}}
check(share_base_validate('https://example.org/pacs/public/')==='https://example.org/pacs/public','base normalization');
foreach(['http://example.org','https://example.org/a/../b','https://a.com/?q=x','https://a.com/#x','https://user:pass@a.com','https://a.com/%2e%2e'] as $v){try{share_base_validate($v);throw new LogicException('accepted bad URL');}catch(InvalidArgumentException){check(true,'reject unsafe public base');}}
check(share_lookup('invalid')===null,'malformed token rejected before DB');
