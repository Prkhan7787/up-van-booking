<?php
declare(strict_types=1);
namespace App\Services;

final class CamsHttpResponse
{
    public function __construct(public readonly int $status,public readonly string $body)
    {
        if ($status<100||$status>599||strlen($body)>65536) throw new \InvalidArgumentException('CAMS_HTTP_RESPONSE_INVALID');
    }
}
