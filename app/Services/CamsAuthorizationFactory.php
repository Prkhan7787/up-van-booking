<?php
declare(strict_types=1);
namespace App\Services;

final class CamsAuthorizationFactory
{
    public static function create(): CamsAuthorizationVerifier
    {
        $configuration=CamsAuthorizationConfiguration::fromRuntimeEnvironment();
        if ($configuration===null) throw new CamsAuthorizationUnavailableException('transport_unavailable');
        return new CamsApiVerifier($configuration);
    }

    public static function tryCreateSessionRevalidator(): ?CamsSessionRevalidator
    {
        $configuration=CamsAuthorizationConfiguration::fromRuntimeEnvironment();
        if ($configuration===null) return null;
        return new CamsSessionRevalidator(new CamsApiVerifier($configuration),$configuration->revalidationIntervalSeconds);
    }
}
