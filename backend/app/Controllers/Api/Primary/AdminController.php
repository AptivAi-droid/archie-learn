<?php

declare(strict_types=1);

namespace App\Controllers\Api\Primary;

use App\Controllers\Api\ApiController;
use App\Libraries\Primary\AdminService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Admin endpoint for the primary pilot (counts, content status, access trail).
 */
class AdminController extends ApiController
{
    /**
     * GET primary/admin/overview
     */
    public function overview(): ResponseInterface
    {
        return $this->handle(fn (): array => [(new AdminService())->overview($this->userId())]);
    }
}
