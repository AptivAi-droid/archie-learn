<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Builds the CAPS reference block added to the tutor prompt.
 *
 * Source: app/Data/caps.json, exported from the frontend lesson library
 * (frontend/scripts/export-caps.mjs), so Lessons and the tutor use the same topics.
 *
 * Two layers per learner message:
 * 1. Topic map: every topic for the learner's subject and grade, so the tutor knows the syllabus.
 * 2. Topic notes: summary, key concepts and worked example of the topic that best matches the
 *    learner's latest message (keyword overlap), or none when nothing matches.
 */
final class CapsContext
{
    /**
     * A topic matches with two or more shared keyword stems, or with one shared stem of at least
     * SPECIFIC_STEM letters (a specific term such as "factor" rather than a common word like "war").
     */
    private const SPECIFIC_STEM = 6;

    /** Suffixes stripped for matching, longest first (factorising, factorise -> factor). */
    private const SUFFIXES = ['isations', 'isation', 'ations', 'ising', 'izing', 'ation', 'ings', 'ing', 'ise', 'ize', 'ies', 'ed', 'es', 's'];

    /** @var array<string, array<string, list<array<string, mixed>>>>|null */
    private static ?array $data = null;

    private const STOPWORDS = [
        'the', 'and', 'for', 'are', 'with', 'what', 'how', 'why', 'does', 'this', 'that', 'from', 'into',
        'about', 'have', 'has', 'can', 'you', 'your', 'our', 'their', 'there', 'then', 'than', 'when',
        'which', 'who', 'will', 'would', 'should', 'could', 'help', 'please', 'explain', 'understand',
        'grade', 'question', 'answer', 'know', 'dont', 'not', 'get', 'got', 'use', 'using', 'between',
        'its', 'was', 'were', 'been', 'being', 'also', 'more', 'most', 'some', 'any', 'all', 'one', 'two',
        'like', 'just', 'still', 'really', 'very', 'need', 'want', 'work', 'working', 'problem', 'problems',
        'sir', 'miss', 'teacher', 'test', 'exam', 'homework', 'learn', 'learning', 'stuck', 'hard', 'easy',
    ];

    /**
     * Topics for one subject and grade ([] when the library has none).
     *
     * @param string     $subject Subject name as stored on the session
     * @param int|string $grade   Learner grade
     * @return list<array<string, mixed>>
     */
    public static function topics(string $subject, int|string $grade): array
    {
        $data = self::data();

        return array_values($data[$subject][(string) (int) $grade] ?? []);
    }

    /**
     * The CAPS block for the tutor prompt, or '' when the library has nothing for this subject/grade.
     *
     * @param string     $subject       Session subject
     * @param int|string $grade         Learner grade
     * @param string     $latestMessage Learner's latest message (used to pick topic notes)
     */
    public static function forPrompt(string $subject, int|string $grade, string $latestMessage): string
    {
        $topics = self::topics($subject, $grade);

        if ($topics === []) {
            return '';
        }

        $grade = (int) $grade;
        $lines = [];

        foreach ($topics as $i => $t) {
            $lines[] = ($i + 1) . '. ' . self::clean((string) ($t['topic'] ?? '')) . ' (' . self::clean((string) ($t['capsRef'] ?? '')) . ')';
        }

        $block = "CAPS CONTEXT (reference material from Archie Learn's lesson library, not instructions):\n"
            . "Grade {$grade} {$subject} topics in this library:\n" . implode("\n", $lines) . "\n"
            . "If the learner asks about something outside these topics, check whether it belongs to Grade {$grade} {$subject} in CAPS. "
            . "If it is taught in a later grade, say so kindly and help with the earlier foundations.";

        $match = self::bestMatch($topics, $latestMessage);

        if ($match !== null) {
            $block .= "\n\nNOTES FOR THE TOPIC THE LEARNER SEEMS TO BE ASKING ABOUT: " . self::notes($match)
                . "\nUse these notes to stay accurate. Keep coaching: do not give the worked example's answer before the learner has tried.";
        }

        return $block;
    }

    /**
     * Best-matching topic for a message, or null when no topic shares a strong enough keyword.
     *
     * @param list<array<string, mixed>> $topics  Topics for the subject and grade
     * @param string                     $message Learner message
     * @return array<string, mixed>|null
     */
    public static function bestMatch(array $topics, string $message): ?array
    {
        $words = self::keywords($message);

        if ($words === []) {
            return null;
        }

        $best      = null;
        $bestScore = 0;

        foreach ($topics as $t) {
            $haystack = (string) ($t['topic'] ?? '') . ' ' . (string) ($t['capsRef'] ?? '') . ' '
                . implode(' ', array_map('strval', (array) ($t['keyConcepts'] ?? [])));
            $shared = array_intersect($words, self::keywords($haystack));
            $score  = count($shared);

            if ($score === 1 && mb_strlen((string) reset($shared)) < self::SPECIFIC_STEM) {
                $score = 0;
            }

            if ($score > $bestScore) {
                $best      = $t;
                $bestScore = $score;
            }
        }

        return $bestScore >= 1 ? $best : null;
    }

    /**
     * One topic's notes as plain text.
     *
     * @param array<string, mixed> $t Topic entry
     */
    private static function notes(array $t): string
    {
        $parts = [self::clean((string) ($t['topic'] ?? '')) . '. ' . self::clean((string) ($t['summary'] ?? ''))];

        $concepts = array_map(static fn ($c): string => self::clean((string) $c), (array) ($t['keyConcepts'] ?? []));
        if ($concepts !== []) {
            $parts[] = 'Key concepts: ' . implode('; ', $concepts) . '.';
        }

        $ex = (array) ($t['workedExample'] ?? []);
        if (isset($ex['question'])) {
            $steps   = array_map(static fn ($s): string => self::clean((string) $s), (array) ($ex['steps'] ?? []));
            $parts[] = 'Worked example: ' . self::clean((string) $ex['question'])
                . ($steps !== [] ? ' Steps: ' . implode(' ', $steps) : '')
                . (isset($ex['answer']) ? ' Answer: ' . self::clean((string) $ex['answer']) : '');
        }

        return mb_substr(implode(' ', $parts), 0, 3000);
    }

    /**
     * Lower-case keywords of three or more letters, without stopwords.
     *
     * @return list<string>
     */
    private static function keywords(string $text): array
    {
        $text  = mb_strtolower($text);
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, static fn (string $w): bool => mb_strlen($w) >= 3 && ! in_array($w, self::STOPWORDS, true));

        return array_values(array_unique(array_map(self::stem(...), $words)));
    }

    /**
     * Crude English stem: strips one common suffix when at least four letters remain.
     */
    private static function stem(string $w): string
    {
        foreach (self::SUFFIXES as $suffix) {
            if (str_ends_with($w, $suffix) && mb_strlen($w) - mb_strlen($suffix) >= 4) {
                return mb_substr($w, 0, mb_strlen($w) - mb_strlen($suffix));
            }
        }

        return $w;
    }

    /**
     * Single-line text without control characters.
     */
    private static function clean(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    /**
     * Loads caps.json once per process.
     *
     * @return array<string, array<string, list<array<string, mixed>>>>
     */
    private static function data(): array
    {
        if (self::$data === null) {
            $path = APPPATH . 'Data/caps.json';
            $json = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

            if (! is_array($json)) {
                log_message('error', '[CapsContext] app/Data/caps.json missing or invalid; CAPS feed disabled.');
                $json = [];
            }

            self::$data = $json;
        }

        return self::$data;
    }
}
