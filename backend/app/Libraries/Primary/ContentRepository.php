<?php

declare(strict_types=1);

namespace App\Libraries\Primary;

use Config\Primary;

/**
 * Reads the versioned lesson files under content/primary. Content lives in JSON, apart
 * from interface code, so an educator can review it and a new grade or language is added
 * by adding files - never by translating automatically.
 *
 * A file that fails validation is never served; it is reported by `php spark primary:content`.
 */
class ContentRepository
{
    public const SCHEMA_VERSION  = 1;
    public const SUBJECTS        = ['reading', 'maths'];
    public const KINDS           = ['choice', 'number', 'word', 'build', 'equation'];
    public const PHASES          = ['guided', 'practice', 'extra'];
    public const REVIEW_STATUSES = ['draft', 'in_review', 'approved'];

    /** @var array<string, array<string, mixed>>|null Valid lessons keyed by id */
    private ?array $lessons = null;

    /** @var array<string, list<string>> Validation errors keyed by file name */
    private array $problems = [];

    /**
     * @param string|null $path Content folder (defaults to Config\Primary::$contentPath)
     */
    public function __construct(private ?string $path = null)
    {
        $this->path ??= config(Primary::class)->contentPath;
    }

    /**
     * Every valid lesson, ordered by subject then order.
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        if ($this->lessons !== null) {
            return $this->lessons;
        }

        $this->lessons  = [];
        $this->problems = [];

        foreach (glob($this->path . '/*/grade*/*.json') ?: [] as $file) {
            $lesson = json_decode((string) file_get_contents($file), true);
            $errors = is_array($lesson) ? self::validate($lesson) : ['File is not valid JSON.'];

            if ($errors === [] && basename($file, '.json') !== $lesson['id']) {
                $errors[] = 'File name must match the lesson id.';
            }

            if ($errors !== []) {
                $this->problems[basename($file)] = $errors;

                continue;
            }

            $this->lessons[$lesson['id']] = $lesson;
        }

        uasort($this->lessons, static fn (array $a, array $b): int => [$a['subject'], $a['order']] <=> [$b['subject'], $b['order']]);

        return $this->lessons;
    }

    /**
     * Files that failed validation, with the reasons.
     *
     * @return array<string, list<string>>
     */
    public function problems(): array
    {
        $this->all();

        return $this->problems;
    }

