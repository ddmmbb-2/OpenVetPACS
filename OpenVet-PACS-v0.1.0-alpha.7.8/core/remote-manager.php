<?php
// Existing WinSW service identity remains unchanged. Its local indexing child
// supervises this separate network child, with its own lock and heartbeat.
final class RemoteManager {
 private $p=null;private int $pid=0,$last=0,$seq=0,$retry=0;private string $token; private string $kind;
 public function __construct(string $token,string $kind="remote"){if(!in_array($kind,["remote","compression"],true))throw new InvalidArgumentException("Invalid child");$this->token=$token;$this->kind=$kind;}
 public function tick():void {
  if($this->token===''||watchdog_child_stop_requested('worker'))return;
  $now=hrtime(true);
  if(is_resource($this->p)){
   $s=proc_get_status($this->p);
   if(!$s['running']){proc_close($this->p);$this->p=null;$this->retry=$now+5000000000;return;}
   $pulse=watchdog_read($this->kind.'-pulse.json');if(watchdog_valid_pulse($pulse,$this->token,$this->pid)&&$pulse['seq']>$this->seq){$this->seq=$pulse['seq'];$this->last=$now;}
   if($now-$this->last>300000000000){error_log($this->kind.' child heartbeat timeout');if(watch_terminate($this->p)){proc_close($this->p);$this->p=null;}$this->last=hrtime(true);$this->retry=$this->last+5000000000;}
   return;
  }
  if($now<$this->retry||child_lock_running($this->kind))return;
  $null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
  $this->p=proc_open([PHP_BINARY,...(php_ini_loaded_file()?['-c',php_ini_loaded_file()]:[]),'-f',__DIR__.'/'.$this->kind.'.php','--','--supervised='.$this->token],[0=>['file',$null,'r'],1=>['file',$null,'w'],2=>['file',dirp('logs/'.$this->kind.'-child-stderr.log'),'a']],$pipes,realpath(ROOT),null,['bypass_shell'=>true]);
  if(!is_resource($this->p)){$this->retry=$now+5000000000;return;}
  $this->pid=(int)proc_get_status($this->p)['pid'];$this->last=$now;$this->seq=0;
 }
 public function stop():void {
  if(!is_resource($this->p))return;
  // The shared stop/restart flag is observed by both children. Do not wait
  // for an entire network operation; parent watchdog also has a hard deadline.
  $end=hrtime(true)+5000000000;
  while(proc_get_status($this->p)['running']&&hrtime(true)<$end)usleep(100000);
  if(proc_get_status($this->p)['running']&&!watch_terminate($this->p)){error_log('Remote child could not be stopped; ownership check prevents a second remote job runner');return;}
  proc_close($this->p);$this->p=null;
 }
}
