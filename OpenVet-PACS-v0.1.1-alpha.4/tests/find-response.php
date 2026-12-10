<?php
require __DIR__.'/../app/dicom.php';
function ensure($b,$s){if(!$b)throw new RuntimeException($s);echo "PASS $s\n";}
$row=findrow(['0020000D'=>['Value'=>['1.2.3']], '00100010'=>['Value'=>[['Alphabetic'=>'測試^犬']]],'00080061'=>['Value'=>['CR','DX']]]);
ensure($row['name']==='測試^犬'&&$row['modality']==='CR\\DX','JSON PN and modality');
$dump="(0020,000d) UI [1.2.3] # 6, 1 StudyInstanceUID\r\n(0010,0010) PN [測試^犬] # 12, 1 PatientName\r\n(0010,0020) LO [P001] # 4, 1 PatientID\r\n(0020,1208) IS [2] # 2, 1 NumberOfStudyRelatedInstances\r\n(0008,1030) LO (no value available) # 0, 0 StudyDescription\r\n";
$r=finddump($dump);ensure($r['uid']==='1.2.3'&&$r['name']==='測試^犬'&&$r['count']==='2'&&$r['description']==='','dump fields');
try{finddump('(0010,0020) LO [P001] # 4, 1 PatientID');throw new RuntimeException('missing UID accepted');}catch(InvalidArgumentException $e){echo "PASS missing UID rejected\n";}
