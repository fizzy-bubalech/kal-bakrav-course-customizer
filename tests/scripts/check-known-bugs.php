#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Validate the `known-bug` run without masking it with `|| true` or `tail`.
 *
 * Every failing known-bug test must be listed here with its owning ticket, and
 * every listed test must still fail. A test that starts passing means the group
 * annotation is stale and must be removed in the fixing ticket, not silently
 * ignored.
 */

$expectedFailures = [
    'ASTCC\\Tests\\StaticAnalysis\\SourcePolicyTest::test_redirect_option_disables_autoload' => 'ASTCC-SEC-007',
    'ASTCC\\Tests\\StaticAnalysis\\SourcePolicyTest::test_delete_exercise_checks_dependent_results' => 'ASTCC-BUG-013',
];

$junitPath = $argv[1] ?? '';
if ($junitPath === '' || !is_file($junitPath)) {
    fwrite(STDERR, "[known-bug] JUnit report is missing: {$junitPath}\n");
    exit(1);
}

$document = new DOMDocument();
if (!$document->load($junitPath)) {
    fwrite(STDERR, "[known-bug] Could not parse JUnit report: {$junitPath}\n");
    exit(1);
}

$xpath = new DOMXPath($document);
$actualFailures = [];
$unexpectedPasses = [];
$skipped = [];

foreach ($xpath->query('//testcase') as $testCase) {
    if (!$testCase instanceof DOMElement) {
        continue;
    }

    $id = $testCase->getAttribute('class') . '::' . $testCase->getAttribute('name');
    $hasFailure = $xpath->query('./failure|./error', $testCase)->length > 0;
    $hasSkip = $xpath->query('./skipped', $testCase)->length > 0;

    if ($hasSkip) {
        $skipped[] = $id;
    } elseif ($hasFailure) {
        $actualFailures[$id] = true;
    } else {
        $unexpectedPasses[] = $id;
    }
}

$errors = [];
foreach (array_keys($actualFailures) as $id) {
    if (!isset($expectedFailures[$id])) {
        $errors[] = "Unexpected known-bug failure: {$id}";
    }
}
foreach ($expectedFailures as $id => $ticket) {
    if (!isset($actualFailures[$id])) {
        $errors[] = "Expected known-bug failure is not failing ({$ticket}): {$id}";
    }
}
foreach ($unexpectedPasses as $id) {
    $errors[] = "Known-bug test now passes; remove its group annotation: {$id}";
}
foreach ($skipped as $id) {
    $errors[] = "Known-bug test was skipped instead of executed: {$id}";
}

if ($errors !== []) {
    fwrite(STDERR, "[known-bug] Expected-failure contract failed:\n");
    foreach ($errors as $error) {
        fwrite(STDERR, " - {$error}\n");
    }
    exit(1);
}

fwrite(STDOUT, '[known-bug] ' . count($actualFailures) . " expected failures matched their tickets.\n");
