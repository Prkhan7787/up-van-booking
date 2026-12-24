<?php
declare(strict_types=1);
namespace App\Services;

/** The Microsoft email belongs to a locally managed driver account, which must use password sign-in. */
final class CamsDriverAccountException extends \RuntimeException {}
