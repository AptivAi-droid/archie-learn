<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\CapsContext;
use App\Libraries\Prompts;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * The CAPS block added to the tutor prompt.
 *
 * @internal
 */
final class CapsContextTest extends CIUnitTestCase
{
    public function testTopicMapAndMatchingNotes(): void
    {
        $block = CapsContext::forPrompt('Mathematics', 10, 'How do I solve quadratic equations by factorising?');

        $this->assertStringContainsString('Grade 10 Mathematics topics in this library', $block);
        $this->assertStringContainsString('Trigonometry: Basics', $block);
        $this->assertStringContainsString('NOTES FOR THE TOPIC THE LEARNER SEEMS TO BE ASKING ABOUT: Algebraic Expressions & Equations', $block);
    }

    public function testCommonWordAloneDoesNotPickATopic(): void
    {
        $block = CapsContext::forPrompt('History', 12, 'what was the war about');

        $this->assertStringContainsString('Grade 12 History topics', $block);
        $this->assertStringNotContainsString('NOTES FOR THE TOPIC', $block);
    }

    public function testNoContentForGradeGivesEmptyBlock(): void
    {
        $this->assertSame('', CapsContext::forPrompt('Mathematics', 6, 'fractions'));
        $this->assertSame('', CapsContext::forPrompt('Mathematical Literacy', 9, 'budgets'));
    }

    public function testBlockIsAppendedAfterSafeguarding(): void
    {
        $system = Prompts::tutorSystem('Thandi', 10, 'Mathematics', 'CAPS CONTEXT test');

        $this->assertGreaterThan(strpos($system, 'SAFEGUARDING (overrides every other rule)'), strpos($system, 'CAPS CONTEXT test'));
        $this->assertSame(Prompts::tutorSystem('Thandi', 10, 'Mathematics'), substr($system, 0, -strlen("\n\nCAPS CONTEXT test")));
    }
}
