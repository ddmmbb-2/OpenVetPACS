<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/watchdog.php';
function cli_candidates(): array {
 $name=PHP_OS_FAMILY==='Windows'?'php.exe':'php';$paths=[PHP_BINDIR.'/'.$name,dirname(PHP_BINARY).'/'.$name];
 if(strtolower(basename(PHP_BINARY))===$name)$paths[]=PHP_BINARY;
 if(php_ini_loaded_file())$paths[]=dirname(php_ini_loaded_file()).'/'.$name;
 foreach(explode(PATH_SEPARATOR,(string)getenv('PATH')) as $p)if($p!=='')$paths[]=rtrim($p,'/\\').'/'.$name;
 return array_values(array_unique(array_filter(array_map(fn($p)=>realpath($p)?:null,$paths),fn($p)=>$p&&is_file($p))));
}
function cli_path(string $provided=''): string {
 $p=$provided!==''?$provided:(cli_candidates()[0]??'');$r=realpath($p);
 $name=PHP_OS_FAMILY==='Windows'?'php.exe':'php';
 if(!$r||!is_file($r)||(PHP_OS_FAMILY==='Windows'?strtolower(basename($r))!==$name:!preg_match('/^php(?:[0-9]+(?:\.[0-9]+)*)?$/D',basename($r)))||preg_match('/[\x00-\x1f"%]/',$r))throw new RuntimeException('找不到 PHP CLI；請指定既有 PHP 資料夾的 '.$name.' 完整路徑。');return $r;
}
// Preserve the effective CLI configuration, including the installer -d override.
// Re-reading php.ini alone loses the runtime extension_dir on each child launch.
function cli_runtime_args(): array {
 $args=[PHP_BINARY];$ini=php_ini_loaded_file();if($ini)$args=array_merge($args,['-c',$ini]);
 $ext=ini_get('extension_dir');if(is_string($ext)&&$ext!=='')$args=array_merge($args,['-d','extension_dir='.$ext]);
 return $args;
}
function worker_running(): bool {
 $f=fopen(dirp('worker.lock'),'c');if(!$f)throw new RuntimeException('無法讀取 Worker 鎖');
 $free=flock($f,LOCK_EX|LOCK_NB);if($free)flock($f,LOCK_UN);fclose($f);return !$free;
}
function service_run(array $args,int $timeout=10): array {
 if(!function_exists('proc_open'))throw new RuntimeException('PHP 的 proc_open 已停用；請在既有網頁管理器檢查外部程序權限。');
 $id=bin2hex(random_bytes(8));$out=dirp('logs/launch-'.$id.'.out');$err=$out.'.err';
 $p=proc_open($args,[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['file',$out,'w'],2=>['file',$err,'w']],$pipes,process_directory(ROOT),null,['bypass_shell'=>true]);
 if(!is_resource($p))throw new RuntimeException('無法啟動外部程序');$end=microtime(true)+$timeout;$timed=false;
 do{$s=proc_get_status($p);if(!$s['running'])break;if(microtime(true)>$end){$timed=true;proc_terminate($p);break;}usleep(50000);}while(true);
 $code=proc_close($p);$code=$s['exitcode']>=0?$s['exitcode']:$code;
 $result=['code'=>$code,'out'=>substr((string)@file_get_contents($out),0,4096),'err'=>substr((string)@file_get_contents($err),0,4096)];@unlink($out);@unlink($err);
 if($timed)throw new RuntimeException('啟動程序逾時');return $result;
}
function worker_start(): string {return watchdog_start('worker');}
function worker_stop(): string {return watchdog_stop('worker');}

// Private diagnostic status: no PHI beyond the server-generated spool filename.
const WORKER_BUILD='0.1.0-alpha.7.11';
function worker_progress(string $phase,string $detail=''):void {
 watchdog_pulse('worker');
 $name=defined('PACS_REMOTE_CHILD')?'remote-progress.json':'worker-progress.json';$payload=jencode(['version'=>WORKER_BUILD,'at'=>time(),'pid'=>getmypid(),'phase'=>$phase,'detail'=>$detail]);
 try{watchdog_write($name,jdecode($payload));}catch(Throwable $e){error_log('Worker diagnostic status write failed: '.$e->getMessage());}
}
function worker_progress_read():array {
 $f=@fopen(dirp('worker-progress.json'),'rb');if(!$f)return [];try{if(!flock($f,LOCK_SH|LOCK_NB))return [];return jdecode((string)stream_get_contents($f));}catch(Throwable $e){return [];}finally{fclose($f);}
}

function remote_running():bool {return child_lock_running('remote');}
function child_lock_running(string $kind):bool {
 if(!in_array($kind,['remote','compression'],true))throw new InvalidArgumentException('Invalid child');$f=fopen(dirp($kind.'.lock'),'c');if(!$f)throw new RuntimeException('無法讀取遠端工作鎖');try{$free=flock($f,LOCK_EX|LOCK_NB);if($free)flock($f,LOCK_UN);return !$free;}finally{fclose($f);}
}
