<?php
declare(strict_types=1);

// Discover the complete suite; a required integration must never pass via SKIP.
$mode = $argv[1] ?? 'all';
if(!in_array($mode, ['all','portable','native'], true)){throw new InvalidArgumentException('Use: php scripts/test.php [all|portable|native]');}
$root = dirname(__DIR__); $total = 0; $checks = 0; $failures = [];
$keepGoing = in_array('--keep-going', $argv, true);
$files = glob($root.'/tests/*Test.php'); sort($files);
foreach($files as $file){
    $name = basename($file);
    $native = str_starts_with($name, 'Native') || $name === 'CommandFlowTest.php';
    // The legacy CommandFlowTest asserts RyzeMP-only CommandMetadata/Commando.
    // NativeVanillaCommandFlowTest covers the VanillaMine native command API instead.
    if($name==='CommandFlowTest.php' && getenv('HCF_RUNTIME')==='vanillamine'){continue;}
    if(($mode === 'portable' && $native) || ($mode === 'native' && !$native)){continue;}
    $process = proc_open([getenv('HCF_PHP_BINARY') ?: PHP_BINARY, $file], [1=>['pipe','w'],2=>['redirect',1]], $pipes, $root);
    if(!is_resource($process)){throw new RuntimeException('Could not launch '.$name);}
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]); $status = proc_close($process);
    echo '=== '.$name.' ==='.PHP_EOL.$output;
    if($status !== 0 || str_contains($output, 'SKIP:')){fwrite(STDERR, 'FAILED or skipped: '.$name.PHP_EOL);if(!$keepGoing){exit(1);}$failures[]=$name;continue;}
    ++$total; $checks += substr_count($output, 'OK:');
}
if($failures !== []){fwrite(STDERR, 'HCF_SUITE_FAILED mode='.$mode.' files='.implode(',', $failures).PHP_EOL);exit(1);}
if($total === 0){throw new RuntimeException('No tests selected');}
echo 'HCF_SUITE_OK mode='.$mode.' scripts='.$total.' checks='.$checks.' skipped=0'.PHP_EOL;
