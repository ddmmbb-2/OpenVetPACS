<?php
require __DIR__.'/../app/bootstrap.php';
if(PHP_SAPI!=='cli')exit(1);
try { echo 'PHP '.PHP_VERSION.' / '.PHP_OS_FAMILY.PHP_EOL;foreach(['pdo_sqlite','json','session'] as $x)echo $x.': '.(extension_loaded($x)?'OK':'MISSING').PHP_EOL; foreach(['echoscu','findscu','getscu','storescp','dcmdump','dcm2json'] as $t){try{echo $t.': '.toolpath($t).PHP_EOL;}catch(Throwable $e){echo $e->getMessage().PHP_EOL;}} echo 'Data: '.dirp().PHP_EOL; if(is_file(dirp('pacs.sqlite')))echo 'SQLite: '.db()->query('SELECT sqlite_version()')->fetchColumn().PHP_EOL; }catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
