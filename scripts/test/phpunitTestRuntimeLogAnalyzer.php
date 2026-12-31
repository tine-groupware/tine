<?php

// usage:
// grep -e 'LogExtension.*End test:' ...../path/file | php __FILE__

$lastStartTime = null;
$lastTest = null;
while ($line = fgets(STDIN)) {
    if (preg_match('#End test: (.*) / Time: ([\d\.\-E]+)#', $line, $m)) {
        if (((float)$m[2]) > 5) {
            echo $m[1] . ': ' . $m[2] . PHP_EOL;
        }
    } else {
        echo 'bogus line: ' . $line . PHP_EOL;
    }
}

echo 'done' . PHP_EOL;