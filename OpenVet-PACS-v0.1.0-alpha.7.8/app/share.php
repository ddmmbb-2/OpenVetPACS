<?php
declare(strict_types=1);
require_once __DIR__.'/legacy-viewer.php';
function share_schema():void {
 db()->exec('CREATE TABLE IF NOT EXISTS share_links(id INTEGER PRIMARY KEY,study_uid TEXT NOT NULL REFERENCES studies(uid),token_hash TEXT NOT NULL UNIQUE,created INTEGER NOT NULL,expires INTEGER NOT NULL,revoked INTEGER,allow_dicom INTEGER NOT NULL DEFAULT 0 CHECK(allow_dicom IN (0,1)), print_nonce TEXT); CREATE INDEX IF NOT EXISTS share_study ON share_links(study_uid,id);');
 // Existing preview-only consent must never silently authorize raw DICOM.
 if(!in_array('allow_dicom',array_column(db()->query('PRAGMA table_info(share_links)')->fetchAll(),'name'),true)){try{db()->exec('ALTER TABLE share_links ADD COLUMN allow_dicom INTEGER NOT NULL DEFAULT 0 CHECK(allow_dicom IN (0,1))');}catch(PDOException $e){if(!in_array('allow_dicom',array_column(db()->query('PRAGMA table_info(share_links)')->fetchAll(),'name'),true))throw $e;}}
 // Old random tokens are not recoverable from their hashes; only new links have a nonce.
 if(!in_array('print_nonce',array_column(db()->query('PRAGMA table_info(share_links)')->fetchAll(),'name'),true)){try{db()->exec('ALTER TABLE share_links ADD COLUMN print_nonce TEXT');}catch(PDOException $e){if(!in_array('print_nonce',array_column(db()->query('PRAGMA table_info(share_links)')->fetchAll(),'name'),true))throw $e;}}
}
function share_setting(string $key,string $default=''):string { $v=sql('SELECT value FROM settings WHERE key=?',[$key])->fetchColumn();return $v===false?$default:(string)$v; }
function share_base_validate(string $url):string {
 $url=rtrim(trim($url),'/');$p=parse_url($url);
 if(strlen($url)>360||!preg_match('~^https://[A-Za-z0-9.-]+(?::[0-9]{1,5})?(?:/[A-Za-z0-9._%/-]*)?$~D',$url)||!$p||empty($p['host'])||isset($p['user'],$p['pass'])||!filter_var($url,FILTER_VALIDATE_URL)||preg_match('~(?:^|/)\.\.?(/|$)~',$p['path']??'')||str_contains($url,'%'))throw new InvalidArgumentException('請輸入 HTTPS 公開入口完整網址（至 public 目錄，不含檔名、查詢或片段；路徑使用 ASCII）');
 return $url;
}
function share_default_date(?DateTimeImmutable $now=null,int $months=4):string {
 $now??=new DateTimeImmutable('now');$m=$now->modify('first day of this month')->modify('+'.$months.' months');return $m->setDate((int)$m->format('Y'),(int)$m->format('m'),min((int)$now->format('d'),(int)$m->format('t')))->format('Y-m-d');
}
function share_expiry(string $date,?int $now=null):int {
 datekey($date);if($date==='')throw new InvalidArgumentException('必須設定到期日');$now??=time();$t=(new DateTimeImmutable($date.' 00:00:00'))->modify('+1 day')->getTimestamp();
 if($t<=$now||$t>$now+366*86400+86400)throw new InvalidArgumentException('期限須為今日至未來一年內');return $t;
}
function share_date(int $t):string{return date('Y-m-d',$t-1);}
function share_status(array $r,?int $now=null):string{return $r['revoked']!==null?'已撤銷':((int)$r['expires']<=($now??time())?'已到期':'有效');}
function share_study(string $u):array {
 $r=sql('SELECT * FROM studies WHERE uid=?',[uid($u)])->fetch();if(!$r)throw new RuntimeException('找不到檢查');
 $bad=sql("SELECT COUNT(*) FROM instances i JOIN series s ON s.uid=i.series_uid WHERE s.study_uid=? AND (s.modality NOT IN ('DX','CR') OR i.frames<>1)",[$u])->fetchColumn();
 $count=(int)sql('SELECT COUNT(*) FROM instances i JOIN series s ON s.uid=i.series_uid WHERE s.study_uid=?',[$u])->fetchColumn();
 if($bad||$count<1||$count>200)throw new RuntimeException('分享目前限單影格 DX/CR 檢查（1–200 張）');return $r;
}
function share_default_months():int{return max(1,min(12,(int)share_setting('share_months','4')));}
// The database stores only a hash and a random nonce. A private, separately
// backed-up installation key derives the same token on every reprint.
function share_print_key(bool $create=false):string {
 $path=dirp('share-print.key');if(is_link($path)||(!$create&&!is_file($path)))throw new RuntimeException('找不到分享列印金鑰，請由管理員還原');
 $f=@fopen($path,$create?'c+b':'rb');if(!$f)throw new RuntimeException('無法讀取分享列印金鑰');
 try{if(!flock($f,$create?LOCK_EX:LOCK_SH))throw new RuntimeException('無法鎖定分享列印金鑰');rewind($f);$hex=stream_get_contents($f,65);
  if($hex===''&&$create){
   // Never silently replace a lost key if any recoverable links already exist.
   if(sql('SELECT 1 FROM share_links WHERE print_nonce IS NOT NULL LIMIT 1')->fetchColumn())throw new RuntimeException('分享列印金鑰遺失，請還原備份');
   $hex=bin2hex(random_bytes(32));@chmod($path,0600);if(fwrite($f,$hex)!==64||!fflush($f)||(function_exists('fsync')&&!fsync($f)))throw new RuntimeException('無法保存分享列印金鑰');
  }
  if(!is_string($hex)||!preg_match('/^[a-f0-9]{64}$/D',$hex))throw new RuntimeException('分享列印金鑰異常，請由管理員還原');return hex2bin($hex);
 }finally{flock($f,LOCK_UN);fclose($f);}
}
function share_token_from_nonce(string $nonce,string $key):string {
 if(!preg_match('/^[a-f0-9]{64}$/D',$nonce)||strlen($key)!==32)throw new RuntimeException('分享列印憑證異常');
 return hash_hmac('sha256','openvet:share:print:v1:'.$nonce,$key);
}
function share_print_token(array $r,?array $legacy=null):string {
 if(!empty($r['print_nonce']))$token=share_token_from_nonce((string)$r['print_nonce'],share_print_key());
 else{$token=is_array($legacy)&&($legacy['id']??null)==$r['id']&&is_string($legacy['url']??null)?parse_url($legacy['url'],PHP_URL_FRAGMENT):null;}
 if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)||!hash_equals((string)$r['token_hash'],hash('sha256',$token)))throw new RuntimeException('無法重建原分享連結，請重新建立');return $token;
}
function share_create(string $u,string $date,string $role):array {
 if(!in_array($role,['admin','user'],true))throw new RuntimeException('請先登入');
 $base=share_base_validate(share_setting('share_base'));if(!legacy_viewer_ready())throw new RuntimeException('缺少 OHIF 1.03 閱片器');if(!class_exists('ZipArchive'))throw new RuntimeException('請啟用 WEB PHP zip extension');$expires=share_expiry($date);$nonce=bin2hex(random_bytes(32));$token=share_token_from_nonce($nonce,share_print_key(true));
 db()->exec('BEGIN IMMEDIATE');try{share_study($u);
 if(sql("SELECT 1 FROM study_maintenance WHERE study_uid=? AND state IN ('queued','running')",[$u])->fetchColumn())throw new RuntimeException('檢查維護中，請完成後再建立分享');
 sql('INSERT INTO share_links(study_uid,token_hash,created,expires,allow_dicom,print_nonce) VALUES(?,?,?,?,1,?)',[$u,hash('sha256',$token),time(),$expires,$nonce]);$id=(int)db()->lastInsertId();audit($role,'share create #'.$id);db()->exec('COMMIT');
 }catch(Throwable $e){db()->exec('ROLLBACK');throw $e;}
 return ['id'=>$id,'url'=>$base.'/share.php#'.$token];
}
function share_lookup(string $token,?int $now=null):?array {
 if(!preg_match('/^[a-f0-9]{64}$/D',$token))return null;
 $r=sql('SELECT id,study_uid,expires,allow_dicom FROM share_links WHERE token_hash=? AND revoked IS NULL AND expires>?',[hash('sha256',$token),$now??time()])->fetch();return $r?:null;
}
function share_instance(string $study,string $image):?array {
 $r=sql("SELECT i.* FROM instances i JOIN series s ON s.uid=i.series_uid WHERE s.study_uid=? AND i.uid=? AND s.modality IN ('DX','CR') AND i.frames=1",[$study,uid($image)])->fetch();return $r?:null;
}
