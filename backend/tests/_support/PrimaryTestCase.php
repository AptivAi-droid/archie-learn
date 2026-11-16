<?php

declare(strict_types=1);

namespace Tests\Support;

use CodeIgniter\Test\TestResponse;
use Config\Primary;

/**
 * Helpers for Archie Learn Primary feature tests. All people and children are synthetic.
 */
abstract class PrimaryTestCase extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The shipped lessons are unreviewed drafts; tests opt in to seeing them explicitly.
        config(Primary::class)->requireReviewedContent = false;
    }

    /**
     * Valid consent block for the current notice version.
     *
     * @return array<string, mixed>
     */
    protected function consent(): array
    {
        return ['version' => config(Primary::class)->consentVersion, 'authority_confirmed' => true, 'accepted' => true];
    }

    /**
     * Creates a child profile as the given guardian and returns its id.
     *
     * @param string               $token Guardian token
     * @param array<string, mixed> $extra Field overrides
     */
    protected function child(string $token, array $extra = []): int
    {
        $response = $this->api('post', 'primary/guardian/learners', $extra + ['display_name' => 'Lulu', 'grade' => 3, 'consent' => $this->consent()], $token);
        $response->assertStatus(201);

        return (int) $this->body($response)['id'];
    }

    /**
     * Hands a device to the child and returns the child session token.
     *
     * @param string $token     Guardian token
     * @param int    $learnerId Child id
     */
    protected function childToken(string $token, int $learnerId): string
    {
        $response = $this->api('post', "primary/guardian/learners/{$learnerId}/sessions", ['device_label' => 'Test tablet'], $token);
        $response->assertStatus(201);

        return (string) $this->body($response)['token'];
    }

    /**
     * Builds an answer event.
     *
     * @param mixed $response Child's response
     * @return array<string, mixed>
     */
    protected function answer(string $lesson, string $item, mixed $response, int $attempt = 1, int $hints = 0): array
    {
        return ['id' => $this->uuid(), 'kind' => 'answer', 'lesson_id' => $lesson, 'item_id' => $item, 'response' => $response,
            'attempt_no' => $attempt, 'hints_used' => $hints, 'at' => gmdate('c')];
    }

    /**
     * Builds a lesson-complete event.
     *
     * @return array<string, mixed>
     */
    protected function complete(string $lesson): array
    {
        return ['id' => $this->uuid(), 'kind' => 'lesson_complete', 'lesson_id' => $lesson, 'at' => gmdate('c')];
    }

    /**
     * Sends events as the child.
     *
     * @param list<array<string, mixed>> $events Events
     */
    protected function sync(string $childToken, array $events): TestResponse
    {
        return $this->api('post', 'primary/learner/sync', ['events' => $events], $childToken);
    }

    /**
     * A random RFC 4122 style id, as the device would create.
     */
    protected function uuid(): string
    {
        $h = bin2hex(random_bytes(16));

        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20, 12);
    }
}
