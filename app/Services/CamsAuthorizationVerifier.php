<?php
declare(strict_types=1);
namespace App\Services;

interface CamsAuthorizationVerifier
{
    /** Ask CAMS for the email's level and return the local roles it grants. @throws CamsAuthorizationException */
    public function authorize(string $verifiedMicrosoftEmail): CamsAuthorization;

    /** Session check: the local roles must still equal what CAMS grants. @param list<string> $localRoles @throws CamsAuthorizationException */
    public function verify(string $verifiedMicrosoftEmail,array $localRoles): void;
}
