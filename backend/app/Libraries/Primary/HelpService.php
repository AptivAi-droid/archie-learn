<?php

declare(strict_types=1);

namespace App\Libraries\Primary;

/**
 * Help for a child who is stuck. In the pilot this is ONLY the prewritten, educator-reviewable
 * hints stored in the lesson file. There is no generative AI path for primary learners.
 *
 * This class is the single seam where a future provider would be attached. Until a provider
 * has passed legal, privacy and safeguarding review and been implemented here, the
 * PRIMARY_AI_HELP_ENABLED flag changes nothing: the service fails closed to the prewritten
 * hint and never calls a model or sends child data anywhere.
 */
class HelpService
{
    /**
     * Where the hint came from. Always "prewritten" in the pilot.
     */
    public function source(): string
    {
        return 'prewritten';
    }

    /**
     * The next prewritten hint for an item, or null when there are no more.
     *
     * @param array<string, mixed> $item        Item definition from the lesson file
     * @param int                  $hintsOpened Hints the child has already opened
     */
    public function nextHint(array $item, int $hintsOpened): ?string
    {
        return $item['hints'][$hintsOpened] ?? null;
    }
}