    /**
     * One lesson by id, or null.
     *
     * @param string $id Lesson id
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        return $this->all()[$id] ?? null;
    }

    /**
     * Lessons for one grade and language. With $approvedOnly, unreviewed lessons are left out.
     *
     * @param int    $grade        Grade 1-7
     * @param string $language     Language code
     * @param bool   $approvedOnly Only review status "approved"
     * @return list<array<string, mixed>>
     */
    public function forLearner(int $grade, string $language, bool $approvedOnly): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (array $l): bool => $l['grade'] === $grade && $l['language'] === $language
                && (! $approvedOnly || $l['review']['status'] === 'approved'),
        ));
    }

    /**
     * Metadata only (no steps or answers): what adults and the catalogue see.
     *
     * @param array<string, mixed> $lesson Full lesson
     * @return array<string, mixed>
     */
    public static function meta(array $lesson): array
    {
        $questions = array_filter($lesson['steps'], static fn (array $s): bool => $s['type'] === 'question');

        return [
            'id'                => $lesson['id'],
            'version'           => $lesson['version'],
            'grade'             => $lesson['grade'],
            'subject'           => $lesson['subject'],
            'language'          => $lesson['language'],
            'order'             => $lesson['order'],
            'title'             => $lesson['title'],
            'learner_goal'      => $lesson['learner_goal'],
            'objective'         => $lesson['objective'],
            'skill'             => $lesson['skill'],
            'caps'              => $lesson['caps'],
            'review'            => $lesson['review'],
            'rights'            => $lesson['rights'],
            'accessibility'     => $lesson['accessibility'],
            'estimated_minutes' => $lesson['estimated_minutes'],
            'question_count'    => count($questions),
        ];
    }

    /**
     * Finds a question item inside a lesson.
     *
     * @param array<string, mixed> $lesson Full lesson
     * @param string               $itemId Step id
     * @return array<string, mixed>|null The question step (id, phase, item)
     */
    public static function question(array $lesson, string $itemId): ?array
    {
        foreach ($lesson['steps'] as $step) {
            if ($step['type'] === 'question' && $step['id'] === $itemId) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Validates a decoded lesson file against content schema v1.
     *
     * @param array<mixed> $l Decoded JSON
     * @return list<string> Problems found (empty when valid)
     */
    public static function validate(array $l): array
    {
        $e = [];

        foreach (['id', 'title', 'learner_goal', 'objective', 'skill', 'language', 'subject'] as $key) {
            if (! is_string($l[$key] ?? null) || trim($l[$key]) === '') {
                $e[] = "Missing text field: {$key}.";
            }
        }

        foreach (['version', 'grade', 'order', 'estimated_minutes'] as $key) {
            if (! is_int($l[$key] ?? null) || $l[$key] < 1) {
                $e[] = "Missing whole number: {$key}.";
            }
        }

        if (($l['schema_version'] ?? null) !== self::SCHEMA_VERSION) {
            $e[] = 'schema_version must be ' . self::SCHEMA_VERSION . '.';
        }

        if (! is_string($l['id'] ?? null) || preg_match('/^[a-z0-9-]{3,64}$/', $l['id']) !== 1) {
            $e[] = 'id must be lower-case letters, digits and hyphens.';
        }

        if (! in_array($l['subject'] ?? null, self::SUBJECTS, true)) {
            $e[] = 'subject must be reading or maths.';
        }

        if (is_int($l['grade'] ?? null) && ($l['grade'] < 1 || $l['grade'] > 7)) {
            $e[] = 'grade must be 1-7.';
        }

        foreach (['document', 'content_area', 'topic', 'verification'] as $key) {
            if (! is_string($l['caps'][$key] ?? null) || $l['caps'][$key] === '') {
                $e[] = "caps.{$key} is required (source reference).";
            }
        }

        if (! in_array($l['caps']['verification'] ?? null, ['unverified', 'verified'], true)) {
            $e[] = 'caps.verification must be unverified or verified.';
        }

        if (! in_array($l['review']['status'] ?? null, self::REVIEW_STATUSES, true)) {
            $e[] = 'review.status must be draft, in_review or approved.';
        } elseif ($l['review']['status'] === 'approved'
            && (empty($l['review']['reviewer']) || empty($l['review']['reviewed_on']) || ($l['caps']['verification'] ?? '') !== 'verified')) {
            $e[] = 'An approved lesson needs review.reviewer, review.reviewed_on and caps.verification = verified.';
        }

        foreach (['text', 'images', 'audio'] as $key) {
            if (! is_string($l['rights'][$key] ?? null) || $l['rights'][$key] === '') {
                $e[] = "rights.{$key} is required.";
            }
        }

        foreach (['decoding_objective', 'timed', 'relies_on_colour', 'relies_on_sound'] as $key) {
            if (! is_bool($l['accessibility'][$key] ?? null)) {
                $e[] = "accessibility.{$key} must be true or false.";
            }
        }

        if (($l['accessibility']['timed'] ?? false) === true) {
            $e[] = 'Timed activities are not allowed in the pilot.';
        }

        if (! is_array($l['adult_support'] ?? null) || $l['adult_support'] === []) {
            $e[] = 'adult_support needs at least one plain-language tip.';
        }

        return array_merge($e, self::validateSteps($l['steps'] ?? null));
    }

    /**
     * @param mixed $steps Steps array from a lesson file
     * @return list<string>
     */
    private static function validateSteps(mixed $steps): array
    {
        if (! is_array($steps) || $steps === [] || ! array_is_list($steps)) {
            return ['steps must be a non-empty list.'];
        }

        $e      = [];
        $ids    = [];
        $phases = [];
        $teach  = false;

        foreach ($steps as $i => $s) {
            $id = is_array($s) ? ($s['id'] ?? null) : null;

            if (! is_string($id) || preg_match('/^[a-z0-9_-]{1,32}$/', $id) !== 1 || isset($ids[$id])) {
                $e[] = "Step {$i}: id missing, invalid or repeated.";

                continue;
            }

            $ids[$id] = true;

            switch ($s['type'] ?? '') {
                case 'teach':
                    $teach = true;
                    if (! is_array($s['text'] ?? null) || $s['text'] === []) {
                        $e[] = "Step {$id}: teach needs text.";
                    }
                    break;

                case 'example':
                    if (! is_array($s['lines'] ?? null) || $s['lines'] === []) {
                        $e[] = "Step {$id}: example needs lines.";
                    }
                    break;

                case 'passage':
                    if (! is_array($s['paragraphs'] ?? null) || $s['paragraphs'] === [] || empty($s['title'])) {
                        $e[] = "Step {$id}: passage needs a title and paragraphs.";
                    }
                    break;

                case 'question':
                    $phases[$s['phase'] ?? ''] = true;
                    $e = array_merge($e, self::validateQuestion($id, $s));
                    break;

                default:
                    $e[] = "Step {$id}: unknown type.";
            }
        }

        if (! $teach) {
            $e[] = 'A lesson needs at least one teach step (explicit instruction).';
        }

        foreach (self::PHASES as $phase) {
            if (! isset($phases[$phase])) {
                $e[] = "A lesson needs at least one {$phase} question.";
            }
        }

        return $e;
    }

    /**
     * @param string               $id Step id
     * @param array<string, mixed> $s  Question step
     * @return list<string>
     */
    private static function validateQuestion(string $id, array $s): array
    {
        $e    = [];
        $item = $s['item'] ?? null;

        if (! in_array($s['phase'] ?? null, self::PHASES, true)) {
            $e[] = "Step {$id}: phase must be guided, practice or extra.";
        }

        if (! is_array($item) || ! in_array($item['kind'] ?? null, self::KINDS, true)) {
            return array_merge($e, ["Step {$id}: item.kind is missing or unknown."]);
        }

        if (! is_string($item['prompt'] ?? null) || $item['prompt'] === '') {
            $e[] = "Step {$id}: prompt is required.";
        }

        if (! is_array($item['hints'] ?? null) || count($item['hints']) < 1) {
            $e[] = "Step {$id}: at least one prewritten hint is required.";
        }

        if (empty($item['feedback']['correct']) || empty($item['feedback']['reveal'])) {
            $e[] = "Step {$id}: feedback.correct and feedback.reveal are required.";
        }

        $answer = $item['answer'] ?? null;
        $sample = match ($item['kind']) {
            'choice'   => $answer,
            'number'   => $answer,
            'word'     => is_array($answer) ? ($answer[0] ?? null) : $answer,
            'build'    => $answer,
            'equation' => is_array($answer) && is_array($answer[0] ?? null)
                ? ['a' => $answer[0][0] ?? null, 'op' => $answer[0][1] ?? null, 'b' => $answer[0][2] ?? null] : null,
        };

        // The answer key must mark itself correct - catches typos in the key.
        if (! Marker::mark($item, $sample)) {
            $e[] = "Step {$id}: the answer key does not mark as correct.";
        }

        if ($item['kind'] === 'choice' && (! is_array($item['options'] ?? null) || ! in_array($answer, $item['options'], true) || count($item['options']) < 2)) {
            $e[] = "Step {$id}: options must include the answer.";
        }

        if ($item['kind'] === 'build') {
            $tiles = $item['tiles'] ?? null;
            $want  = is_array($answer) ? $answer : [];
            sort($want);
            $have = is_array($tiles) ? $tiles : [];
            sort($have);

            if ($want === [] || $want !== $have) {
                $e[] = "Step {$id}: tiles must be exactly the answer pieces, shuffled.";
            } elseif ($tiles === $answer) {
                $e[] = "Step {$id}: tiles are already in the answer order.";
            }
        }

        return $e;
    }
}
