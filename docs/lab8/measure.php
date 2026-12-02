<?php

/**
 * Measurement for the choice of the organization of the type table: real type names from the PHP code of Bookshelf.
 *   php docs/lab8/measure.php          text
 *   php docs/lab8/measure.php json     JSON
 *
 * The Scanner reads every .php file of backend/app (A) and of backend/vendor without test folders (B). The declared
 * types fill the table; every use of a type name in a declaration is a search. The same searches are made in each
 * structure and the compared keys (probes) are counted.
 */

declare(strict_types=1);

use Lab8\ChainedNames;
use Lab8\LinearList;
use Lab8\NameTable;
use Lab8\OpenTable;
use Lab8\Scanner;
use Lab8\SortedList;
use Lab8\TypeTable;

require __DIR__ . '/src/bootstrap.php';
ini_set('memory_limit', '2G');

/** @return array{files:int,declared:string[],uses:string[]} */
function collect(string $dir, bool $skipTests): array
{
    $declared = [];
    $uses = [];
    $files = 0;
    $table = new TypeTable();
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    $paths = [];
    foreach ($it as $file) {
        $path = $file->getPathname();
        if (!str_ends_with($path, '.php') || ($skipTests && preg_match('~/(tests?|Tests?|fixtures?|Fixtures?|stubs?|Stubs?)/~', $path))) {
            continue;
        }
        $paths[] = $path;
    }
    sort($paths);
    foreach ($paths as $path) {
        $files++;
        $scanner = new Scanner($table, true);
        $scanner->scan((string) file_get_contents($path));
        array_push($declared, ...array_map('strtolower', $scanner->declared));
        array_push($uses, ...$scanner->uses);
        $files % 200 === 0 && $table->reorganize(); // the table grows: keep the chains short
    }
    return ['files' => $files, 'declared' => array_values(array_unique($declared)), 'uses' => $uses];
}

/** Fills the structure with the names, makes the searches, returns the numbers. */
function run(NameTable $table, array $names, array $searches, ?callable $afterFill = null): array
{
    $t0 = hrtime(true);
    foreach ($names as $name) {
        $table->add($name);
    }
    $fill = (hrtime(true) - $t0) / 1e6;
    $afterFill && $afterFill($table);
    $known = array_flip($names);
    $found = $missed = 0;
    $t0 = hrtime(true);
    foreach ($searches as $key) {
        $table->find($key) ? $found++ : $missed++;
    }
    $time = (hrtime(true) - $t0) / 1e6;
    $s = $table->stats();
    return ['searches' => count($searches), 'probes_per_search' => round($s['probes'] / max(1, $s['searches']), 2),
        'moves_per_add' => round($s['moves'] / max(1, count($names)), 2), 'fill_ms' => round($fill, 1), 'search_ms' => round($time, 1),
        'size' => $s['size'] ?? $s['buckets'] ?? null, 'found' => $found, 'missed' => $missed];
}

$builtin = array_map(fn (array $r) => $r['key'], (new TypeTable())->all());
$workloads = [];
foreach (['A: backend/app (the code of the project)' => [__DIR__ . '/../../backend/app', false],
    'B: backend/vendor (the libraries, no tests)' => [__DIR__ . '/../../backend/vendor', true]] as $title => [$dir, $skip]) {
    $data = collect((string) realpath($dir), $skip);
    $names = array_values(array_unique(array_merge($builtin, $data['declared'])));
    // every k-th use, so that the sample is the same for all structures (at most 20000 searches)
    $step = max(1, intdiv(count($data['uses']), 20000));
    $searches = [];
    for ($i = 0; $i < count($data['uses']); $i += $step) {
        $searches[] = $data['uses'][$i];
    }
    $linearSearches = array_slice($searches, 0, 1500);
    $rows = [];
    $rows['unordered list, linear search'] = run(new LinearList(), $names, $linearSearches);
    $rows['ordered array, binary search'] = run(new SortedList(), $names, $searches);
    $rows['open addressing (pjw), table doubles at load 0.5'] = run(new OpenTable('pjw', 61), $names, $searches);
    $rows['chains (pjw), 61 buckets, never reorganized'] = run(new ChainedNames('pjw', 61), $names, $searches);
    foreach (['sum', 'poly31', 'pjw'] as $hash) {
        $rows["chains ($hash), reorganized to a prime number of buckets"] = run(new ChainedNames($hash, 61), $names, $searches, fn (ChainedNames $c) => $c->reorganize());
    }
    $unique = array_unique($data['uses']);
    $known = array_flip($names);
    $workloads[$title] = ['files' => $data['files'], 'types' => count($names), 'user_types' => count($names) - count($builtin),
        'uses' => count($data['uses']), 'unique_used' => count($unique), 'used_not_declared' => count(array_diff_key(array_flip($unique), $known)),
        'searches' => count($searches), 'linear_searches' => count($linearSearches), 'rows' => $rows];
}

if (($argv[1] ?? '') === 'json') {
    echo json_encode($workloads, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
    exit;
}
foreach ($workloads as $title => $w) {
    echo "$title\n";
    echo "  {$w['files']} files, {$w['types']} types in the table ({$w['user_types']} declared + 41 built-in), {$w['uses']} uses of type names,\n";
    echo "  {$w['unique_used']} different names used, {$w['used_not_declared']} of them are not declared in the scanned code (external)\n";
    echo "  searches: {$w['searches']} (the linear list: the first {$w['linear_searches']})\n";
    printf("  %-58s %9s %9s %9s %9s %8s\n", 'organization', 'probes', 'moves/add', 'fill, ms', 'search ms', 'size');
    foreach ($w['rows'] as $name => $r) {
        printf("  %-58s %9s %9s %9s %9s %8s\n", $name, $r['probes_per_search'], $r['moves_per_add'], $r['fill_ms'], $r['search_ms'], $r['size'] ?? '-');
    }
    echo "\n";
}
