<?php
declare(strict_types=1);
namespace App\Middleware;

use App\Contracts\AuthEventLogger;
use App\Contracts\AuthRepository;
use App\Core\AuthenticationRequiredException;
use App\Core\SessionManager;
use App\Models\AuthenticatedPrincipal;
use App\Services\CamsSessionRevalidator;

final class AuthenticationMiddleware
{
    public function __construct(
        private readonly AuthRepository $repository,
        private readonly SessionManager $sessions,
        private readonly AuthEventLogger $events,
        private readonly ?CamsSessionRevalidator $camsRevalidator = null,
    ) {}

    public function principal(): ?AuthenticatedPrincipal
    {
        $claims = $this->sessions->claims();
        if ($claims === null) return null;
        $state = $this->repository->loadAuthState($claims['user_id']);
        if ($state === null || !$state->active || $state->authVersion !== $claims['auth_version']) {
            $this->events->record('session.revoked', $claims['user_id']);
            $this->sessions->invalidateAuthentication();
            return null;
        }
        if (($_SESSION['auth_provider']??null)==='microsoft_cams') {
            if ($this->camsRevalidator===null) { $this->sessions->invalidateAuthentication(); return null; }
            $forceCamsCheck=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'))==='POST';
            if (!$this->camsRevalidator->revalidate($state,$forceCamsCheck)) return null;
        }
        return new AuthenticatedPrincipal($state->userId, $state->authVersion, $state->roles, $state->displayName);
    }

    public function requireAuthenticated(): AuthenticatedPrincipal
    {
        return $this->principal() ?? throw new AuthenticationRequiredException();
    }
}
