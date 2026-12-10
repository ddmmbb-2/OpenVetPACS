<?php
// Included only by index.php after the installation state check.
if(!defined('OPENVET_INSTALL_VIEW')){http_response_code(404);exit;}
require_once ROOT.'/app/service.php';
$local=install_local();$https=direct_https();$canKey=is_file(ROOT.'/install-key.txt')&&$https;
$defaults=require ROOT.'/config.example.php';$existing=is_file(config_file());
if($existing)$defaults=array_replace($defaults,cfg());
$defaults['data_dir']=root_relative($defaults['data_dir']);$defaults['dcmtk_bin']=root_relative($defaults['dcmtk_bin']);
$base=realpath(ROOT);foreach(['data_dir','dcmtk_bin'] as $k){$defaults[$k]=str_replace('\\','/',$defaults[$k]);$defaults[$k]=str_replace(str_replace('\\','/',ROOT).'/',str_replace('\\','/',$base).'/', $defaults[$k]);}
$candidates=cli_candidates();$defaultCli=full_deployment()?ROOT.'/php/php.exe':($defaults['php_cli']??($candidates[0]??''));
$checks=['PHP 8.1 以上'=>PHP_VERSION_ID>=80100,'PDO_SQLite'=>extension_loaded('pdo_sqlite'),'Session'=>extension_loaded('session'),'proc_open（背景服務需要）'=>function_exists('proc_open'),'設定目錄可寫入（首次設定）'=>is_writable(config_directory())];if(full_deployment())$checks['資料目錄可寫入']=is_writable($defaults['data_dir']);
$tools=[];foreach(['echoscu','findscu','getscu','storescp','dcmdump','dcm2json'] as $t){$path=rtrim($defaults['dcmtk_bin'],'/\\').'/'.$t.(PHP_OS_FAMILY==='Windows'?'.exe':'');$tools[$t]=is_file($path);}
$error='';$allowed=$local||$canKey;
if($allowed){session_name('OPENVETINSTALL');ini_set('session.use_strict_mode','1');session_set_cookie_params(['httponly'=>true,'secure'=>$https,'samesite'=>'Strict']);if(!session_start()){$allowed=false;$error='無法建立安裝工作階段。';}else $_SESSION['csrf']??=bin2hex(random_bytes(32));}
if($_SERVER['REQUEST_METHOD']==='POST')try{
 if(!$allowed||(!$local&&!install_key_valid(post('install_key'))))throw new RuntimeException('未授權安裝。請由伺服器 localhost 直接開啟，或使用 HTTPS 與一次性安裝金鑰。');
 if(!hash_equals($_SESSION['csrf'],post('csrf')))throw new RuntimeException('安裝表單已失效，請重新整理。');
 if(PHP_VERSION_ID<80100)throw new RuntimeException('需要 PHP 8.1 以上。');
 if(post('protect')!=='yes')throw new RuntimeException('請先確認非公開目錄的網頁存取已被封鎖。');
 $defaults['dicom_ae']=ae(trim(post('dicom_ae')));$defaults['dicom_port']=port(post('dicom_port'));
 $defaults['secure_cookie']=$https||post('secure_cookie')==='yes';
 if(!$defaults['secure_cookie']&&!$local)throw new RuntimeException('遠端安裝需要 HTTPS。');
 $cli=full_deployment()?ROOT.'/php/php.exe':trim(post('php_cli'));if($cli!=='')$defaults['php_cli']=cli_path($cli);else unset($defaults['php_cli']);
 if(post('admin_password')!==post('admin_confirm')||post('user_password')!==post('user_confirm'))throw new RuntimeException('密碼確認不一致。');
 install_execute($defaults,trim(post('username')),post('admin_password'),post('user_password'));
 $_SESSION=[];session_destroy();redirect('index.php?installed=1');
}catch(Throwable $e){$error=$e instanceof PDOException?'SQLite 初始化失敗。請檢查資料目錄權限；既有資料不會被重設。':$e->getMessage();}
?>
<!doctype html><html lang="zh-Hant-TW"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>OpenVet PACS 安裝精靈</title><link rel="stylesheet" href="style.css"></head><body><header><div class="brand"><b>OpenVet</b> <span>PACS</span><small>v0.1.0 alpha.5</small></div></header><main class="installer"><p class="eyebrow">FIRST RUN / WEB INSTALLATION</p><h1>OpenVet PACS 安裝精靈</h1><p><?=full_deployment()?'請完成下方初始化，原本的 INSTALL.bat 將自動接續背景服務安裝。':'沿用現有 PHP 網站。初始化不需要 PowerShell、BAT 或命令列。'?></p>
<?php if($error):?><div class="alert"><?=h($error)?></div><?php endif;?>
<?php if(!$allowed):?><section><h2>安裝受到保護</h2><p>請從伺服器本機使用 localhost（或 127.0.0.1）直接開啟，不經反向代理。若只能遠端部署，請先用既有檔案管理器在專案根目錄建立 install-key.txt（至少 24 個隨機字元，禁止公開存取），再以 HTTPS 開啟此頁。</p><p>安裝完成後會停用此入口。不要對外公開尚未完成設定的站台。</p></section><?php else:?>
<section><h2>1　環境檢查</h2><p>Web PHP <?=h(PHP_VERSION)?> · <?=h(PHP_SAPI)?> · <?=h(PHP_OS_FAMILY)?></p><table><tbody><?php foreach($checks as $label=>$ok):?><tr><td><?=h($label)?></td><td><?= $ok?'正常':'需確認' ?></td></tr><?php endforeach;?></tbody></table><p>資料位置：<code><?=h($defaults['data_dir'])?></code></p><p>DCMTK 位置：<code><?=h($defaults['dcmtk_bin'])?></code></p><div class="fields"><?php foreach($tools as $t=>$ok):?><div><?=h($t)?> · <?= $ok?'已找到':'缺少' ?></div><?php endforeach;?></div><p>DCMTK 尚未放置仍可先建立資料庫；後續傳輸前必須補齊執行檔、DLL 與字典。此處僅檢查檔案是否存在。</p></section>
<form method="post" action="index.php"><?=csrf()?>
<section><h2>2　系統設定</h2><div class="fields"><label>本機 AE Title<input name="dicom_ae" value="<?=h(post('dicom_ae')?:$defaults['dicom_ae'])?>" required maxlength="16"></label><label>DICOM PORT<input type="number" name="dicom_port" min="1" max="65535" value="<?=h(post('dicom_port')?:$defaults['dicom_port'])?>" required></label></div><label>PHP CLI 完整路徑（自動偵測，可留空）<input name="php_cli" value="<?=h($_SERVER['REQUEST_METHOD']==='POST'?post('php_cli'):$defaultCli)?>" placeholder="C:/php/php.exe" <?=full_deployment()?'readonly':''?>></label><p>此欄供系統自動啟動背景程序，您不需手動執行 PHP。找不到時可先留空，安裝後於系統狀態重新設定。</p><label class="inline"><input type="checkbox" name="secure_cookie" value="yes" <?= ($https||($existing&&!empty($defaults['secure_cookie'])))?'checked':'' ?>> 僅允許 HTTPS 登入 Cookie（目前<?= $https?'HTTPS':'HTTP，本機測試可不勾選' ?>）</label></section>
<section><h2>3　建立帳號</h2><div class="fields"><label>管理員帳號<input name="username" value="<?=h(post('username')?:'admin')?>" required maxlength="40" autocomplete="username"></label><div></div><label>管理員密碼<input type="password" name="admin_password" required minlength="12" autocomplete="new-password"></label><label>確認管理員密碼<input type="password" name="admin_confirm" required minlength="12" autocomplete="new-password"></label><label>院內統一密碼<input type="password" name="user_password" required minlength="12" autocomplete="new-password"></label><label>確認院內統一密碼<input type="password" name="user_confirm" required minlength="12" autocomplete="new-password"></label></div><p>兩組密碼必須不同。密碼以雜湊儲存，不寫入設定檔。</p></section>
<section><h2>4　完成安裝</h2><?php if(!$local):?><label>一次性安裝金鑰<input type="password" name="install_key" required autocomplete="off"></label><?php endif;?><label class="inline"><input type="checkbox" name="protect" value="yes" required> 我已確認網站只公開 public，或已由網站管理器阻擋其他目錄與設定檔的直接存取。</label><p>請勿在未隔離的公網環境使用開發版。初始化不會變更現有 Apache 或 PHP 設定，也不會啟用 DICOM 監聽埠。</p><button <?=!extension_loaded('pdo_sqlite')||!is_writable(config_directory())||(full_deployment()&&!is_writable($defaults['data_dir']))||PHP_VERSION_ID<80100?'disabled':''?>>建立資料庫並完成安裝</button></section></form><?php endif;?></main><footer>OpenVet PACS · 開發測試版</footer></body></html>
