<?php

declare(strict_types=1);

/**
 * Streams a large synthetic enrolment CSV to disk (constant low memory).
 * Usage: php scripts/generate-big-csv.php [rows] [output]
 */

$rows = (int) ($argv[1] ?? 200000);
$out = $argv[2] ?? (dirname(__DIR__) . '/var/big.csv');

$dir = dirname($out);
if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}

$handle = fopen($out, 'wb');
if ($handle === false) {
    fwrite(STDERR, "cannot open {$out}\n");
    exit(1);
}

fwrite($handle, "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes\n");

// Every row is a distinct identity (unique email per row) and valid, so the whole
// file classifies as `create`. Dates are constant and valid to keep the check about
// volume, not edge cases.
for ($i = 1; $i <= $rows; $i++) {
    $email = "user{$i}@example.com";
    $course = sprintf('CS%03d', $i % 500);
    $role = ['student', 'teacher', 'assistant'][$i % 3];
    $status = ['active', 'suspended'][$i % 2];
    fwrite($handle, "{$email},First{$i},Last{$i},{$course},{$role},2026-03-11T09:00:00,2026-11-11T17:00:00,{$status},2026-02-11T08:00:00,\n");
}
fclose($handle);

echo "wrote {$rows} rows to {$out}\n";
