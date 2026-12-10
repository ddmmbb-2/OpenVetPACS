<?php
declare(strict_types=1);
require __DIR__.'/../app/guest-share.php';
function verify(bool $ok,string $what):void{if(!$ok)throw new RuntimeException($what);echo "PASS $what\n";}
function reject(callable $f,int $status,string $what):void{try{$f();throw new RuntimeException('unexpected allow '.$what);}catch(DwError $e){verify($e->status===$status,$what);}}
$t=str_repeat('a',64);$t2=str_repeat('b',64);$h=guest_handle($t);$st='1.2.3';$se='1.3';$se2='1.5';$in='1.4';$in2='1.6';
$r=['study_uid'=>$st,'guest_token'=>$t];$ids=[[$se,$se2],[$se=>[$in],$se2=>[$in2]]];$s=guest_alias($t,'study',$st);$a=guest_alias($t,'series',$se);$b=guest_alias($t,'instance',$in);
verify(strlen($h)===32&&$h!==guest_handle($t2),'opaque per-share handle');
verify(guest_path('/'.$h.'/viewer/'.$s)===[$h,'/viewer/'.$s],'guest viewer path');
foreach(['/0/zip','/abc/zip','/12/viewer/1.2.3','/'.$h,'/'.$h.'x/zip'] as $x)reject(fn()=>guest_path($x),404,'bad guest path '.$x);
verify(guest_cookie($h)!==guest_cookie(guest_handle($t2)),'per-share cookie names');
verify(uid($s)===$s&&$s!==$st&&$s!==guest_alias($t2,'study',$st)&&$s!==guest_alias($t,'series',$st),'valid numeric UID aliases scoped by share and kind');
verify(guest_alias($t,'study',$st)===$s,'stable alias for refresh');
verify(guest_route('/studies',['StudyInstanceUID'=>'1.2.4','limit'=>'1000'],$r,$ids)===['qido',['studies',null,null,null,null],['StudyInstanceUID'=>$st,'limit'=>'1']],'QIDO forced single study');
verify(guest_route('/legacy/studies/'.$s.'/metadata',[],$r,$ids)===['legacy',['metadata',$st,null,null,null],[]],'OHIF metadata maps real study');
verify(guest_route('/studies/'.$s.'/series',[],$r,$ids)[0]==='qido','OHIF series');
verify(guest_route('/studies/'.$s.'/series/'.$a.'/instances',['SOPInstanceUID'=>$b],$r,$ids)[2]['SOPInstanceUID']===$in,'QIDO alias filter');
reject(fn()=>guest_route('/legacy/studies/'.$st.'/metadata',[],$r,$ids),403,'raw study UID rejected');
reject(fn()=>guest_route('/legacy/studies/'.guest_alias($t2,'study',$st).'/metadata',[],$r,$ids),403,'other share alias rejected');
reject(fn()=>guest_route('/studies/'.$s,[],$r,$ids),404,'unneeded retrieve endpoint disabled');
$q=['requestType'=>'WADO','studyUID'=>$s,'seriesUID'=>$a,'objectUID'=>$b,'contentType'=>'application/dicom'];
$w=guest_route('/wadouri',$q,$r,$ids);verify($w[0]==='wado'&&dw_wado_keys($w[2])===[$st,$se,$in],'WADO maps all aliases');
reject(fn()=>guest_route('/wadouri',array_replace($q,['studyUID'=>$st]),$r,$ids),403,'raw WADO study');
reject(fn()=>guest_route('/wadouri',array_replace($q,['objectUID'=>$in]),$r,$ids),403,'raw WADO instance');
reject(fn()=>guest_route('/wadouri',array_replace($q,['objectUID'=>guest_alias($t,'instance',$in2)]),$r,$ids),403,'wrong series instance rejected');
$m=['0020000D'=>dw_attr('UI',$st),'0020000E'=>dw_attr('UI',$se),'00080018'=>dw_attr('UI',$in),'00080016'=>dw_attr('UI','1.2.840.10008.5.1.4.1.1.1')];$m2=guest_alias_metadata($m,$t);verify($m2['0020000D']['Value'][0]===$s&&$m2['0020000E']['Value'][0]===$a&&$m2['00080018']['Value'][0]===$b&&$m2['00080016']===$m['00080016'],'metadata aliases match routing and preserve SOP class');
verify(share_lookup('bad')===null,'malformed share token');
