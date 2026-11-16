<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\ApiException;
use App\Libraries\Primary\LearnerContext;
use App\Libraries\Primary\LearnerSessionService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Authenticates a primary learner's device session (`Authorization: Bearer alp_...`).
 *
 * Child sessions are a separate credential from Shield access tokens: a child token is
 * rejected by `api-auth` (so it can never reach adult, tutor-chat or admin routes) and an
 * adult token is rejected here.
 */
class LearnerAuthFilter implements FilterInterface
{
    /**
     * Rejects with 401 (no valid session) or 403 (consent not active).
     *
     * @param RequestInterface  $request   Current request
     * @param list<string>|null $arguments Unused
     * @return ResponseInterface|null Error response, or null to continue
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        LearnerContext::clear();

        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $header = $request->getHeaderLine('Authorization');

        try {
            $resolved = (new LearnerSessionService())->resolve(str_starts_with($header, 'Bearer ') ? substr($header, 7) : '');
        } catch (ApiException $e) {
            return service('response')->setStatusCode($e->getStatus())->setJSON($e->toBody());
        }

        LearnerContext::set($resolved['learner'], $resolved['session_id']);

        return null;
    }

    /**
     * No post-processing.
     *
     * @param RequestInterface  $request   Current request
     * @param ResponseInterface $response  Current response
     * @param list<string>|null $arguments Unused
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): void
    {
    }
}
