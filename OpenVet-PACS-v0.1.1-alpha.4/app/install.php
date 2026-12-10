<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
function installation_state(): string {
 if(!is_file(config_file())) return is_file(ROOT.'/OpenVet-PACS-data/pacs.sqlite')?'error':'new';
 if(!is_file(dirp('pacs.sqlite')))return 'new';
 if(!extension_loaded('pdo_sqlite'))throw new RuntimeException('WEB PHP 尚未啟用 PDO_SQLite。');
 // Fail closed: never offer reset for an unreadable or inconsistent existing DB.
 $tables=sql("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
 if(!$tables)return 'new';
 if(!in_array('admins',$tables,true)||!in_array('settings',$tables,true))return 'error';
 $admins=(int)sql('SELECT COUNT(*) FROM admins')->fetchColumn();
 $shared=sql("SELECT value FROM settings WHERE key='user_password_hash'")->fetchColumn();
 if($admins>0&&is_string($shared)&&$shared!=='')return 'ready';
 if($admins>0||$shared!==false)return 'error';
 foreach(['studies','instances','jobs','auth_sessions','nodes','audit'] as $t)if(in_array($t,$tables,true)&&(int)sql('SELECT COUNT(*) FROM '.$t)->fetchColumn()>0)return 'error';
 return 'new';
}
function install_local(): bool {
 $host=strtolower((string)($_SERVER['HTTP_HOST']??''));
 return in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)
 && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/D',$host)===1
 && !isset($_SERVER['HTTP_FORWARDED']) && !isset($_SERVER['HTTP_X_FORWARDED_FOR']) && !isset($_SERVER['HTTP_X_REAL_IP']) && !isset($_SERVER['HTTP_X_FORWARDED_HOST']) && !isset($_SERVER['HTTP_X_FORWARDED_PROTO']);
}
function install_key_valid(string $key): bool {
 $f=ROOT.'/install-key.txt';if(!is_file($f)||is_link($f))return false;
 $expected=trim((string)file_get_contents($f));return strlen($expected)>=24&&hash_equals($expected,$key);
}
function direct_https(): bool {return in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true);}
function root_relative(string $path): string {return preg_match('~^(?:[A-Za-z]:[/\\\\]|/|\\\\\\\\)~',$path)?$path:ROOT.'/'.preg_replace('~^\.[/\\\\]~','',$path);}
function validate_private_dir(string $path): string {
 mkdirp($path);$data=realpath($path);$public=realpath(ROOT.'/public');$root=realpath(ROOT);
 if($data===false||$public===false||$root===false)throw new RuntimeException('無法確認資料目錄位置');
 $norm=static fn(string $p):string=>rtrim(strtolower(str_replace('\\','/',$p)),'/').'/';
 $d=$norm($data);$p=$norm($public);$r=$norm($root);
 if(str_starts_with($d,$p)||str_starts_with($p,$d)||$d===$r)throw new RuntimeException('資料不得位於 public、專案根目錄或其上層');
 if(!is_writable($data))throw new RuntimeException('WEB PHP 無法寫入資料目錄');
 $deny=$data.'/.htaccess';if(!is_file($deny)&&file_put_contents($deny,"Require all denied\n",LOCK_EX)===false)throw new RuntimeException('無法建立資料保護檔');
 foreach(['storage','incoming','quarantine','logs','work'] as $s)mkdirp($data.'/'.$s);
 return $data;
}
function save_initial_config(array $c): void {
 $f=config_file();
 if(full_deployment()){
  // Only the two installation choices and cookie policy need to be stored; paths are fixed.
  $json=json_encode(['dicom_ae'=>ae($c['dicom_ae']),'dicom_port'=>port($c['dicom_port']),'secure_cookie'=>(bool)$c['secure_cookie'],'min_free_bytes'=>1073741824,'get_timeout'=>900],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT);
  if(is_file($f)){if(file_get_contents($f)===$json)return;throw new RuntimeException('已有 Full 設定，請使用原設定繼續初始化。');}
  $tmp=config_directory().'/.config-'.bin2hex(random_bytes(10)).'.tmp';
  try{if(file_put_contents($tmp,$json,LOCK_EX)===false||!rename($tmp,$f))throw new RuntimeException('無法儲存 Full 設定');}finally{if(is_file($tmp))@unlink($tmp);}return;
 }
 $root=str_replace('\\','/',realpath(ROOT)?:ROOT);$lines=[];
 foreach($c as $k=>$v){$repr=var_export($v,true);if(in_array($k,['data_dir','dcmtk_bin'],true)&&is_string($v)){
   $p=str_replace('\\','/',$v);if(str_starts_with(strtolower($p),strtolower($root.'/')))$repr='__DIR__ . '.var_export(substr($p,strlen($root)),true);
  }$lines[]='    '.var_export($k,true).' => '.$repr.',';}
 $tmp=ROOT.'/.config-install-'.bin2hex(random_bytes(10)).'.php';
 try {if(file_put_contents($tmp,"<?php\nreturn [\n".implode("\n",$lines)."\n];\n",LOCK_EX)===false)throw new RuntimeException('無法寫入設定檔，請檢查專案目錄權限');@chmod($tmp,0600);if(!rename($tmp,$f))throw new RuntimeException('無法儲存 config.local.php');if(function_exists('opcache_invalidate'))@opcache_invalidate($f,true);}finally{if(is_file($tmp))@unlink($tmp);}
}
function install_execute(array $c,string $username,string $adminPass,string $userPass): void {
 if(!extension_loaded('pdo_sqlite'))throw new RuntimeException('WEB PHP 未啟用 PDO_SQLite，請在既有 PHP 管理器啟用後再試。');
 if(!preg_match('/^[A-Za-z0-9_.-]{1,40}$/D',$username)||strlen($adminPass)<12||strlen($userPass)<12||strlen($adminPass)>72||strlen($userPass)>72||$adminPass===$userPass||str_contains($adminPass,"\0")||str_contains($userPass,"\0"))throw new RuntimeException('帳號限英數及 _.-；兩組密碼須不同，且各 12–72 bytes。');
 ae($c['dicom_ae']);port($c['dicom_port']);
 $lock=fopen(config_directory().'/.install.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('無法取得安裝鎖，可能正在安裝或專案目錄無寫入權限。');
 try{
  if(installation_state()!=='new')throw new RuntimeException('已初始化或資料異常，不允許覆蓋。');
  if(!is_file(config_file()))save_initial_config($c);
  elseif(full_deployment()){ $saved=cfg(); foreach(['dicom_ae','dicom_port','secure_cookie'] as $k)if($saved[$k]!==$c[$k])throw new RuntimeException('請保留前次初始化的 AE、PORT 與 Cookie 設定'); }
  $c['data_dir']=validate_private_dir($c['data_dir']);
  $c['dcmtk_bin']=realpath($c['dcmtk_bin'])?:$c['dcmtk_bin'];
  // Use a separate PDO: cfg() may cache the old settings during initial request.
  $d=new PDO('sqlite:'.$c['data_dir'].'/pacs.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $d->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000; PRAGMA synchronous=FULL; PRAGMA journal_mode=WAL;');
  $d->exec(file_get_contents(ROOT.'/app/schema.sql'));
  $d->exec('BEGIN IMMEDIATE');
  try{
   if((int)$d->query('SELECT COUNT(*) FROM admins')->fetchColumn()||$d->query("SELECT value FROM settings WHERE key='user_password_hash'")->fetchColumn()!==false)throw new RuntimeException('資料庫已初始化，不允許重設。');
   foreach(['studies','instances','jobs','auth_sessions','nodes','audit'] as $t)if((int)$d->query('SELECT COUNT(*) FROM '.$t)->fetchColumn())throw new RuntimeException('資料庫含有既有資料，拒絕初始化。');
   $algo=defined('PASSWORD_ARGON2ID')?PASSWORD_ARGON2ID:PASSWORD_DEFAULT;
   $d->prepare('INSERT INTO admins VALUES(?,?)')->execute([$username,password_hash($adminPass,$algo)]);
   $d->prepare('INSERT INTO settings VALUES(?,?)')->execute(['user_password_hash',password_hash($userPass,$algo)]);
   save_initial_config($c);$d->exec('COMMIT');
  }catch(Throwable $e){$d->exec('ROLLBACK');throw $e;}
  if(!full_deployment()&&is_file(ROOT.'/install-key.txt'))@unlink(ROOT.'/install-key.txt');
 }finally{flock($lock,LOCK_UN);fclose($lock);}
}
