<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Primary\ContentRepository;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Checks every primary lesson file and prints its source and review status.
 */
class PrimaryContent extends BaseCommand
{
    protected $group       = 'Archie';
    protected $name        = 'primary:content';
    protected $description = 'Validates primary lesson files and lists their CAPS reference and review status.';
    protected $usage       = 'primary:content';

    /**
     * Runs the check. Exit code is non-zero when any file is invalid.
     *
     * @param array<int|string, string|null> $params CLI parameters (unused)
     */
    public function run(array $params): int
    {
        $content = new ContentRepository();
        $rows    = [];

        foreach ($content->all() as $l) {
            $rows[] = [$l['id'], 'v' . $l['version'], 'Gr ' . $l['grade'], $l['language'], $l['review']['status'], $l['caps']['verification']];
        }

        CLI::table($rows, ['Lesson', 'Version', 'Grade', 'Lang', 'Review', 'CAPS reference']);

        foreach ($content->problems() as $file => $errors) {
            CLI::error($file . ': ' . implode(' ', $errors));
        }

        return $content->problems() === [] ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
