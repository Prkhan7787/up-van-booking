<?php
declare(strict_types=1);
namespace App\Services;

abstract class CamsAuthorizationException extends \RuntimeException
{
    private const REASONS=['cams_not_authorized','permission_response_invalid','permission_code_unmapped','transport_unavailable'];
    public readonly string $reasonCode;
    public function __construct(string $reasonCode)
    {
        if (!in_array($reasonCode,self::REASONS,true)) throw new \InvalidArgumentException('CAMS failure reason rejected.');
        $this->reasonCode=$reasonCode;
        parent::__construct($reasonCode);
    }
}
