<?php

declare(strict_types=1);

namespace App\Controllers\Api\Primary;

use App\Controllers\Api\ApiController;
use App\Libraries\Primary\GuardianService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Guardian (parent role) endpoints for managing child profiles. Thin: all rules live in GuardianService.
 */
class GuardianController extends ApiController
{
    /**
     * GET primary/guardian/consent-notice
     */
    public function consentNotice(): ResponseInterface
    {
        return $this->handle(fn (): array => [(new GuardianService())->consentNotice()]);
    }

    /**
     * GET primary/guardian/learners
     */
    public function index(): ResponseInterface
    {
        return $this->handle(fn (): array => [(new GuardianService())->learners($this->userId())]);
    }

    /**
     * POST primary/guardian/learners
     */
    public function create(): ResponseInterface
    {
        return $this->handle(fn (): array => [(new GuardianService())->create($this->userId(), $this->body()), 201]);
    }

    /**
     * GET primary/guardian/learners/{id}
     */
    public function show($id = null): ResponseInterface
    {
        return $this->handle(fn (): array => [(new GuardianService())->detail($this->userId(), (int) $id)]);
    }

    /**
     * PUT primary/guardian/learners/{id}
     */
    public function update($id = null): ResponseInterface
    {
        return $this->handle(fn (): array => [(new GuardianService())->update($this->userId(), (int) $id, $this->body())]);
    }

    /**
     * DELETE primary/guardian/learners/{id}
     */
    public function delete($id = null): ResponseInterface
    {
        return $this->handle(function () use ($id): array {
            (new GuardianService())->delete($this->userId(), (int) $id, $this->body());

            return [['ok' => true]];
        });
    }

    /**
     * POST primary/guardian/learners/{id}/consent/withdraw
     */
    public function withdrawConsent(string $id): ResponseInterface
    {
        return $this->handle(fn (): array => [(new GuardianService())->withdrawConsent($this->userId(), (int) $id)]);
    }

    /**
     * POST primary/guardian/learners/{id}/consent/grant
     */
    public function grantConsent(string $id): ResponseInterface
    {
        return $this->handle(fn (): array => [(new GuardianService())->grantConsent($this->userId(), (int) $id, $this->body())]);
    }

    /**
     * POST primary/guardian/learners/{id}/sessions
     */
    public function startSession(string $id): ResponseInterface
    {
        return $this->handle(fn (): array => [(new GuardianService())->startSession($this->userId(), (int) $id, $this->body()), 201]);
    }

    /**
     * DELETE primary/guardian/learners/{id}/sessions
     */
    public function revokeSessions(string $id): ResponseInterface
    {
        return $this->handle(fn (): array => [['ok' => true, 'ended' => (new GuardianService())->revokeSessions($this->userId(), (int) $id)]]);
    }

    /**
     * GET primary/guardian/learners/{id}/activity
     */
    public function activity(string $id): ResponseInterface
    {
        return $this->handle(fn (): array => [(new GuardianService())->activity($this->userId(), (int) $id)]);
    }

    /**
     * GET primary/guardian/learners/{id}/export
     */
    public function export(string $id): ResponseInterface
    {
        return $this->handle(fn (): array => [(new GuardianService())->export($this->userId(), (int) $id)]);
    }

    /**
     * GET primary/guardian/learners/{id}/access-log
     */
    public function accessLog(string $id): ResponseInterface
    {
        return $this->handle(fn (): array => [(new GuardianService())->accessLog($this->userId(), (int) $id)]);
    }

    /**
     * POST primary/guardian/learners/{id}/classes
     */
    public function joinClass(string $id): ResponseInterface
    {
        return $this->handle(fn (): array => [(new GuardianService())->joinClass($this->userId(), (int) $id, $this->body()), 201]);
    }

    /**
     * DELETE primary/guardian/learners/{id}/classes/{classId}
     */
    public function leaveClass(string $id, string $classId): ResponseInterface
    {
        return $this->handle(function () use ($id, $classId): array {
            (new GuardianService())->leaveClass($this->userId(), (int) $id, (int) $classId);

            return [['ok' => true]];
        });
    }
}
