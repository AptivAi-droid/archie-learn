<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\Claude\ClaudeException;
use App\Libraries\CloudflareClient;
use CodeIgniter\HTTP\URI;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockCURLRequest;
use Config\App;
use Config\Archie;

/**
 * Request shape and response parsing of the Workers AI client (no network).
 *
 * @internal
 */
final class CloudflareClientTest extends CIUnitTestCase
{
    private function client(string $output): array
    {
        $config                      = new Archie();
        $config->cloudflareAccountId = 'acc123';
        $config->cloudflareApiToken  = 'cf-test';
        $config->cloudflareMaxTokens = 800;
        $http                        = new MockCURLRequest(config(App::class), new URI('https://api.cloudflare.com/'), null, []);
        $http->setOutput($output);

        return [new CloudflareClient($config, $http), $http];
    }

    public function testRequestPutsSystemFirstCapsTokensAndUsesBearerToken(): void
    {
        [$client, $http] = $this->client((string) json_encode(['success' => true, 'result' => ['response' => 'What is the first step?']]));

        $response = $client->message('@cf/meta/llama-3.3-70b-instruct-fp8-fast', 'sys', [['role' => 'user', 'content' => 'hi']], 4096, 'low');

        $this->assertSame('What is the first step?', $response->text);
        $this->assertFalse($response->isRefusal());

        $this->assertStringContainsString('Authorization: Bearer cf-test', implode("\n", $http->curl_options[CURLOPT_HTTPHEADER]));
        $this->assertStringEndsWith('/accounts/acc123/ai/run/@cf/meta/llama-3.3-70b-instruct-fp8-fast', $http->curl_options[CURLOPT_URL]);

        $body = json_decode($http->curl_options[CURLOPT_POSTFIELDS], true);
        $this->assertSame([['role' => 'system', 'content' => 'sys'], ['role' => 'user', 'content' => 'hi']], $body['messages']);
        $this->assertSame(800, $body['max_tokens']);
        $this->assertArrayNotHasKey('output_config', $body);
    }

    public function testChatCompletionShapeIsRead(): void
    {
        [$client] = $this->client((string) json_encode([
            'success' => true,
            'result'  => ['choices' => [['message' => ['role' => 'assistant', 'content' => '{"score":3}'], 'finish_reason' => 'stop']]],
        ]));

        $this->assertSame('{"score":3}', $client->message('m', 's', [['role' => 'user', 'content' => 'x']], 100)->text);
    }

    public function testUnsuccessfulEnvelopeThrows(): void
    {
        [$client] = $this->client((string) json_encode(['success' => false, 'errors' => [['code' => 4006, 'message' => 'daily free allocation used']]]));

        $this->expectException(ClaudeException::class);
        $client->message('m', 's', [['role' => 'user', 'content' => 'x']], 100);
    }

    public function testMissingCredentialsThrow(): void
    {
        $config = new Archie();
        $config->cloudflareAccountId = '';
        $config->cloudflareApiToken  = '';

        $this->expectException(ClaudeException::class);
        (new CloudflareClient($config))->message('m', 's', [['role' => 'user', 'content' => 'x']], 100);
    }
}
