<?php
/**
 * This file is part of the Doctrine Spatial extension.
 *
 * PHP 8.4 | 8.5
 * Doctrine ORM ^3.6
 *
 * Copyright Alexandre Tranchant <alexandre.tranchant@gmail.com> 2017-2026
 * Copyright Longitude One 2020-2026
 * Copyright 2015 Derek J. Lambert
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *
 */

declare(strict_types=1);

/*
 * Validate the merged Clover XML report produced by the five PHPUnit suites.
 * The CI runs this check before uploading the report to Codecov. The same
 * script can check a local report and enforce an optional minimum percentage.
 *
 * Exit codes: 0 for a valid report that meets the minimum, 1 for coverage below
 * the minimum, and 2 for a missing, unreadable, or invalid report.
 */

// Read the report path and optional minimum line coverage from the CLI arguments.
// The default minimum of zero makes the check validate the report without imposing a threshold.
$coverageFile = $argv[1] ?? '.phpunit.cache/code-coverage/clover.xml';
$minimumLineCoverage = isset($argv[2]) ? (float) $argv[2] : 0.0;

// Check that the file exists, then parse the XML with DOM without allowing network access.
if (!is_file($coverageFile)) {
    fwrite(\STDERR, sprintf("Coverage report not found: %s\n", $coverageFile));

    exit(2);
}

$document = new DOMDocument();
if (!$document->load($coverageFile, LIBXML_NONET)) {
    fwrite(\STDERR, sprintf("Unable to read coverage report: %s\n", $coverageFile));

    exit(2);
}

// Use the aggregated project metrics so the percentage includes the entire merged report.
$metrics = (new DOMXPath($document))->query('/coverage/project/metrics')->item(0);

if (!$metrics instanceof DOMElement) {
    fwrite(\STDERR, "Coverage report does not contain project metrics.\n");

    exit(2);
}

// Require a positive executable statement count and a covered count within that total.
// Missing or inconsistent counters would make the resulting percentage meaningless.
$statements = filter_var($metrics->getAttribute('statements'), FILTER_VALIDATE_INT);
$coveredStatements = filter_var($metrics->getAttribute('coveredstatements'), FILTER_VALIDATE_INT);

if (false === $statements || $statements <= 0 || false === $coveredStatements || $coveredStatements < 0 || $coveredStatements > $statements) {
    fwrite(\STDERR, "Coverage report contains invalid or empty statement metrics.\n");

    exit(2);
}

// Print the coverage summary and compare the unrounded percentage with the requested minimum.
$lineCoverage = 100 * $coveredStatements / $statements;

printf("Line coverage: %.2f%% (minimum: %.2f%%)\n", $lineCoverage, $minimumLineCoverage);

if ($lineCoverage < $minimumLineCoverage) {
    fwrite(\STDERR, "Line coverage is below the required minimum.\n");

    exit(1);
}
