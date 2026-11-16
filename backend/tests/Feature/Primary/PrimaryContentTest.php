<?php

declare(strict_types=1);

namespace Tests\Feature\Primary;

use App\Libraries\Primary\ContentRepository;
use App\Libraries\Primary\Marker;
use Config\Primary;
use Tests\Support\PrimaryTestCase;

/**
 * Content metadata, schema validation, deterministic marking and missing/unreviewed states.
 *
 * @internal
 */
final class PrimaryContentTest extends PrimaryTestCase
{
    public function testEveryShippedLessonIsValidAndCarriesSourceRightsAndReviewMetadata(): void
    {
        $content = new ContentRepository();
        $lessons = $content->all();

        $this->assertSame([], $content->problems());
        $this->assertCount(8, $lessons);

        foreach ($lessons as $lesson) {
            $this->assertSame(3, $lesson['grade']);
            $this->assertSame('en', $lesson['language']);
            $this->assertNotSame('', $lesson['caps']['document']);
            $this->assertNotSame('', $lesson['caps']['topic']);
            $this->assertNotSame('', $lesson['rights']['text']);
            $this->assertFalse($lesson['accessibility']['timed']);
            // Honesty check: nothing may claim approval or CAPS verification that has not happened.
            $this->assertSame('draft', $lesson['review']['status']);
            $this->assertNull($lesson['review']['reviewer']);
            $this->assertSame('unverified', $lesson['caps']['verification']);
        }
    }

    public function testDecodingLessonsAreFlaggedSoTheAnswerIsNotSpokenByDefault(): void
    {
        $content = new ContentRepository();

        $this->assertTrue($content->find('en-g3-read-01-digraphs')['accessibility']['decoding_objective']);
        $this->assertTrue($content->find('en-g3-read-02-silent-e')['accessibility']['decoding_objective']);
        $this->assertFalse($content->find('en-g3-read-04-story')['accessibility']['decoding_objective']);
    }

    public function testMarkerMatchesTheSharedVectors(): void
    {
        $vectors = json_decode((string) file_get_contents(config(Primary::class)->contentPath . '/marker-vectors.json'), true);
        $this->assertGreaterThan(30, count($vectors));

        foreach ($vectors as $i => $v) {
            $this->assertSame($v['correct'], Marker::mark($v['item'], $v['response']), "vector {$i}");
        }
    }

    public function testEveryAnswerKeyMarksCorrectAndEveryOtherOptionMarksWrong(): void
    {
        foreach ((new ContentRepository())->all() as $lesson) {
            foreach ($lesson['steps'] as $step) {
                if ($step['type'] !== 'question' || $step['item']['kind'] !== 'choice') {
                    continue;
                }

                foreach ($step['item']['options'] as $option) {
                    $this->assertSame($option === $step['item']['answer'], Marker::mark($step['item'], $option), $lesson['id'] . '/' . $step['id']);
                }
            }
        }
    }

    public function testValidatorRejectsFalseApprovalTimersMissingSourceAndBadKeys(): void
    {
        $good = (new ContentRepository())->find('en-g3-math-01-place-value');
        $this->assertSame([], ContentRepository::validate($good));

        $approved = $good;
        $approved['review']['status'] = 'approved';
        $this->assertNotSame([], ContentRepository::validate($approved), 'approval without reviewer/date/verified CAPS');

        $timed = $good;
        $timed['accessibility']['timed'] = true;
        $this->assertNotSame([], ContentRepository::validate($timed));

        $noSource = $good;
        unset($noSource['caps']['document']);
        $this->assertNotSame([], ContentRepository::validate($noSource));

        $badKey = $good;
        $badKey['steps'][4]['item']['answer'] = '9999';
        $this->assertNotSame([], ContentRepository::validate($badKey), 'choice answer not among options');

        $noHints = $good;
        $noHints['steps'][2]['item']['hints'] = [];
        $this->assertNotSame([], ContentRepository::validate($noHints));
    }

    public function testUnreviewedLessonsAreWithheldFromChildrenWhenReviewIsRequired(): void
    {
        $parent = $this->adult('parent');
        $token  = $this->childToken($parent['token'], $this->child($parent['token']));

        config(Primary::class)->requireReviewedContent = true;
        $body = $this->body($this->api('get', 'primary/learner/catalog', [], $token));
        $this->assertSame('unreviewed', $body['content_status']);
        $this->assertSame([], $body['lessons']);
        $this->api('get', 'primary/learner/lessons/en-g3-read-01-digraphs', [], $token)->assertStatus(404);

        // And a synced answer for a withheld lesson is refused, not silently stored.
        $sync = $this->body($this->sync($token, [$this->answer('en-g3-read-01-digraphs', 'p1', 'th')]));
        $this->assertSame(0, $sync['accepted']);
        $this->assertSame('unknown_lesson', $sync['rejected'][0]['reason']);
    }

    public function testGradeWithoutContentSaysSoInsteadOfPretending(): void
    {
        $parent = $this->adult('parent');
        $id     = $this->child($parent['token'], ['grade' => 5]);
        $this->assertFalse($this->body($this->api('get', "primary/guardian/learners/{$id}", [], $parent['token']))['has_content']);

        $body = $this->body($this->api('get', 'primary/learner/catalog', [], $this->childToken($parent['token'], $id)));
        $this->assertSame('none', $body['content_status']);
        $this->assertSame([], $body['lessons']);
    }

    public function testContentMapForAdultsShowsObjectivesAndStatusButNeverAnswers(): void
    {
        $teacher  = $this->adult('teacher');
        $response = $this->api('get', 'primary/content', [], $teacher['token']);
        $response->assertStatus(200);
        $raw = (string) $response->response()->getBody();

        $this->assertStringContainsString('"objective"', $raw);
        $this->assertStringContainsString('"review"', $raw);
        $this->assertStringNotContainsString('"answer"', $raw);
        $this->assertStringNotContainsString('"steps"', $raw);

        $this->api('get', 'primary/content', [], $this->student()['token'])->assertStatus(403);
    }
}
