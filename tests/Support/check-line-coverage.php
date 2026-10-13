<?php

declare(strict_types=1);

if (!extension_loaded('simplexml')) {
    fwrite(STDERR, "The line coverage check needs the simplexml extension.\n");

    exit(1);
}

$report = simplexml_load_file(__DIR__.'/../../quality/coverage/coverage-xml/index.xml');
if ($report === false) {
    fwrite(STDERR, "Can not read the coverage report in quality/coverage/coverage-xml/.\n");

    exit(1);
}

$lines = $report->project->directory->totals->lines;
if ((int) $lines['executed'] !== (int) $lines['executable']) {
    fwrite(STDERR, "Tests run {$lines['executed']} of {$lines['executable']} lines in src/, see quality/coverage/.\n");

    exit(1);
}
