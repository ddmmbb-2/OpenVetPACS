<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/install.php';
require __DIR__.'/../app/receiver.php';
try {
    if(!full_deployment())throw new RuntimeException('Full deployment config directory missing. Run INSTALL.bat.');
    $change=($argv[1]??'')==='set-receiver';
    if(count($argv)>1&&(!$change||count($argv)!==4))throw new InvalidArgumentException('Invalid command.');
    // Do not inspect a partially created schema while the web installer holds its lock.
    $lock=fopen(config_directory().'/.install.lock','c');
    if(!$lock)throw new RuntimeException('Cannot open installation lock');
    try {
        if(!flock($lock,($change?LOCK_EX:LOCK_SH)|LOCK_NB)){$result=['state'=>'busy'];}
        else {
            $s=installation_state();$result=['state'=>$s];
            if($s==='ready') {
                $c=receive_setting();
                if($change){
                    if(receiver_running())throw new RuntimeException('Receiver must be stopped before changing settings');
                    // '-' carries the empty IP hint through Windows PowerShell native argument handling.
                    receiver_save($c['ae'],$argv[2],$argv[3]==='-'?'':$argv[3]);
                    $c=receive_setting();
                }
                $result+=['ae'=>$c['ae'],'port'=>$c['port'],'ip'=>$c['ip'],'worker'=>windows_service_id('worker'),'receiver'=>windows_service_id('receiver')];
            } elseif($change){throw new RuntimeException('Initialize the database first.');}
        }
    } finally {fclose($lock);}
    echo json_encode($result,JSON_THROW_ON_ERROR);
} catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
