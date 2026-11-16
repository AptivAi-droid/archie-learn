<?php

declare(strict_types=1);

namespace App\Libraries\Primary;

/**
 * The child resolved by the `learner-auth` filter for the current request. Identity always
 * comes from the server-side session row - never from a learner id in the URL or body.
 */
final class LearnerContext
{
    /** @var array<string, mixed>|null */
    private static ?array $learner = null;

    private static ?int $sessionId = null;

    /**
     * Sets the resolved child and session for this request.
     *
     * @param array<string, mixed> $learner   primary_learners row
     * @param int                  $sessionId primary_learner_sessions id
     */
    public static function set(array $learner, int $sessionId): void
    {
        self::$learner   = $learner;
        self::$sessionId = $sessionId;
    }

    /**
     * Clears the context (start of every request).
     */
    public static function clear(): void
    {
        self::$learner   = null;
        self::$sessionId = null;
    }

    /**
     * The resolved child, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function learner(): ?array
    {
        return self::$learner;
    }

    /**
     * The resolved session id, or null.
     */
    public static function sessionId(): ?int
    {
        return self::$sessionId;
    }
}
