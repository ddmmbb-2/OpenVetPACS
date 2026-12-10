<?php
// Non-destructive codec acceptance test with a real DICOM. Never writes to instances.
require __DIR__.'/../app/dicom.php';if(PHP_SAPI!=='cli'||count($argv)!==2){fwrite(STDERR,"Usage: php tests/jpeg2000-sample.php <original.dcm>\n");exit(2);}
$src=realpath($argv[1]);if(!$src||!is_file($src)){fwrite(STDERR,"DICOM not found\n");exit(2);}
$work=compression_work();$original=hash_file('sha256',$src);$exit=0;
try{$v=compression_validate($src,$work);unset($v['path']);echo jencode($v).PHP_EOL;if($v['state']!=='done')$exit=1;}
catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);$exit=1;}
finally{compression_remove_work($work);if(hash_file('sha256',$src)!==$original){fwrite(STDERR,"Unexpected input modification!\n");$exit=2;}}
exit($exit);
