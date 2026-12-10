<?php
// No Windows, PDO_SQLite or DCMTK dependency: run a real nested PHP CLI.
require __DIR__.'/../app/service.php';
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function run_cli(array $args):array {
 $p=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
 if(!is_resource($p))throw new RuntimeException('proc_open failed');
 fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);return [proc_close($p),$out,$err];
}
if(in_array('--child',$argv,true)){
 [$code,$out,$err]=run_cli([...cli_runtime_args(),'-r','echo json_encode([php_ini_loaded_file(),ini_get("extension_dir"),getenv("EASYWEBRS_PHP_DIR")]);']);
 if($code!==0||$err!==''){fwrite(STDERR,$err);exit(1);}echo $out;exit;
}
$dir=sys_get_temp_dir().'/pacs cli '.bin2hex(random_bytes(6));mkdir($dir);mkdir($dir.'/ext');$ini=$dir.'/php.ini';
$prev=getenv('EASYWEBRS_PHP_DIR');$prevScan=getenv('PHP_INI_SCAN_DIR');
try{
 file_put_contents($ini,'extension_dir="/missing/ext"'.PHP_EOL);$before=file_get_contents($ini);putenv('EASYWEBRS_PHP_DIR='.$dir);putenv('PHP_INI_SCAN_DIR='.$dir.'/conf.d');
 [$code,$out,$err]=run_cli([PHP_BINARY,'-c',$ini,'-d','extension_dir='.$dir.'/ext','-f',__FILE__,'--','--child']);
 check($code===0&&$err==='','parent and nested CLI launch without startup errors');
 if($out===''||$out[0]!=='[')throw new RuntimeException("Unexpected output: ".$out);
 $info=json_decode($out,true,512,JSON_THROW_ON_ERROR);
 check(realpath($info[0])===realpath($ini),'explicit php.ini retained by child');
 check($info[1]===$dir.'/ext','extension_dir override retained across nested PHP launch with spaces');
 check($info[2]===$dir,'process scoped EasyWebRS environment inherited');
 check(file_get_contents($ini)===$before,'php.ini left unchanged');
}finally{putenv($prev===false?'EASYWEBRS_PHP_DIR':'EASYWEBRS_PHP_DIR='.$prev);putenv($prevScan===false?'PHP_INI_SCAN_DIR':'PHP_INI_SCAN_DIR='.$prevScan);unlink($ini);rmdir($dir.'/ext');rmdir($dir);}
