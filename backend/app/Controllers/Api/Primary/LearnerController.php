<?php

declare(strict_types=1);

namespace App\Controllers\Api\Primary;

use App\Controllers\Api\ApiController;
use App\Libraries\ApiException;
use App\Libraries\Primary\LearnerContext;
use App\Libraries\Primary\LearnerService;
use App\Libraries\Primary\LearnerSessionService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Child endpoints. The child is always the one resolved by the `learner-auth` filter.
 */
class LearnerController extends ApiController
{
    /**
     * GET primary/learner/me
     */
    public function me(): ResponseInterface
    {
        return $this->handle(fn (): array => [['learner' => LearnerService::presentForChild($this->learner())]]);
    }

    /**
     * GET primary/learner/catalog
     */
    public function catalog(): ResponseInterface
    {
        return $this->handle(fn (): array => [(new LearnerService())->catalog($this->learner())]);
    }

    /**
     * GET primary/learner/lessons/{lessonId}
     */
    public function lesson(string $lessonId): ResponseInterface
    {
        return $this->handle(fn (): array => [(new LearnerService())->lesson($this->learner(), $lessonId)]);
    }

    /**
     * POST primary/learner/sync
     */
    public function sync(): ResponseInterface
    {
        return $this->handle(function (): array {
            $result = (new LearnerService())->sync($this->learner(), $this->body()['events'] ?? null);
            (new LearnerSessionService())->touch((int) LearnerContext::sessionId());

            return [$result];
        });
    }

    /**
     * PUT primary/learner/settings
     */
    public function settings(): ResponseInterface
    {
        return $this->handle(fn (): array => [['settings' => (new LearnerService())->updateSettings($this->learner(), $this->body()['settings'] ?? null)]]);
    }

    /**
     * POST primary/learner/signout
     */
    public function signOut(): ResponseInterface
    {
        return $this->handle(function (): array {
            $this->learner();
            (new LearnerSessionService())->revoke((int) LearnerContext::sessionId());

            return [['ok' => true]];
        });
    }

    /**
     * The child resolved for this request.
     *
     * @return array<string, mixed>
     * @throws ApiException 401 when the filter did not resolve one
     */
    private function learner(): array
    {
        return LearnerContext::learner() ?? throw new ApiException('Please ask a grown-up to sign you in again.', 401);
    }
}
