<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Libraries\Claude\ClaudeClientInterface;
use App\Libraries\Claude\ClaudeException;
use App\Libraries\Claude\ClaudeResponse;
use CodeIgniter\HTTP\CURLRequest;
use Config\Archie;
use Throwable;

/**
 * Cloudflare Workers AI client over CI4's CURLRequest, used when AI_PROVIDER = cloudflare.
 *
 * Implements the same contract as ClaudeClient so TutorService, PracticeService and
 * VettingService do not change. Calls the Workers AI REST API:
 * POST {base}/accounts/{account}/ai/run/{model} with an API token (Workers AI permissions).
 *
 * - The system prompt is sent as the first `system` message.
 * - max_tokens is capped by Archie::$cloudflareMaxTokens to protect the free daily allowance.
 * - `effort` has no Workers AI equivalent and is ignored.
 * - Both response shapes are read: `result.response` (older models) and
 *   `result.choices[0].message.content` (chat-completion models).
 * - Workers AI has no refusal stop reason; anything without text throws ClaudeException,
 *   which callers already turn into a learner-safe error.
 */
class CloudflareClient implements ClaudeClientInterface
{
    /**
     * @param Archie           $config Archie settings (account, token, base URL, timeout, cap)
     * @param CURLRequest|null $http   HTTP client (defaults to a fresh CURLRequest)
     */
    public function __construct(
        private readonly Archie $config,
        private readonly ?CURLRequest $http = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function message(string $model, string $system, array $messages, int $maxTokens, ?string $effort = null): ClaudeResponse
    {
        if ($this->config->cloudflareAccountId === '' || $this->config->cloudflareApiToken === '') {
            throw new ClaudeException('CLOUDFLARE_ACCOUNT_ID and CLOUDFLARE_API_TOKEN must be configured.');
        }

        $url  = $this->config->cloudflareBaseUrl . '/accounts/' . rawurlencode($this->config->cloudflareAccountId) . '/ai/run/' . $model;
        $body = [
            'messages'   => array_merge([['role' => 'system', 'content' => $system]], $messages),
            'max_tokens' => max(1, min($maxTokens, $this->config->cloudflareMaxTokens)),
        ];

        try {
            $response = ($this->http ?? single_service('curlrequest'))->post($url, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->config->cloudflareApiToken,
                    'Content-Type'  => 'application/json',
                ],
                'body'        => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'timeout'     => $this->config->claudeTimeout,
                'http_errors' => false,
            ]);
        } catch (Throwable $e) {
            throw new ClaudeException('Workers AI request failed: ' . $e->getMessage(), 0, $e);
        }

        return $this->parse($response->getStatusCode(), (string) $response->getBody());
    }

    /**
     * Parses a Workers AI response envelope into a ClaudeResponse.
     *
     * @param int    $status HTTP status
     * @param string $raw    Response body
     * @throws ClaudeException On HTTP error, unsuccessful envelope, malformed body or no text
     */
    private function parse(int $status, string $raw): ClaudeResponse
    {
        $data = json_decode($raw, true);

        if ($status !== 200 || ! is_array($data) || ($data['success'] ?? false) !== true) {
            // Error bodies carry only codes and messages, never the token.
            throw new ClaudeException('Workers AI HTTP ' . $status . ': ' . mb_substr($raw, 0, 500));
        }

        $result = is_array($data['result'] ?? null) ? $data['result'] : [];

        if (is_string($result['response'] ?? null) && trim($result['response']) !== '') {
            return new ClaudeResponse($result['response'], 'end_turn');
        }

        $choice  = is_array($result['choices'][0] ?? null) ? $result['choices'][0] : [];
        $content = $choice['message']['content'] ?? null;

        if (is_string($content) && trim($content) !== '') {
            $finish = (string) ($choice['finish_reason'] ?? 'stop');

            return new ClaudeResponse($content, $finish === 'length' ? 'max_tokens' : 'end_turn');
        }

        throw new ClaudeException('Workers AI returned no text.');
    }
}
