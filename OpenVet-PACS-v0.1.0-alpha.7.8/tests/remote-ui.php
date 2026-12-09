<?php
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../app/remote-ui.php';
function check($condition,$name){if(!$condition)throw new RuntimeException($name);echo "PASS $name\n";}
$job=['node_id'=>3,'payload'=>jencode(['date'=>'20261201-20261208','patient'=>'ABC','name'=>'小狗'])];
$d=remote_search_defaults($job);check($d===['node'=>3,'from'=>'2026-12-01','to'=>'2026-12-08','patient'=>'ABC','name'=>'小狗'],'retained search filters');
$job['payload']=jencode(['date'=>'20261208']);$d=remote_search_defaults($job);check($d['from']==='2026-12-08'&&$d['to']==='2026-12-08','single date');
$job['payload']=jencode(['date'=>'-20261208']);$d=remote_search_defaults($job);check($d['from']===''&&$d['to']==='2026-12-08','open date range');
$job['payload']=jencode(['date'=>'']);$d=remote_search_defaults($job);check($d['from']===''&&$d['to']==='','no date constraint');
$_SESSION=[];remote_track(9,['1.2.3'=>10]);check(remote_tracked(9)===['1.2.3'=>10],'job tracking');
for($i=11;$i<=21;$i++)remote_track($i,['1.2.3'=>$i+1]);check(count($_SESSION['remote_imports'])===10&&remote_tracked(9)===[],'bounded session tracking');
check(remote_status_label('review')==='已處理，待核對','review not success');
