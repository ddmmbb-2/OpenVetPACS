<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/receiver.php';
try{
 if(PHP_OS_FAMILY!=='Windows')throw new RuntimeException('Windows only');
 if(!extension_loaded('pdo_sqlite')||!function_exists('proc_open'))throw new RuntimeException('PDO_SQLite / proc_open required');
 if(!is_file(dirp('pacs.sqlite')))throw new RuntimeException('Install PACS from WEB first');
 if(watchdog_lock_held('worker')||watchdog_lock_held('receiver')||worker_running()||remote_running()||child_lock_running('compression')||receiver_running())throw new RuntimeException('Stop all previous PACS background processes before installing');
 $root=realpath(ROOT);$data=realpath(dirp());$dcmtk=realpath(cfg()['dcmtk_bin']);$php=cli_path(PHP_BINARY);$ini=php_ini_loaded_file()?:'';
 foreach([$root,$data,$dcmtk,$php,$ini] as $p)if(!$p||preg_match('/[\x00-\x1f"%]/',$p)||!preg_match('/^[A-Za-z]:[\\\\\/]/',$p))throw new RuntimeException('Local absolute paths and a loaded php.ini required; percent signs are not supported');
 toolpath('storescp');toolpath('dcmdump');db()->query('SELECT COUNT(*) FROM settings')->fetchColumn();
 echo jencode(['root'=>$root,'data'=>$data,'dcmtk'=>$dcmtk,'php'=>$php,'ini'=>$ini,'worker'=>windows_service_id('worker'),'receiver'=>windows_service_id('receiver')]);
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
