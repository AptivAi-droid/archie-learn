<?php

declare(strict_types=1);

namespace App\Libraries\Primary;

/**
 * Deterministic marking for primary practice items. No AI, no randomness.
 *
 * The browser has a line-for-line mirror (primary/assets/js/marker.js) so a child gets
 * feedback offline; both are checked against content/primary/marker-vectors.json. The
 * server never trusts a result sent by the browser - it re-marks every synced answer here.
 */
final class Marker
{
    /**
     * Marks one response against an item definition from a lesson file.
     *
     * @param array<string, mixed> $item     Item definition (kind, answer, ...)
     * @param mixed                $response Decoded response from the device
     * @return bool True when the response is correct
     */
    public static function mark(array $item, mixed $response): bool
    {
        $answer = $item['answer'] ?? null;

        return match ($item['kind'] ?? '') {
            'choice'   => is_string($response) && is_string($answer) && trim($response) === $answer,
            'number'   => self::toInt($response) !== null && self::toInt($response) === self::toInt($answer),
            'word'     => self::markWord($answer, $response),
            'build'    => self::markBuild($answer, $response),
            'equation' => self::markEquation($answer, $response),
            default    => false,
        };
    }

    /**
     * Parses a whole number typed by a child ("42", " 42 ", "1 000"). Rejects anything else.
     *
     * @param mixed $value Raw value
     * @return int|null The number, or null when it is not a whole number
     */
    public static function toInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $clean = preg_replace('/\s+/', '', $value) ?? '';

        return preg_match('/^-?\d{1,9}$/', $clean) === 1 ? (int) $clean : null;
    }

    /**
     * Normalises a typed word: lower case, single spaces, no end punctuation.
     *
     * @param string $value Raw text
     */
    public static function normaliseWord(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/\s+/', ' ', $value) ?? '';

        return rtrim($value, '.!?,');
    }

    /**
     * Normalises an operation sign to "+", "-" or "x".
     *
     * @param mixed $op Raw sign
     */
    public static function normaliseOp(mixed $op): ?string
    {
        return match (is_string($op) ? trim($op) : '') {
            '+' => '+',
            '-', "\u{2212}" => '-',
            'x', 'X', '*', "\u{00D7}" => 'x',
            default => null,
        };
    }

    /**
     * @param mixed $answer   One accepted word or a list of accepted words
     * @param mixed $response Typed text
     */
    private static function markWord(mixed $answer, mixed $response): bool
    {
        if (! is_string($response)) {
            return false;
        }

        $accepted = array_map(static fn ($a): string => self::normaliseWord((string) $a), (array) $answer);

        return in_array(self::normaliseWord($response), $accepted, true);
    }

    /**
     * @param mixed $answer   Ordered list of tiles
     * @param mixed $response Ordered list chosen by the child
     */
    private static function markBuild(mixed $answer, mixed $response): bool
    {
        if (! is_array($answer) || ! is_array($response) || ! array_is_list($response)) {
            return false;
        }

        foreach ($response as $tile) {
            if (! is_string($tile)) {
                return false;
            }
        }

        return $response === array_values($answer);
    }

    /**
     * @param mixed $answer   List of accepted [a, op, b] number sentences
     * @param mixed $response { a, op, b }
     */
    private static function markEquation(mixed $answer, mixed $response): bool
    {
        if (! is_array($answer) || ! is_array($response)) {
            return false;
        }

        $a  = self::toInt($response['a'] ?? null);
        $b  = self::toInt($response['b'] ?? null);
        $op = self::normaliseOp($response['op'] ?? null);

        if ($a === null || $b === null || $op === null) {
            return false;
        }

        foreach ($answer as $accepted) {
            if (is_array($accepted) && count($accepted) === 3
                && self::toInt($accepted[0]) === $a && self::normaliseOp($accepted[1]) === $op && self::toInt($accepted[2]) === $b) {
                return true;
            }
        }

        return false;
    }
}
