<?php
if(PHP_SAPI!=="cli")exit(1);
require __DIR__."/supervise.php";
exit(supervise("receiver",in_array('--service',$argv,true)));
