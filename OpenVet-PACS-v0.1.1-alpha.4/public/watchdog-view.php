<?php if(!defined('ROOT')||($role??'')!=='admin'||!in_array($watchKind??'',['worker','receiver'],true)){http_response_code(403);exit;}
$scm=windows_service_state($watchKind);$ws=watchdog_status($watchKind);$wl=watchdog_lock_held($watchKind);$wpulse=$ws['child_at']??0;$wage=$wl&&isset($ws['at'])?max(0,time()-(int)$ws['at']):null;$wlabels=['starting'=>'初始化','running'=>'心跳正常','stopping'=>'人工停止中','restarting'=>'準備重新啟動','recovering'=>'正在自動復原','retry_wait'=>'等待自動重啟','blocked'=>'需要檢查程序','stopped'=>'已停止','error'=>'監督異常']; ?>
<div class="notice"><strong>Windows Service：<?=h(windows_service_label($scm))?></strong> · <?=h(windows_service_id($watchKind))?><br><strong>自動監督：<?=$wl?'已啟用':'未執行'?></strong> · <?=h($wl?($wlabels[$ws['state']??'']??'初始化中'):'停止／尚未啟用')?><?=watchdog_requested($watchKind,'stop')?'（人工停止旗標）':''?><br>
監督版本：<?=h($ws['version']??'尚無回報')?> · 監督最近活動：<?=$wage===null?'無':h($wage.' 秒前')?> · 子程序心跳：<?=$wl&&$wpulse?h(max(0,time()-(int)$wpulse).' 秒前'):'尚無／未執行'?><br>
本次自動復原：<?=h($ws['recoveries']??0)?> 次<?=!empty($ws['retry_in'])&&$wl?' · 約 '.h($ws['retry_in']).' 秒後重試':''?><?=!empty($ws['last_reason'])?' · 最近原因：'.h($ws['last_reason']):''?><br><?=h($ws['detail']??'按啟動後會自動監督背景服務')?>（最後回報）</div>
<?php if($wl&&$wage!==null&&$wage>20):?><p class="alert">監督程序本身超過 20 秒未回報；請檢查主機及私有監督日誌，不會嘗試終止未知 PID。</p><?php endif;?>

<?php if($scm==='missing'):?><p class="alert">尚未註冊服務：先停止所有舊版背景程序，再於主機安裝 WinSW 服務。詳見 docs/Windows-Service.md。</p><?php endif;?>
