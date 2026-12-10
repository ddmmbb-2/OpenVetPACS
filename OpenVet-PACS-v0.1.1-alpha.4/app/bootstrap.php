<?php
declare(strict_types=1);
// __DIR__ is absolute; avoid resolving app/.. under restricted service accounts.
define('ROOT', dirname(__DIR__));
// For trusted local paths, do not require realpath() to enumerate all ancestors.
// A missing directory is an explicit error, never false or an inherited CWD.
function process_directory(string $path): string {
 if(!preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~',$path)||!is_dir($path))throw new RuntimeException('Process working directory missing or inaccessible: '.$path.'; check service account ancestor ACL and PHP open_basedir ('.(ini_get('open_basedir')?:'unset').')');
 return $path;
}
function process_file(string $path): string {
 if(!preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~',$path)||!is_file($path))throw new RuntimeException('Process file missing or inaccessible: '.$path.'; check service account ACL and PHP open_basedir ('.(ini_get('open_basedir')?:'unset').')');
 return $path;
}
date_default_timezone_set('Asia/Taipei');
ini_set('display_errors','0');
// Full deployment configuration is non-executable and outside DocumentRoot.
function full_deployment(): bool {return is_dir(ROOT.'/scripts/full-config');}
function config_file(): string {return full_deployment()?ROOT.'/scripts/full-config/config.json':ROOT.'/config.local.php';}
function config_directory(): string {return dirname(config_file());}
function cfg(): array { static $c; if(!$c){$f=config_file(); if(!is_file($f)) throw new RuntimeException('缺少 PACS 設定檔'); $c=full_deployment()?json_decode((string)file_get_contents($f),true,512,JSON_THROW_ON_ERROR):require $f; if(full_deployment()&&is_array($c)){ $c['data_dir']=ROOT.'/OpenVet-PACS-data'; $c['dcmtk_bin']=ROOT.'/dcmtk/bin'; $c['php_cli']=ROOT.'/php/php.exe'; } if(!is_array($c))throw new RuntimeException('設定檔格式錯誤'); foreach(['data_dir','dcmtk_bin'] as $k){if(!isset($c[$k])||!is_string($c[$k])||$c[$k]==='')throw new RuntimeException('缺少路徑設定'); $v=str_replace('\\','/',$c[$k]); if(!preg_match('~^(?:[A-Za-z]:/|/)~',$v))$v=ROOT.'/'.preg_replace('~^\./~','',$v);$c[$k]=$v;} } return $c; }
function dirp(string $name=''): string {return rtrim(cfg()['data_dir'],'/\\').($name!==''?'/'.$name:'');}
function mkdirp(string $p): void {if(!is_dir($p)&&!mkdir($p,0700,true)&&!is_dir($p)) throw new RuntimeException('無法建立資料目錄');}
function db(): PDO { static $d; if(!$d){ if(!extension_loaded('pdo_sqlite')) throw new RuntimeException('請啟用 pdo_sqlite'); $d=new PDO('sqlite:'.dirp('pacs.sqlite'),null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]); $d->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000; PRAGMA synchronous=FULL;'); } return $d; }
function sql(string $q,array $p=[]): PDOStatement {$s=db()->prepare($q);$s->execute($p);return $s;}
function uid(string $v): string {if(strlen($v)>64||!preg_match('/^(0|[1-9][0-9]*)(\.(0|[1-9][0-9]*))+$/D',$v)) throw new InvalidArgumentException('UID 格式錯誤');return $v;}
function ae(string $v): string {if(!preg_match('/^[A-Za-z0-9 _.-]{1,16}$/D',$v)||trim($v)!==$v) throw new InvalidArgumentException('AE Title 格式錯誤');return $v;}
function host(string $v): string {if(!filter_var($v,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)&&!preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$/D',$v)) throw new InvalidArgumentException('主機名稱格式錯誤（首版支援 IPv4 或 DNS）');return $v;}
function port(mixed $v): int {$i=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);if($i===false) throw new InvalidArgumentException('PORT 錯誤');return $i;}
function audit(string $role,string $event):void {sql('INSERT INTO audit(role,event,ip) VALUES(?,?,?)',[$role,$event,$_SERVER['REMOTE_ADDR']??'CLI']);}
function jencode(mixed $v): string {return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
function jdecode(string $s): array {return json_decode($s,true,512,JSON_THROW_ON_ERROR);}
function node(int $id): array {$n=sql('SELECT * FROM nodes WHERE id=? AND enabled=1',[$id])->fetch();if(!$n)throw new RuntimeException('來源不存在或停用');return $n;}
function queue(string $kind,?int $node,array $payload):int {sql('INSERT INTO jobs(kind,node_id,payload) VALUES(?,?,?)',[$kind,$node,jencode($payload)]);return (int)db()->lastInsertId();}
function likeval(string $v):string{return '%'.strtr($v,['\\'=>'\\\\','%'=>'\\%','_'=>'\\_']).'%';}
function datekey(string $v):string {if($v==='')return '';if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)||!checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4))) throw new InvalidArgumentException('日期格式錯誤');return str_replace('-','',$v);}
function rangeKey(string $a,string $b):string {$a=datekey($a);$b=datekey($b);if($a&&$b&&$a>$b)throw new InvalidArgumentException('日期區間錯誤');return $a===$b?$a:($a.'-'.$b);}
function toolpath(string $t):string {if(!in_array($t,['echoscu','findscu','getscu','storescp','dcmdump','dcm2json','dcmj2pnm','dcmconv','gdcmconv','dcmodify'],true))throw new RuntimeException('工具未允許');$p=rtrim($t==='gdcmconv'?ROOT.'/gdcm/bin':cfg()['dcmtk_bin'],'/\\').'/'.$t.(PHP_OS_FAMILY==='Windows'?'.exe':'');return process_file($p);}
