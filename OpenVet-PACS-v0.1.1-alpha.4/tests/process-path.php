<?php
require __DIR__.'/../app/service.php';
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
check(ROOT===dirname(__DIR__),'project root has no app/.. suffix');
check(process_directory(ROOT)===ROOT,'absolute project cwd retained');
check(process_file(__FILE__)===__FILE__,'absolute script path retained');
foreach(['missing-relative-dir',ROOT.'/missing-'.bin2hex(random_bytes(8))] as $bad){
 try{process_directory($bad);throw new LogicException('invalid path accepted');}catch(RuntimeException $e){check(str_contains($e->getMessage(),$bad),'invalid cwd gives explicit diagnostic');}
}
$dir=sys_get_temp_dir().'/pacs cwd '.bin2hex(random_bytes(6));mkdir($dir);
try{
 $cwd=process_directory($dir);
 $p=proc_open([...cli_runtime_args(),'-r','echo getcwd();'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$cwd,null,['bypass_shell'=>true]);
 check(is_resource($p),'real process starts with explicit cwd');fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);
 check($code===0&&$err===''&&realpath($out)===realpath($dir),'child cwd correct with spaces');
}finally{rmdir($dir);}
