<?php
require __DIR__.'/../app/receiver.php';
function check($v,$s){if(!$v)throw new RuntimeException($s);echo "PASS $s\n";}
function parse_log($text){$f=tempnam(sys_get_temp_dir(),'pacs-test-');try{file_put_contents($f,$text);return receipt_evidence($f);}finally{unlink($f);}}
$start="I: Association Received\n";$end="I: Association Release\n";$rq="I: Received Store Request\nD: Affected SOP Instance UID     : 1.2.3\nI: storing DICOM file: C:\\PACS Data\\DX.X.1.2.99.dcm\n";
check(parse_log($start.$rq.$end)===['DX.X.1.2.99.dcm'=>'1.2.3'],'released association + exact filename and SOP UID');
check(parse_log($start.$rq)===[],'incomplete association not eligible');
check(parse_log($start.$rq."I: Association Aborted\n")===[],'aborted association not eligible');
check(parse_log($start.$rq."E: cannot write file\n".$end)===[],'write error fails closed');
check(parse_log($start.$rq."W: file already exists\n".$end)===[],'overwrite warning fails closed');
check(parse_log($start.str_replace('D: Affected SOP Instance UID     : 1.2.3' . "\n",'',$rq).$end)===[],'missing request UID rejected');
check(parse_log($start.$rq.rtrim($end))===[],'partial log line rejected');
check(parse_log($start.$rq.$end.$start.$rq)===['DX.X.1.2.99.dcm'=>'1.2.3'],'completed association survives subsequent unfinished association');
check(ipv4('192.168.0.2')==='192.168.0.2','IPv4 validation');
try{ipv4('x;cmd');throw new RuntimeException('invalid IP accepted');}catch(InvalidArgumentException $e){echo "PASS invalid IP rejected\n";}

check(parse_log($start.str_replace('D: Affected','Affected',$rq).$end)===['DX.X.1.2.99.dcm'=>'1.2.3'],'multiline logger without repeated D prefix');
check(parse_log($start."W: association negotiation warning\n".$rq.$end)===['DX.X.1.2.99.dcm'=>'1.2.3'],'pre-store negotiation warning does not block index');
check(parse_log($start.$rq."W: DcmFileFormat::validateMetaInfo() Meta Information Header is not updated!\n".$end)===['DX.X.1.2.99.dcm'=>'1.2.3'],'known meta information warning');
check(parse_log($start.$rq."W: unexpected truncated dataset\n".$end)===[],'unknown storage warning remains blocked');
