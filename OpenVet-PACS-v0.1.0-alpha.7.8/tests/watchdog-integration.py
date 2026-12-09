"""Linux CLI simulation in a disposable copy; no clinical data or DCMTK."""
import json, os, pathlib, shutil, subprocess, tempfile, time
ROOT=pathlib.Path(__file__).resolve().parents[1]
if os.name!='posix':raise SystemExit('POSIX simulation only; use Windows acceptance checklist on Windows.')
with tempfile.TemporaryDirectory(prefix='openvet-watch-') as t:
 root=pathlib.Path(t)/'pacs';shutil.copytree(ROOT,root)
 data=root/'data';(data/'logs').mkdir(parents=True)
 (root/'config.local.php').write_text("<?php return ['data_dir'=>__DIR__.'/data','dcmtk_bin'=>__DIR__.'/dcmtk'];")
 # Accelerated timeouts only in disposable copy.
 w=root/'app/watchdog.php';w.write_text(w.read_text().replace("==='worker'?300:90","==='worker'?5:5").replace('3000000000','1000000000').replace('5*(2**','1*(2**').replace('WATCHDOG_STOP_GRACE=20','WATCHDOG_STOP_GRACE=3'))
 fake=r'''<?php
require __DIR__.'/../app/service.php';
$kind=basename(__FILE__,'.php');$f=fopen(dirp($kind.'.lock'),'c');if(!flock($f,LOCK_EX|LOCK_NB))exit(88);
file_put_contents(dirp($kind.'-starts'),getmypid()."\n",FILE_APPEND|LOCK_EX);
while(true){clearstatcache();$mode=trim((string)@file_get_contents(dirp($kind.'-mode')));
if($mode==='crash'){file_put_contents(dirp($kind.'-mode'),'healthy');exit(7);}
if($mode==='hang'){sleep(1);continue;}
watchdog_pulse($kind);if($mode!=='ignore_stop'&&watchdog_child_stop_requested($kind))exit(0);usleep(200000);}
'''
 for k in ('worker','receiver'):(root/f'core/{k}.php').write_text(fake)
 def read(k):
  try:return json.loads((data/f'{k}-watch.json').read_text())
  except (OSError,ValueError):return {}
 def wait(pred,seconds=18):
  end=time.monotonic()+seconds
  while time.monotonic()<end:
   if pred():return
   time.sleep(.1)
  raise AssertionError(f'timed out: {read("worker")} {read("receiver")}')
 def starts(k):
  try:return [int(x) for x in (data/f'{k}-starts').read_text().splitlines()]
  except OSError:return []
 ps=[]
 try:
  for k in ('worker','receiver'):
   (data/f'{k}-mode').write_text('healthy');ps.append(subprocess.Popen(['php',str(root/f'core/watch-{k}.php')]))
  wait(lambda:all(read(k).get('state')=='running' for k in ('worker','receiver')));print('PASS independent services start',flush=True)
  duplicate=subprocess.run(['php',str(root/'core/watch-worker.php')],timeout=5);assert duplicate.returncode==0 and len(starts('worker'))==1;print('PASS duplicate supervisor rejected',flush=True)
  first=starts('worker')[0];(data/'worker-mode').write_text('crash')
  wait(lambda:len(starts('worker'))>=2 and read('worker').get('state')=='running');assert starts('worker')[-1]!=first and read('worker')['recoveries']==1 and len(starts('receiver'))==1;print('PASS worker crash recovers without interrupting receiver',flush=True)
  (data/'receiver.restart').touch();wait(lambda:len(starts('receiver'))>=2 and read('receiver').get('state')=='running');assert read('receiver')['recoveries']==0;print('PASS administrator restart not counted as crash',flush=True)
  (data/'worker-mode').write_text('hang');wait(lambda:read('worker').get('state')=='retry_wait' and read('worker').get('recoveries')==2)
  (data/'worker-mode').write_text('healthy');wait(lambda:len(starts('worker'))>=3 and read('worker').get('state')=='running');print('PASS stalled heartbeat recovers',flush=True)
  before=len(starts('worker'));(data/'worker-mode').write_text('ignore_stop');(data/'worker.restart').touch()
  wait(lambda:len(starts('worker'))>before and read('worker').get('state')=='running');(data/'worker-mode').write_text('healthy');print('PASS restart deadline forces unresponsive child even with fresh heartbeat',flush=True)
  for k in ('worker','receiver'):(data/f'{k}.stop').touch()
  for p in ps:assert p.wait(timeout=10)==0
  assert all(read(k).get('state')=='stopped' for k in ('worker','receiver'));print('PASS intentional stop disables automatic restart',flush=True)
  (data/'worker.restart').touch();p=subprocess.Popen(['php',str(root/'core/watch-worker.php'),'--service']);ps.append(p)
  wait(lambda:read('worker').get('state')=='running' and not (data/'worker.stop').exists() and not (data/'worker.restart').exists());print('PASS service startup clears stale control flags',flush=True)
  (data/'worker.stop').touch();assert p.wait(timeout=10)==0
 finally:
  for k in ('worker','receiver'):(data/f'{k}-mode').write_text('healthy');(data/f'{k}.stop').touch()
  for p in ps:
   try:p.wait(timeout=10)
   except subprocess.TimeoutExpired:p.kill();p.wait()
