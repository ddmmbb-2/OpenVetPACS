<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
function instance_file(array $r,bool $verify=true):string {
 $sha=$r['sha256'];if(!preg_match('/^[a-f0-9]{64}$/D',$sha))throw new RuntimeException('影像雜湊異常');$rel='storage/'.substr($sha,0,2).'/'.substr($sha,2,2).'/'.$sha.'.dcm';$f=dirp($rel);
 if($r['relpath']!==$rel||!is_file($f)||is_link($f)||filesize($f)!==(int)$r['bytes']||($verify&&hash_file('sha256',$f)!==$sha))throw new RuntimeException('影像缺失或雜湊異常');return $f;
}
function study_files(string $u):array {return sql('SELECT i.* FROM instances i JOIN series se ON i.series_uid=se.uid WHERE se.study_uid=? ORDER BY i.series_uid,i.uid',[uid($u)])->fetchAll();}
function send_study_zip(string $u,string $role,?callable $authorize=null,?string $downloadName=null):never {
 if(!class_exists('ZipArchive'))throw new RuntimeException('WEB PHP 未啟用 zip extension');$rows=study_files($u);if(!$rows)throw new RuntimeException('找不到已索引影像');
 $sum=0;foreach($rows as $r){$sum+=(int)$r['bytes'];if($sum>2147483648||count($rows)>10000)throw new RuntimeException('本測試版 ZIP 上限 2 GiB / 10000 張，請分別下載');}
 $dir=dirp('work/zip');mkdirp($dir);$free=disk_free_space($dir);if($free===false||$free-$sum-16777216<(int)cfg()['min_free_bytes'])throw new RuntimeException('ZIP 暫存容量不足');
 $path=$dir.'/'.bin2hex(random_bytes(16)).'.zip';$lock=fopen($dir.'/export.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('另一個 ZIP 匯出正在執行，請稍後再試');
 try{foreach(glob($dir.'/*.zip')?:[] as $old)if(filemtime($old)<time()-86400)@unlink($old);$z=new ZipArchive();if($z->open($path,ZipArchive::CREATE|ZipArchive::EXCL)!==true)throw new RuntimeException('ZIP 建立失敗');
 try{foreach($rows as $r){$f=instance_file($r);$name=$downloadName!==null?sprintf('image-%05d.dcm',($z->numFiles+1)):uid($r['series_uid']).'/'.uid($r['uid']).'.dcm';if(!$z->addFile($f,$name)||!$z->setCompressionName($name,ZipArchive::CM_STORE))throw new RuntimeException('ZIP 加入影像失敗');}if(!$z->close())throw new RuntimeException('ZIP 寫入失敗');}catch(Throwable $e){unset($z);throw $e;}
 if($authorize!==null)$authorize();
 audit($role,'study zip download');header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="'.($downloadName??(uid($u).'.zip')).'"');header('Content-Length: '.filesize($path));$fp=fopen($path,'rb');if(!$fp)throw new RuntimeException('ZIP 讀取失敗');try{fpassthru($fp);}finally{fclose($fp);}
 }finally{@unlink($path);flock($lock,LOCK_UN);fclose($lock);}exit;
}
