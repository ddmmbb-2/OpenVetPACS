<?php
if(PHP_SAPI!=='cli')exit(1);
try{
 foreach(['proc_open','proc_get_status','proc_close','proc_terminate'] as $fn)if(!function_exists($fn))throw new RuntimeException($fn.' unavailable');
 if(!extension_loaded('pdo_sqlite'))throw new RuntimeException('PDO_SQLite unavailable in child');
 $db=new PDO('sqlite::memory:');if((int)$db->query('SELECT 1')->fetchColumn()!==1)throw new RuntimeException('SQLite query failed');
 echo 'PACS_PHP_OK';
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
