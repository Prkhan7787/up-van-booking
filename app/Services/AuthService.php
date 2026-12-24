<?php
declare(strict_types=1);
namespace App\Services;

use App\Contracts\AuthEventLogger;
use App\Contracts\AuthRepository;
use App\Core\AuthenticationException;
use App\Core\SessionManager;
use App\Models\AuthenticatedPrincipal;
use App\Models\AuthState;

final class AuthService
{
    public function __construct(
        private readonly AuthRepository $repository,
        private readonly LoginRateLimiter $rateLimiter,
        private readonly PasswordHasher $hasher,
        private readonly SessionManager $sessions,
        private readonly AuthEventLogger $events,
    ) {
        // The Argon2id dummy hash is built lazily in login(); building it here cost ~0.4 s on every page.
    }

    public function login(string $identifier, string $password, string $sourceAddress, ?string $requiredRole = null): AuthenticatedPrincipal
    {
        if ($requiredRole !== null && !in_array($requiredRole, ['driver'], true)) throw new \InvalidArgumentException('Unsupported login role constraint.');
        $emailIdentifier = strtolower(trim($identifier));
        $emailValid = strlen($emailIdentifier) <= 254 && filter_var($emailIdentifier, FILTER_VALIDATE_EMAIL) !== false;
        $phone = !$emailValid ? PhoneNumberPolicy::normalize($identifier) : null;
        $lookupIdentifier = $emailValid ? $emailIdentifier : $phone;
        $state = null;
        $rateKey = $phone ?? ($emailValid ? $emailIdentifier : strtolower(trim($identifier)));
        $result = $this->rateLimiter->attempt($rateKey, $sourceAddress, function () use ($lookupIdentifier, $emailValid, $phone, $password, $requiredRole, &$state): bool {
            $account = $lookupIdentifier !== null ? $this->repository->findLoginAccount($lookupIdentifier) : null;
            if ($account !== null && ($account->phoneLogin !== !$emailValid)) $account = null;
            $dummyHash = $this->hasher->dummyHash();
            $verified = $account?->verify($password, $this->hasher, $dummyHash)
                ?? $this->hasher->verify($password, $dummyHash);

            if (!$verified || $account === null || !$account->active) return false;

            $candidate = $this->repository->loadAuthState($account->id);
            if ($candidate === null || !$candidate->active || $candidate->userId !== $account->id) return false;
            if (($requiredRole === 'driver' || in_array('driver', $candidate->roles, true))
                && $candidate->roles !== ['driver']) return false;
            // Staff sign in through Microsoft 365 + CAMS; passwords are for driver accounts only.
            if ($candidate->roles !== ['driver'] && \App\Core\Env::get('PASSWORD_LOGIN_STAFF_ALLOWED', 'false') !== 'true') return false;

            if ($account->requiresRehash($this->hasher) && PasswordPolicy::isValidForSetting($password)) {
                $this->repository->replacePasswordHash($account->id, $this->hasher->hash($password));
            }
            $state = $candidate;
            return true;
        });

        if (!$result->allowed) {
            $this->events->record('login.rate_limited', null);
            throw AuthenticationException::invalidCredentials();
        }
        if (!$result->authenticated || !$state instanceof AuthState) {
            $this->events->record('login.failure', null);
            throw AuthenticationException::invalidCredentials();
        }

        $this->sessions->establish($state->userId, $state->authVersion);
        if (session_status() === PHP_SESSION_ACTIVE && in_array('driver', $state->roles, true)) {
            $_SESSION['driver_welcome_pending'] = true;
        }
        try {
            $this->events->record('login.success', $state->userId);
        } catch (\Throwable $error) {
            $this->sessions->invalidateAuthentication();
            throw $error;
        }

        return new AuthenticatedPrincipal($state->userId, $state->authVersion, $state->roles, $state->displayName);
    }

    /** Logout remains POST + CSRF at the route boundary; this service always destroys the session. */
    public function logout(): void
    {
        $claims = $this->sessions->claims();
        try {
            if ($claims !== null) $this->events->record('logout.success', $claims['user_id']);
        } finally {
            $this->sessions->destroy();
        }
    }
}
