<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/receiver.php';
try{
 if(PHP_OS_FAMILY!=='Windows')throw new RuntimeException('Windows only');
 if(!extension_loaded('pdo_sqlite'))throw new RuntimeException('PDO_SQLite required; verify php.ini enables extension=pdo_sqlite and ext contains its DLL');
 foreach(['proc_open','proc_get_status','proc_close','proc_terminate'] as $fn)if(!function_exists($fn))throw new RuntimeException($fn.' required; check disable_functions in php.ini');
 $test=new PDO('sqlite::memory:');if((int)$test->query('SELECT 1')->fetchColumn()!==1)throw new RuntimeException('SQLite query failed');
 if(!is_file(dirp('pacs.sqlite')))throw new RuntimeException('Install PACS from WEB first');
 if(watchdog_lock_held('worker')||watchdog_lock_held('receiver')||worker_running()||remote_running()||child_lock_running('compression')||receiver_running())throw new RuntimeException('Stop all previous PACS background processes before installing');
 $root=realpath(ROOT);$data=realpath(dirp());$dcmtk=realpath(cfg()['dcmtk_bin']);$php=cli_path(PHP_BINARY);$ini=realpath(php_ini_loaded_file()?:'');$ext=realpath((string)ini_get('extension_dir'));
 foreach([$root,$data,$dcmtk,$php,$ini,$ext] as $p)if(!$p||preg_match('/[\x00-\x1f"%]/',$p)||!preg_match('~^[A-Za-z]:[\\\\/]~',$p))throw new RuntimeException('Local absolute paths, a loaded php.ini and extension directory required; percent signs are not supported');
 if(!is_dir($ext))throw new RuntimeException('PHP extension_dir is not a directory');
 if(count($argv)!==3||strcasecmp($ini,realpath($argv[1])?:'')!==0||strcasecmp($ext,realpath($argv[2])?:'')!==0)throw new RuntimeException('Loaded php.ini or extension_dir differs from installer selection');
 toolpath('storescp');toolpath('dcmdump');db()->query('SELECT COUNT(*) FROM settings')->fetchColumn();
 // Verify a real PHP child inherits the runtime arguments, not just that proc_open exists.
 $child=service_run([...cli_runtime_args(),'-f',__DIR__.'/service-php-probe.php'],15);
 if($child['code']!==0||trim($child['out'])!=='PACS_PHP_OK'||trim($child['err'])!=='')throw new RuntimeException('PHP child preflight failed: '.$child['err'].' '.$child['out']);
 // ASCII-only JSON avoids Windows PowerShell 5.1 console codepage corruption of paths.
 echo json_encode(['root'=>$root,'data'=>$data,'dcmtk'=>$dcmtk,'php'=>$php,'ini'=>$ini,'ext'=>$ext,'version'=>PHP_VERSION,'worker'=>windows_service_id('worker'),'receiver'=>windows_service_id('receiver')],JSON_THROW_ON_ERROR);
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
