<?php
require __DIR__.'/../app/bootstrap.php';
if(PHP_SAPI!=='cli')exit(1);
try {
 $c=cfg(); ae($c['dicom_ae']);port($c['dicom_port']);
 if(!preg_match('~^(?:[A-Za-z]:[/\\\\]|/)~',$c['data_dir']))throw new RuntimeException('資料目錄必須為絕對路徑');
 mkdirp(dirp());
 $data=realpath(dirp());$public=realpath(ROOT.'/public');$project=realpath(ROOT);
 if($data===false||$public===false||$project===false)throw new RuntimeException('無法確認資料目錄位置');
 $norm=static fn(string $p):string=>rtrim(strtolower(str_replace('\\','/',$p)),'/').'/';
 $d=$norm($data);$p=$norm($public);$r=$norm($project);
 if(str_starts_with($d,$p)||str_starts_with($p,$d)||$d===$r)throw new RuntimeException('資料目錄不可位於 public 或其上層');
 $deny=dirp('.htaccess');
 if(!is_file($deny)&&file_put_contents($deny,"Require all denied\n",LOCK_EX)===false)throw new RuntimeException('無法建立資料目錄存取保護');
 foreach(['storage','incoming','quarantine','logs','work'] as $d)mkdirp(dirp($d));
 db()->exec('PRAGMA journal_mode=WAL;');db()->exec(file_get_contents(ROOT.'/app/schema.sql'));
 if(sql('SELECT COUNT(*) FROM admins')->fetchColumn())throw new RuntimeException('已初始化，不覆蓋帳密');
 $a=trim((string)fgets(STDIN));$b=rtrim((string)fgets(STDIN),"\r\n");$g=rtrim((string)fgets(STDIN),"\r\n");
 if(!preg_match('/^[A-Za-z0-9_.-]{1,40}$/D',$a)||strlen($b)<12||strlen($g)<12||$b===$g)throw new RuntimeException('帳號格式或密碼錯誤（不同且至少12字元）');
 $algo=defined('PASSWORD_ARGON2ID')?PASSWORD_ARGON2ID:PASSWORD_DEFAULT;
 db()->beginTransaction();sql('INSERT INTO admins VALUES(?,?)',[$a,password_hash($b,$algo)]);sql('INSERT INTO settings VALUES(?,?)',['user_password_hash',password_hash($g,$algo)]);db()->commit();
 echo "Initialized.\n";
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
