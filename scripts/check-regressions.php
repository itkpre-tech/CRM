<?php
/** Run every offline suite in a separate PHP process; never report an unfinished suite as passed. */
declare(strict_types=1);

$suites = ['blade', 'admin', 'hr', 'call-center', 'marketing', 'assets', 'installments', 'complaints', 'selling', 'tools', 'employees'];
$requested = array_slice($argv, 1);
if ($requested && array_diff($requested, $suites)) {
    fwrite(STDERR, 'Usage: php scripts/check-regressions.php [admin hr call-center marketing assets installments complaints selling tools employees]' . PHP_EOL);
    exit(2);
}
if ($requested) {
    $suites = array_values(array_unique(array_merge(['blade'], $requested)));
}
$results = [];
foreach ($suites as $suite) {
    $path = __DIR__.DIRECTORY_SEPARATOR.'check-'.$suite.'-views.php';
    $command = escapeshellarg(PHP_BINARY).' '.escapeshellarg($path);
    if ($suite !== 'blade') { $command .= ' --skip-blade-lint'; }
    echo PHP_EOL.'=== '.$suite.' ==='.PHP_EOL;
    $start = microtime(true);
    $status = 1;
    passthru($command, $status);
    $results[$suite] = [$status, microtime(true) - $start];
    printf("=== %s: %s (exit %d; %.2fs) ===\n", $suite, $status === 0 ? 'PASS' : 'FAIL', $status, $results[$suite][1]);
}
$failed = 0;
echo PHP_EOL.'Regression summary'.PHP_EOL;
foreach ($results as $suite => [$status, $seconds]) {
    printf("%-15s %s (exit %d; %.2fs)\n", $suite, $status === 0 ? 'PASS' : 'FAIL', $status, $seconds);
    if ($status !== 0) { $failed++; }
}
printf("%d/%d suites passed. Offline checks only; live MySQL and external integrations are not tested.\n", count($results)-$failed, count($results));
exit($failed ? 1 : 0);
