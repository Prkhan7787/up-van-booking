<?php
declare(strict_types=1);
namespace App\Services;

final class MicrosoftVerifiedEmail
{
    public static function fromClaims(object $claims): string
    {
        // CAMS authorization uses only Microsoft's signed `email` claim.
        // UPN/preferred_username are identifiers, not a verified email address.
        $value=$claims->email??null;
        if (is_string($value)) {
            $email=trim($value);
            if ($email!==''&&strlen($email)<=254&&filter_var($email,FILTER_VALIDATE_EMAIL)!==false&&!preg_match('/[\r\n\x00]/',$email))
                return strtolower($email);
        }
        throw new \UnexpectedValueException('MICROSOFT_EMAIL_CLAIM_MISSING');
    }
}
