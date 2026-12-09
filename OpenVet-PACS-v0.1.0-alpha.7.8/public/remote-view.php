<?php
// Loaded only from the authenticated index controller.
if(!isset($role)||$role!=='admin'||!function_exists('formstart')){http_response_code(403);exit;}
$j=sql("SELECT * FROM jobs WHERE id=? AND kind='find'",[(int)getv('id')])->fetch()?:null;
$d=remote_search_defaults($j,['from'=>getv('from',date('Y-m-d')),'to'=>getv('to',date('Y-m-d'))]);
$nodes=sql('SELECT * FROM nodes WHERE enabled=1 ORDER BY id')->fetchAll();
try{$worker=worker_running()&&!is_file(dirp('worker.stop'));}catch(Throwable $e){$worker=false;}
?>
<h1>遠端影像匯入</h1>
<?php if(!$worker):?><div class="alert">背景服務未執行或正在停止，搜尋及匯入將等待。<?php if($role==='admin'):?> <a href="?page=health">啟動服務</a><?php else:?> 請聯絡管理員。<?php endif;?></div><?php endif;?>
<section class="remote-search">
<?=formstart('find')?>
<div class="fields">
<label>來源<select name="node" required><?php foreach($nodes as $n):?><option value="<?=$n['id']?>" <?=$d['node']===(int)$n['id']?'selected':''?>><?=h($n['name'])?></option><?php endforeach;?></select></label>
<label>起日<input type="date" name="from" value="<?=h($d['from'])?>"></label>
<label>迄日<input type="date" name="to" value="<?=h($d['to'])?>"></label>
<label>病歷號<input name="patient" value="<?=h($d['patient'])?>"></label>
<label>動物名稱<input name="name" value="<?=h($d['name'])?>"></label>
</div>
<div class="actions remote-search-actions">
<button type="submit" <?=!$nodes?'disabled':''?>>搜尋</button>
<?php foreach([0=>'今日',1=>'昨日',6=>'最近 7 天'] as $i=>$l):?><button class="subtle" type="button" data-from="<?=date('Y-m-d',strtotime('-'.$i.' day'))?>" data-to="<?=date('Y-m-d',strtotime($i===1?'-1 day':'today'))?>"><?=h($l)?></button><?php endforeach;?>
<button class="subtle" type="button" data-from="" data-to="">清除日期</button>
</div></form>
</section>
<?php if($j):?>
<section id="remote-results" data-find-id="<?=$j['id']?>" data-find-status="<?=h($j['status'])?>">
<?php if(in_array($j['status'],['queued','running'],true)):?>
<p class="remote-wait" role="status"><span class="spinner" aria-hidden="true"></span> <span id="find-status">正在搜尋遠端影像，結果將自動顯示。</span></p>
<noscript><a href="?page=remote&amp;id=<?=$j['id']?>">重新整理結果</a></noscript>
<?php elseif($j['status']!=='done'):?>
<h2>搜尋未完成</h2><p><?=h(remote_status_label($j['status']))?></p><details><summary>錯誤資訊</summary><p class="result"><?=h($j['result'])?></p></details><?=formstart('retry')?><input type="hidden" name="id" value="<?=$j['id']?>"><button>重新搜尋</button></form>
<?php else:$rows=jdecode($j['result']);$items=remote_progress((int)$j['id']);$progress=array_column($items,null,'uid');?>
<?=formstart('get')?>
<input type="hidden" name="find_id" value="<?=$j['id']?>">
<div class="remote-toolbar"><div><h2>搜尋結果 <small>共 <?=count($rows)?> 筆</small></h2><div id="import-progress" role="status" aria-live="polite" <?=!$items?'hidden':''?>><?=count($items)?> 筆匯入工作</div></div><?php if($rows):?><div class="actions"><span id="selected-count">已選 0 筆</span><button id="import-button" type="submit" disabled>下載匯入</button></div><?php endif;?></div>
<div id="poll-message" role="status" hidden></div>
<div class="scroll"><table class="remote-table"><thead><tr><th><input type="checkbox" id="select-all" aria-label="全選查詢結果" title="全選（一次最多 500 筆）"></th><th>日期</th><th>病歷號</th><th>動物名稱</th><th>類型</th><th>影像</th><th>匯入狀態</th></tr></thead><tbody>
<?php foreach($rows as $r):$item=$progress[$r['uid']]??null;$active=$item&&in_array($item['status'],['queued','running'],true);$local=sql('SELECT 1 FROM studies WHERE uid=?',[$r['uid']])->fetch();?><tr data-study-uid="<?=h($r['uid'])?>"><td><input type="checkbox" name="selected[]" value="<?=h($r['uid'])?>" aria-label="選取 <?=h($r['patient'].' '.$r['name'])?>" <?=$active?'disabled':''?>></td><td><?=h($r['date'])?></td><td><?=h($r['patient'])?></td><td><?=h($r['name'])?><?php if(!empty($r['parse_warning'])):?><details class="parse-warning"><summary>欄位核對提示</summary><small><?=h($r['parse_warning'])?></small></details><?php endif;?></td><td><?=h($r['modality'])?></td><td><?=h($r['count']!==''?$r['count']:'未知')?></td><td><span class="status import-state" data-state="<?=h($item['status']??'')?>" title="<?=h($item['detail']??'')?>"><?=h($item['label']??($local?'已存在（未核對）':'未匯入'))?></span></td></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="7" class="empty">沒有符合的影像</td></tr><?php endif;?>
</tbody></table></div>
<?php if($rows):?><noscript><p>請啟用 JavaScript 以使用自動更新及選取功能。</p></noscript><?php endif;?>
</form>
<?php endif;?></section><?php endif;?>
<script src="remote.js?v=4" defer></script>
