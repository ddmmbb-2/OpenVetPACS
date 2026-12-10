<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
const MAX_INTERRUPTED_RETRIES=2;
function recover_interrupted_jobs():void {
 db()->exec('CREATE TABLE IF NOT EXISTS job_recovery(job_id INTEGER PRIMARY KEY REFERENCES jobs(id), attempts INTEGER NOT NULL DEFAULT 0)');
 db()->beginTransaction();try{
  $rows=sql("SELECT j.id,j.kind,COALESCE(r.attempts,0) AS attempts FROM jobs j LEFT JOIN job_recovery r ON r.job_id=j.id WHERE j.status='running'")->fetchAll();
  foreach($rows as $row){$id=(int)$row['id'];$n=(int)$row['attempts'];if(in_array($row['kind'],['echo','find','get'],true)&&$n<MAX_INTERRUPTED_RETRIES){$n++;sql('INSERT INTO job_recovery(job_id,attempts) VALUES(?,?) ON CONFLICT(job_id) DO UPDATE SET attempts=excluded.attempts',[$id,$n]);sql("UPDATE jobs SET status='queued',result=?,updated=CURRENT_TIMESTAMP WHERE id=?",[jencode(['note'=>'背景程序中斷，已自動重新排程；前次暫存保留','recovery_attempt'=>$n]),$id]);}else{sql("UPDATE jobs SET status='interrupted',result=?,updated=CURRENT_TIMESTAMP WHERE id=?",[jencode(['note'=>'已達自動復原上限或非可重試工作；原始暫存保留，請檢查後重試']),$id]);}}
  db()->commit();
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
