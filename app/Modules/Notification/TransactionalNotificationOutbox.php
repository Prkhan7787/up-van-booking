<?php
declare(strict_types=1);
namespace App\Modules\Notification;

interface TransactionalNotificationOutbox
{
    /** Called only while the booking repository transaction is active. */
    public function enqueueEmail(int $entityId,string $dedupeKey,array $payload):bool;
}
