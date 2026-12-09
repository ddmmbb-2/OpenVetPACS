<?php
require __DIR__.'/../app/legacy-viewer.php';require __DIR__.'/../app/dicomweb.php';
function verify($x){if(!$x)throw new RuntimeException('test failed');}
verify(legacy_viewer_uid('/viewer/1.2.3')==='1.2.3');
verify(legacy_study_supported('DX,CR'));verify(!legacy_study_supported('DX,CT'));verify(!legacy_study_supported('MR'));verify(!legacy_study_supported('DX\\MR'));verify(legacy_study_supported('OCT'));
$q=['requestType'=>'WADO','studyUID'=>'1.2','seriesUID'=>'1.3','objectUID'=>'1.4','contentType'=>'application/dicom'];verify(dw_wado_keys($q)===['1.2','1.3','1.4']);
foreach([['objectUID'=>'../x'],['requestType'=>'other'],['contentType'=>'image/jpeg'],['frameNumber'=>'1']] as $bad){try{dw_wado_keys(array_replace($q,$bad));throw new RuntimeException('expected rejection');}catch(DwError $e){verify(in_array($e->status,[400,406]));}}
echo "Legacy viewer tests passed\n";
