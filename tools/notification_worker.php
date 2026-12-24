<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
try{
    $db=App\Database\ConnectionFactory::connect('auth_test');
    $result=(new App\Services\Notifications\NotificationWorker($db))->runOnce((int)($argv[1]??20));
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}catch(Throwable){fwrite(STDERR,"Notification worker unavailable; details were not exposed.\n");exit(1);}
