<?php
require __DIR__.'/../app/receiver.php';
function verify($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
verify(receipt_name('DX.X.1.2.3.dcm')&&receipt_name('IMG-20261208.DCM'),'allow varied generated filenames');
verify(!receipt_name('../x.dcm')&&!receipt_name('x.php')&&!receipt_name('a/b.dcm'),'reject unsafe paths');
$p=['size'=>1024,'mtime'=>999999,'at'=>90];$c=['size'=>1024,'mtime'=>999999];
verify(receipt_stable($p,$c,100),'stable observations even with future mtime');
verify(!receipt_stable($p,$c,99),'require ten seconds');
verify(!receipt_stable($p,array_replace($c,['size'=>1025]),100),'growing file is not ready');
verify(!receipt_stable($p,array_replace($c,['mtime'=>99]),100),'changed mtime is not ready');
verify(!receipt_stable(array_replace($p,['size'=>0]),array_replace($c,['size'=>0]),100),'empty file not ready');
verify(receipt_observe(null,$c,90)===$p,'first observation starts timer');
verify(receipt_observe($p,$c,100)===$p,'unchanged observation preserves timer across scans');
verify(receipt_observe($p,array_replace($c,['size'=>1025]),100)['at']===100,'size change resets timer');
verify(receipt_observe($p,$c,80)['at']===80,'backward system clock resets timer');
verify(array_map('receipt_retry_delay',[1,2,3,4,5,20])===[10,30,120,300,1800,1800],'retry backoff remains bounded');
$r=['code'=>0,'err'=>'W: harmless nonfatal warning','out'=>"(0008,0018) UI [1.2.3] # 6, 1\n(0028,0010) US 512 # 2, 1\n(7fe0,0010) OW 0000\\0001 # 4, 1",'log'=>'fake.log'];
verify(receipt_full_result($r)==='1.2.3','no protocol log necessary, benign warning accepted');
foreach([array_replace($r,['code'=>1]),array_replace($r,['err'=>'W: truncated data']),array_replace($r,['err'=>'E: read failed']),array_replace($r,['out'=>"(0008,0018) UI [1.2.3]\n(0028,0010) US 512"])] as $bad){$blocked=false;try{receipt_full_result($bad);}catch(RuntimeException $e){$blocked=true;}verify($blocked,'bad or missing pixel data rejected');}
