<?php
require __DIR__.'/../app/dicomweb.php';
function check($v){if(!$v)throw new RuntimeException('assertion failed');}
function denied($f,$status){try{$f();throw new RuntimeException('expected error');}catch(DwError $e){check($e->status===$status);}}
check(dw_path('/studies/1.2/series/1.3/instances/1.4/frames/1,2')===['frames','1.2','1.3','1.4',[1,2]]);
check(dw_path('/studies/1.2/metadata')===['metadata','1.2',null,null,null]);
denied(fn()=>dw_path('/studies/../series'),400);denied(fn()=>dw_path('/studies/1.2/series/1.3/instances/1.4/frames/0'),404);
check(dw_attr('PN','犬^測試')['Value'][0]['Alphabetic']==='犬^測試');
check(dw_page(['limit'=>'20','offset'=>'1'])===' LIMIT 20 OFFSET 1');check(dw_pattern('A*_%?')==='A%\\_\\%_');
$j=['00280010'=>dw_attr('US',2),'00280011'=>dw_attr('US',3),'00280100'=>dw_attr('US',16),'00280002'=>dw_attr('US',1),'00280004'=>dw_attr('CS','MONOCHROME2'),'00280008'=>dw_attr('IS',2)];
check(dw_frame_layout($j,2,24)===12);denied(fn()=>dw_frame_layout($j,2,23),422);$j['00280004']=dw_attr('CS','RGB');denied(fn()=>dw_frame_layout($j,2,24),406);
$_SERVER['HTTP_ACCEPT']='multipart/related; type="application/octet-stream"; transfer-syntax=*';check(dw_accept('application/octet-stream','1.2.840.10008.1.2.1'));check(!dw_accept('application/dicom'));
$_SERVER['HTTP_ACCEPT']='multipart/related; type="application/dicom"; transfer-syntax=1.2.840.10008.1.2.4.90';check(!dw_accept('application/dicom','1.2.840.10008.1.2.1'));
echo "DICOMweb helper tests passed\n";
