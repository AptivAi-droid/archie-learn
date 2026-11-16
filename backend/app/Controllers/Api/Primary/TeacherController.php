<?php

declare(strict_types=1);

namespace App\Controllers\Api\Primary;

use App\Controllers\Api\ApiController;
use App\Libraries\Primary\TeacherService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Teacher endpoints for primary classes. Thin: all rules live in TeacherService.
 */
class TeacherController extends ApiController
{
    /**
     * GET primary/teacher/classes
     */
    public function index(): ResponseInterface
    {
        return $this->handle(fn (): array => [(new TeacherService())->classes($this->userId())]);
    }

    /**
     * POST primary/teacher/classes
     */
    public function create(): ResponseInterface
    {
        return $this->handle(fn (): array => [(new TeacherService())->create($this->userId(), $this->body()), 201]);
    }

    /**
     * GET primary/teacher/classes/{id}
     */
    public function show($id = null): ResponseInterface
    {
        return $this->handle(fn (): array => [(new TeacherService())->overview($this->userId(), (int) $id)]);
    }

    /**
     * DELETE primary/teacher/classes/{id}
     */
    public function delete($id = null): ResponseInterface
    {
        return $this->handle(function () use ($id): array {
            (new TeacherService())->delete($this->userId(), (int) $id);

            return [['ok' => true]];
        });
    }

    /**
     * GET primary/teacher/classes/{id}/learners/{learnerId}
     */
    public function learner(string $id, string $learnerId): ResponseInterface
    {
        return $this->handle(fn (): array => [(new TeacherService())->learner($this->userId(), (int) $id, (int) $learnerId)]);
    }

    /**
     * DELETE primary/teacher/classes/{id}/learners/{learnerId}
     */
    public function removeLearner(string $id, string $learnerId): ResponseInterface
    {
        return $this->handle(function () use ($id, $learnerId): array {
            (new TeacherService())->removeLearner($this->userId(), (int) $id, (int) $learnerId);

            return [['ok' => true]];
        });
    }
}
