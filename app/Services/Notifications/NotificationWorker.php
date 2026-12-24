<?php
declare(strict_types=1);
namespace App\Services\Notifications;

use PDO;

final class NotificationWorker
{
    private const BACKOFF = [1,5,15,60,240];
    public function __construct(private readonly PDO $db, private readonly GraphClient $transport = new GraphClient()) {}

    /** @return array{mode:string,picked:int,accepted:int,retry:int,dead:int,simulated:int} */
    public function runOnce(int $limit=20): array
    {
        $limit=max(1,min(100,$limit)); $mode=\App\Core\Env::get('GRAPH_MODE','dry_run');
        $stale=max(15,min(240,(int)\App\Core\Env::get('NOTIFY_STALE_MINUTES','15')));
        $this->db->exec("UPDATE notification_outbox SET status='pending',updated_at=UTC_TIMESTAMP() WHERE status='processing' AND last_attempt_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL {$stale} MINUTE)");
        $counts=['mode'=>$mode,'picked'=>0,'accepted'=>0,'retry'=>0,'dead'=>0,'simulated'=>0];
        for($i=0;$i<$limit;$i++){
            $job=$this->claim(); if($job===null)break; $counts['picked']++;
            try{$payload=json_decode((string)$job['payload'],true,32,JSON_THROW_ON_ERROR);$result=$this->transport->sendMail(is_array($payload)?$payload:[]);}catch(\Throwable){$result=['ok'=>false,'retryable'=>true,'code'=>'WORKER_EXCEPTION','request_id'=>null];}
            $attempt=(int)$job['attempt_count']+1; $max=max(1,min(10,(int)\App\Core\Env::get('NOTIFY_MAX_ATTEMPTS','6')));
            if($result['ok']&&$result['code']==='SIMULATED'){$this->finish((int)$job['id'],'simulated',$attempt,'SIMULATED',null,$result['request_id']??null);$counts['simulated']++;continue;}
            if($result['ok']){$this->finish((int)$job['id'],'accepted',$attempt,null,null,$result['request_id']??null);$counts['accepted']++;continue;}
            if(!$result['retryable']||$attempt >= $max){$this->finish((int)$job['id'],'dead',$attempt,(string)$result['code'],null,$result['request_id']??null);$counts['dead']++;continue;}
            $minutes=self::BACKOFF[min($attempt-1,count(self::BACKOFF)-1)];$this->finish((int)$job['id'],'failed',$attempt,(string)$result['code'],$minutes,$result['request_id']??null);$counts['retry']++;
        }
        return $counts;
    }

    /** @return array<string,mixed>|null */
    private function claim(): ?array
    {
        $this->db->beginTransaction();
        try{$q=$this->db->query("SELECT id,payload,attempt_count FROM notification_outbox WHERE status IN ('pending','failed') AND (next_attempt_at IS NULL OR next_attempt_at<=UTC_TIMESTAMP()) ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED");$job=$q->fetch(PDO::FETCH_ASSOC);
            if(!$job){$this->db->commit();return null;}
            $u=$this->db->prepare("UPDATE notification_outbox SET status='processing',last_attempt_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE id=:id");$u->execute(['id'=>$job['id']]);$this->db->commit();return $job;
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function finish(int $id,string $status,int $attempt,?string $code,?int $retryMinutes,?string $requestId):void
    {
        $sql="UPDATE notification_outbox SET status=:status,attempt_count=:attempt,error_code=:code,error_message=NULL,provider_request_id=:request_id,accepted_at=IF(:accepted='accepted',UTC_TIMESTAMP(),accepted_at),next_attempt_at=".
            ($retryMinutes===null?'NULL':'DATE_ADD(UTC_TIMESTAMP(), INTERVAL '.$retryMinutes.' MINUTE)').",updated_at=UTC_TIMESTAMP() WHERE id=:id";
        $q=$this->db->prepare($sql);$q->execute(['status'=>$status,'attempt'=>$attempt,'code'=>$code,'request_id'=>$requestId,'accepted'=>$status,'id'=>$id]);
    }
}
