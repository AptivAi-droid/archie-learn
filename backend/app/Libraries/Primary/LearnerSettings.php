<?php

declare(strict_types=1);

namespace App\Libraries\Primary;

use App\Libraries\ApiException;

/**
 * Display and support settings for a child profile.
 *
 * "Child" keys are comfort choices the child may change. "Adult" keys change what help is
 * given (for example speaking a word the child is meant to decode) and only the guardian
 * may change them.
 */
final class LearnerSettings
{
    public const CHILD = [
        'text_size'     => [1, 2, 3],
        'spacing'       => ['normal', 'wide'],
        'contrast'      => ['standard', 'high'],
        'font'          => ['standard', 'serif', 'wide'],
        'reduce_motion' => [true, false],
        'calm'          => [true, false],
    ];

    public const ADULT = [
        'read_aloud'       => ['instructions', 'off'],
        'decoding_support' => [false, true],
        'passage_support'  => [false, true],
    ];

    public const DEFAULTS = [
        'text_size' => 1, 'spacing' => 'normal', 'contrast' => 'standard', 'font' => 'standard',
        'reduce_motion' => false, 'calm' => false,
        'read_aloud' => 'instructions', 'decoding_support' => false, 'passage_support' => false,
    ];

    /**
     * Stored settings merged over the defaults.
     *
     * @param string|null $json primary_learners.settings
     * @return array<string, mixed>
     */
    public static function decode(?string $json): array
    {
        $stored = $json === null ? [] : (json_decode($json, true) ?: []);

        return array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
    }

    /**
     * Applies a change set. Unknown keys and values are rejected, and adult keys are refused
     * unless the caller is the guardian.
     *
     * @param array<string, mixed> $current Current settings
     * @param mixed                $changes Requested changes
     * @param bool                 $isAdult Whether the guardian is making the change
     * @return array<string, mixed> New settings
     * @throws ApiException 422 unknown key or value, 403 adult-only key
     */
    public static function apply(array $current, mixed $changes, bool $isAdult): array
    {
        if (! is_array($changes)) {
            throw new ApiException('Settings must be a list of choices.', 422);
        }

        foreach ($changes as $key => $value) {
            if (isset(self::ADULT[$key]) && ! $isAdult) {
                throw new ApiException('Only a grown-up can change that setting.', 403);
            }

            $allowed = self::CHILD[$key] ?? self::ADULT[$key] ?? null;

            if ($allowed === null || ! in_array($value, $allowed, true)) {
                throw new ApiException('That setting is not available.', 422, [(string) $key => 'Unknown setting or value.']);
            }

            $current[$key] = $value;
        }

        return $current;
    }
}
