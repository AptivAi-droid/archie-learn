<?php

declare(strict_types=1);

namespace App\Controllers\Api\Primary;

use App\Controllers\Api\ApiController;
use App\Libraries\Primary\ContentRepository;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Educator-facing content map: objectives, CAPS reference, rights and review status. Never answers.
 */
class ContentController extends ApiController
{
    /**
     * GET primary/content
     */
    public function index(): ResponseInterface
    {
        return $this->handle(static function (): array {
            $content = new ContentRepository();

            return [[
                'lessons' => array_map(
                    static fn (array $l): array => ContentRepository::meta($l) + ['adult_support' => $l['adult_support']],
                    array_values($content->all()),
                ),
            ]];
        });
    }
}
