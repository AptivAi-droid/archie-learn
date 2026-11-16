<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Archie Learn Primary (Grades 1-7; Grade 3 pilot) settings. Values come from `.env`.
 */
class Primary extends BaseConfig
{
    /** Version of the guardian consent notice in content/primary/consent-notice.en.json. */
    public string $consentVersion = '2026-11-draft1';

    /** Folder holding the versioned lesson files. */
    public string $contentPath = ROOTPATH . 'content/primary';

    /** Grades a profile may be created for. Only grades with lesson files have content. */
    public int $minGrade = 1;
    public int $maxGrade = 7;

    /** Child profiles per guardian account. */
    public int $maxLearnersPerGuardian = 6;

    /** Lifetime of a child's device session in days. */
    public int $learnerSessionDays = 30;

    /** Events accepted in one sync request. */
    public int $maxSyncEvents = 200;

    /** Sync requests per child per clock hour (server-side quota). */
    public int $syncRequestsPerHour = 120;

    /**
     * When true, children only receive lessons whose review status is "approved".
     * Must be true before any real pilot; false only for the synthetic local demo.
     */
    public bool $requireReviewedContent = true;

    /**
     * Generative AI help for children. There is NO AI provider wired in for primary learners.
     * Setting this to true does not enable anything: the help service fails closed to the
     * prewritten hints (see App\Libraries\Primary\HelpService).
     */
    public bool $aiHelpEnabled = false;

    /** First-try share below which a completed lesson is offered again. HYPOTHESIS, untested. */
    public float $morePracticeBelow = 0.6;

    /** Minimum first-try answers before that rule applies. */
    public int $morePracticeMinAnswers = 3;

    /**
     * Loads settings from the environment.
     */
    public function __construct()
    {
        parent::__construct();

        $this->consentVersion         = (string) env('PRIMARY_CONSENT_VERSION', $this->consentVersion);
        $this->learnerSessionDays     = max(1, (int) env('PRIMARY_LEARNER_SESSION_DAYS', $this->learnerSessionDays));
        $this->requireReviewedContent = filter_var(env('PRIMARY_REQUIRE_REVIEWED_CONTENT', $this->requireReviewedContent), FILTER_VALIDATE_BOOLEAN);
        $this->aiHelpEnabled          = filter_var(env('PRIMARY_AI_HELP_ENABLED', $this->aiHelpEnabled), FILTER_VALIDATE_BOOLEAN);
        $path                         = (string) env('PRIMARY_CONTENT_PATH', '');

        if ($path !== '') {
            $this->contentPath = rtrim($path, '/');
        }
    }
}
