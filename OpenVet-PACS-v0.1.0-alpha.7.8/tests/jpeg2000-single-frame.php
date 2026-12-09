<?php
require __DIR__.'/../app/compression.php';
function check(bool $ok,string $name):void {if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
function el(int $g,int $e,string $vr,string $v):string {return pack('vv',$g,$e).$vr.(in_array($vr,['SQ','OW','OB'],true)?"\0\0".pack('V',strlen($v)):pack('v',strlen($v))).$v;}
function rejected(string $path,string $v,string $name):void {file_put_contents($path,$v);try{compression_single_frame_hash($path);}catch(RuntimeException $e){echo "PASS $name\n";return;}throw new RuntimeException('Accepted '.$name);}
$f=tempnam(sys_get_temp_dir(),'pacs-sf-');
try{
 $base=el(0x0008,0x0018,'UI',"1.2.3\0").el(0x0028,0x0004,'CS','MONOCHROME2 ');
 $frame=el(0x0028,8,'IS','1 ');$rows=el(0x0028,0x0010,'US',pack('v',2));$pixels=el(0x7fe0,0x0010,'OW',pack('v*',1,2,3,4));
 file_put_contents($f,$base.$rows.$pixels);$h=compression_single_frame_hash($f);
 check($h==='sf1:'.hash('sha256',$base.$rows.$pixels),'unchanged dataset bytes');
 file_put_contents($f,$base.$frame.$rows.$pixels);check(compression_single_frame_hash($f)===$h,'absent vs 1');
 file_put_contents($f,$base.el(0x0028,8,'IS','01').$rows.$pixels);check(compression_single_frame_hash($f)===$h,'single-frame IS numeric equivalence');
 file_put_contents($f,$base.$frame.$rows.el(0x7fe0,0x0010,'OW',pack('v*',1,2,3,5)));check(compression_single_frame_hash($f)!==$h,'changed pixel rejected');
 file_put_contents($f,$base.$frame.el(0x0028,0x0010,'US',pack('v',3)).$pixels);check(compression_single_frame_hash($f)!==$h,'changed metadata rejected');
 file_put_contents($f,$base.$frame.$rows.el(0x0029,0x1000,'OB','ab').$pixels);check(compression_single_frame_hash($f)!==$h,'private tag difference retained');
 $nested=el(0x0008,0x1111,'SQ',pack('vvV',0xfffe,0xe000,strlen($frame)).$frame);
 file_put_contents($f,$nested.$base.$rows.$pixels);$nestedHash=compression_single_frame_hash($f);
 file_put_contents($f,$nested.$base.$frame.$rows.$pixels);check(compression_single_frame_hash($f)===$nestedHash,'nested bytes preserved, top-level ignored');
 $other=el(0x0028,8,'IS','2 ');file_put_contents($f,el(0x0008,0x1111,'SQ',pack('vvV',0xfffe,0xe000,strlen($other)).$other).$base.$rows.$pixels);check(compression_single_frame_hash($f)!==$nestedHash,'nested Number of Frames change rejected');
 foreach(['2 ','0 ','  ','1\\2 ','-1'] as $v)rejected($f,$base.el(0x0028,8,'IS',$v).$rows.$pixels,'invalid/non-single '.$v);
 rejected($f,$base.$frame.$frame.$rows.$pixels,'duplicate frames tag');
 rejected($f,$base.$frame.$rows.substr($pixels,0,-1),'truncated pixel data');
 rejected($f,$base.el(0x0028,8,'US',pack('v',1)).$rows.$pixels,'incorrect frames VR');
 check(compression_classic_dxcr('1.2.840.10008.5.1.4.1.1.1'),'classic CR allowed');
 check(compression_classic_dxcr('1.2.840.10008.5.1.4.1.1.1.1'),'classic DX allowed');
 check(!compression_classic_dxcr('1.2.840.10008.5.1.4.1.1.7.3'),'multiframe SOP not allowed');
 check(compression_single_frame([])&&compression_single_frame(['0028,0008'=>'1'])&&!compression_single_frame(['0028,0008'=>''])&&!compression_single_frame(['0028,0008'=>'2']),'frame metadata checks');
}finally{unlink($f);}
