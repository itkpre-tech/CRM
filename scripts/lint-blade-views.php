<?php
/** Shared syntax check; invoked after the Laravel bootstrap. */
declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;

$compiler = new BladeCompiler(new Filesystem(), sys_get_temp_dir());
$temp = tempnam(sys_get_temp_dir(), 'crm-blade-');
if ($temp === false) {
    throw new RuntimeException('Cannot create temporary lint file.');
}
$count = 0;
try {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/resources/views', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (!str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }
        file_put_contents($temp, $compiler->compileString(file_get_contents($file->getPathname())));
        $output = [];
        exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($temp).' 2>&1', $output, $status);
        requireCondition($status === 0, $file->getPathname().': '.implode("\n", $output));
        $count++;
    }
} finally {
    unlink($temp);
}
echo "PASS: {$count} application Blade views compiled and linted\n";

