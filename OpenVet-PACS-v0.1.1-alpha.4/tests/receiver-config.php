<?php
require __DIR__.'/../app/receiver.php';
function expect($actual,$expected,$name){if($actual!==$expected)throw new RuntimeException($name);echo "PASS $name\n";}
$base=['ae'=>'OPENVET','port'=>11112,'ip'=>''];
expect(receiver_config(['ae'=>'OPENVET','port'=>'11112']),$base,'default configuration requires no IP or whitelist');
expect(receiver_config($base+['sources'=>'','confirmed'=>false]),$base,'legacy unconfirmed settings accepted');
expect(receiver_config($base+['sources'=>'192.168.1.2','confirmed'=>true]),$base,'legacy source restrictions are ignored');
expect(receiver_config(['ae'=>'XRAY','port'=>'104','ip'=>'192.168.1.10']),['ae'=>'XRAY','port'=>104,'ip'=>'192.168.1.10'],'optional display IP retained');
foreach([['ae'=>'','port'=>11112],['ae'=>'OPENVET','port'=>0],['ae'=>'OPENVET','port'=>11112,'ip'=>'bad']] as $invalid){try{receiver_config($invalid);throw new RuntimeException('invalid configuration accepted');}catch(InvalidArgumentException $e){echo "PASS invalid value rejected\n";}}
