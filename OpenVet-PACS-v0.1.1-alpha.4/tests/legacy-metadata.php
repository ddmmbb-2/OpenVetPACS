<?php
require __DIR__.'/../app/legacy-metadata.php';
function must($x){if(!$x)throw new RuntimeException('assertion failed');}
$j=legacy_meta_parse(<<<'DUMP'
(0008,0016) UI [1.2.3] # 6, 1 SOPClassUID
(0008,0018) UI [1.2.4] # 6, 1 SOPInstanceUID
(0020,000d) UI [1.2.5] # 6, 1 StudyInstanceUID
(0020,000e) UI [1.2.6] # 6, 1 SeriesInstanceUID
(0010,0010) PN [犬^測試] # 12, 1 PatientName
(0028,0002) US 1 # 2, 1 SamplesPerPixel
(0028,0004) CS [MONOCHROME2] # 12, 1 PhotometricInterpretation
(0028,0010) US 2000 # 2, 1 Rows
(0028,0011) US 3000 # 2, 1 Columns
(0028,0100) US 16 # 2, 1 BitsAllocated
(0028,0101) US 14 # 2, 1 BitsStored
(0028,0102) US 13 # 2, 1 HighBit
(0028,0103) US 0 # 2, 1 PixelRepresentation
(0028,0030) DS [0.15\0.15] # 10, 2 PixelSpacing
(0028,1050) DS [1000\2000] # 10, 2 WindowCenter
(0028,0009) AT (0018,1063) # 4, 1 FrameIncrementPointer
(0008,2112).(0008,0018) UI [1.2.9] # 6, 1 SOPInstanceUID
(7fe0,0010) OW 0000\0001 # 4, 1 PixelData
DUMP);
must($j['00100010']['Value'][0]['Alphabetic']==='犬^測試');must($j['00280030']['Value']===[0.15,0.15]);must($j['00280009']['Value']===['00181063']);must(!isset($j['7FE00010']));
$r=['uid'=>'1.2.4','series_uid'=>'1.2.6','study_uid'=>'1.2.5','sop_class'=>'1.2.3'];must(legacy_meta_validate($j,$r)===$j);
try{legacy_meta_validate($j,array_replace($r,['uid'=>'1.2.9']));throw new RuntimeException('expected error');}catch(DwError $e){must($e->status===422);}
echo "Legacy 2D metadata tests passed\n";
