"""Process simulation using actual supervisor, worker and remote manager; mocked DICOM/DB."""
import json, pathlib, shutil, subprocess, tempfile, time
src=pathlib.Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as tmp:
 root=pathlib.Path(tmp)/'pacs';shutil.copytree(src,root);data=root/'data';(data/'logs').mkdir(parents=True)
 (root/'config.local.php').write_text("<?php return ['data_dir'=>__DIR__.'/data','dcmtk_bin'=>__DIR__.'/dcmtk'];")
 (root/'app/receiver.php').write_text('''<?php
 require_once __DIR__.'/service.php';function receive_schema():void{}
 function receipt_process():bool{file_put_contents(dirp('scan-ticks'),"scan\\n",FILE_APPEND|LOCK_EX);return false;}
 ''')
 (root/'core/remote.php').write_text('''<?php
 define('PACS_REMOTE_CHILD',true);require __DIR__.'/../app/service.php';
 if(remote_stop_requested())exit(1);$f=fopen(dirp('remote.lock'),'c');if(!flock($f,LOCK_EX|LOCK_NB))exit(2);
 file_put_contents(dirp('remote-starts'),getmypid()."\\n",FILE_APPEND|LOCK_EX);
 while(!remote_stop_requested()){worker_progress('remote','simulated long C-GET');clearstatcache();if(is_file(dirp('remote-crash'))){unlink(dirp('remote-crash'));exit(7);}usleep(200000);}
 ''')
 def read(name):
  try:return json.loads((data/name).read_text())
  except (OSError,ValueError):return {}
 def lines(name):
  try:return (data/name).read_text().splitlines()
  except OSError:return []
 def wait(pred,sec=20):
  end=time.monotonic()+sec
  while time.monotonic()<end:
   if pred():return
   time.sleep(.1)
  raise AssertionError(str((read('worker-watch.json'),read('worker-progress.json'),read('remote-progress.json'))))
 p=subprocess.Popen(['php',str(root/'core/watch-worker.php'),'--service'])
 try:
  wait(lambda:read('remote-progress.json').get('phase')=='remote' and read('worker-watch.json').get('state')=='running')
  old=lines('remote-starts')[0];n=len(lines('scan-ticks'));wait(lambda:len(lines('scan-ticks'))>=n+2)
  assert lines('remote-starts')==[old] and read('remote-progress.json')['phase']=='remote'
  assert read('remote-pulse.json')['pid']!=read('worker-pulse.json')['pid']
  print('PASS local scan continues during long remote job; separate heartbeats',flush=True)
  localpid=read('worker-watch.json')['child_pid'];(data/'remote-crash').touch();wait(lambda:len(lines('remote-starts'))>=2)
  assert read('worker-watch.json')['child_pid']==localpid;print('PASS remote crash recovers without restarting local scan',flush=True)
  (data/'worker.restart').touch();wait(lambda:len(lines('remote-starts'))>=3 and read('worker-watch.json').get('state')=='running')
  assert read('worker-watch.json')['child_pid']!=localpid;print('PASS shared restart replaces both processes',flush=True)
  (data/'worker.stop').touch();assert p.wait(timeout=20)==0
  print('PASS shared stop terminates both processes',flush=True)
 finally:
  (data/'worker.stop').touch()
  try:p.wait(timeout=25)
  except subprocess.TimeoutExpired:p.kill();p.wait()
