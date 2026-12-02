<?php

/**
 * Demo of laboratory work 8: the type table after the initialization, after scanning sample.php and after scanning
 * the real Bookshelf backend (app/Models and app/Enums).
 *   php docs/lab8/demo.php            text
 *   php docs/lab8/demo.php json       the same as JSON
 */

declare(strict_types=1);

use Lab8\Scanner;
use Lab8\TypeTable;

require __DIR__ . '/src/bootstrap.php';

$flat = fn (mixed $v): string => is_bool($v) ? ($v ? 'yes' : 'no') : (is_array($v) ? (implode(',', $v) ?: '-') : (string) ($v ?? '-'));

/** One record as a row: id, name, kind, size, declarable, parent, interfaces, members, scope. */
function row(TypeTable $t, array $r): array
{
    $names = fn (array $ids): array => array_map(fn (int $id) => $t->read($id, 'name'), $ids);
    return ['id' => $r['id'], 'name' => $r['name'], 'kind' => $r['kind'], 'size' => $r['size'], 'declarable' => $r['declarable'],
        'parent' => $r['parent'] === null ? null : $t->read($r['parent'], 'name'),
        'interfaces' => $names($r['interfaces']), 'members' => $names($r['members']), 'scope' => $r['scope'],
        'nullable' => $r['nullable'], 'defined' => $r['defined']];
}

$result = [];

// 1. the table after the initialization
$t = new TypeTable();
$result['init'] = ['count' => $t->count(), 'rows' => array_map(fn (array $r) => row($t, $r), $t->all()), 'stats' => $t->stats()];

// 2. the table after scanning sample.php
$t = new TypeTable();
$s = new Scanner($t);
$s->scan(file_get_contents(__DIR__ . '/sample.php'));
$result['sample'] = [
    'count' => $t->count(),
    'rows' => array_map(fn (array $r) => row($t, $r), array_values(array_filter($t->all(), fn (array $r) => !$r['builtin']))),
    'log' => $s->log, 'exits' => $s->exits, 'errors' => $s->errors, 'constructs' => $s->constructs, 'stats' => $t->stats(),
];
$id = fn (string $n): int => $t->find($n) ?? throw new RuntimeException("no $n");
$D = 'App\\Demo\\';
$t->resetCounters();
$ops = [];
$ops[] = ['search', "find('app\\demo\\CIRCLE')", $t->find('app\\demo\\CIRCLE')];
$ops[] = ['search', "find('INT')", $t->find('INT')];
$ops[] = ['search', "find('integer')", $flat($t->find('integer')) . ' (not a type of a declaration)'];
$ops[] = ['read', "read({$id($D . 'Circle')}, 'parent')", $t->read($id($D . 'Circle'), 'parent') . ' (' . $t->read($t->read($id($D . 'Circle'), 'parent'), 'name') . ')'];
$ops[] = ['write', "write(Circle, 'ident', 5)", (function () use ($t, $id, $D) { $t->write($id($D . 'Circle'), 'ident', 5); return 'ident = ' . $t->read($id($D . 'Circle'), 'ident'); })()];
$ops[] = ['accepts', 'int to float', $flat($t->accepts($id('float'), $id('int')))];
$ops[] = ['accepts', 'null to ?string', $flat($t->accepts($id('?string'), $id('null')))];
$ops[] = ['accepts', 'Circle to Shape', $flat($t->accepts($id($D . 'Shape'), $id($D . 'Circle')))];
$ops[] = ['accepts', 'Shape to Circle', $flat($t->accepts($id($D . 'Circle'), $id($D . 'Shape')))];
$ops[] = ['accepts', 'string to int (strict / not strict)', $flat($t->accepts($id('int'), $id('string'))) . ' / ' . $flat($t->accepts($id('int'), $id('string'), false))];
$ops[] = ['accepts', 'everything to mixed (Circle)', $flat($t->accepts($id('mixed'), $id($D . 'Circle')))];
$ops[] = ['accepts', 'never to Circle', $flat($t->accepts($id($D . 'Circle'), $id('never')))];
$before = $t->count();
$status = $id($D . 'Status');
$t->delete($id('?' . $D . 'Status'));
$ops[] = ['delete', 'delete(?Status)', "records $before -> {$t->count()}, find('?App\\Demo\\Status') = " . $flat($t->find('?' . $D . 'Status'))];

// 3. the real backend
$base = realpath(__DIR__ . '/../../backend/app');
$bt = new TypeTable();
$files = array_merge(glob("$base/Enums/*.php"), glob("$base/Models/*.php"), glob("$base/Models/Concerns/*.php"));
$errors = [];
foreach ($files as $file) {
    $sc = new Scanner($bt, true);
    $sc->scan(file_get_contents($file));
    $errors = array_merge($errors, array_map(fn (string $e) => basename($file) . ': ' . $e, $sc->errors));
}
$user = array_values(array_filter($bt->all(), fn (array $r) => !$r['builtin'] && $r['defined'] && !$r['members']));
$external = array_values(array_filter($bt->all(), fn (array $r) => !$r['defined']));
$kinds = array_count_values(array_column($user, 'kind'));
ksort($kinds);
$result['backend'] = [
    'files' => count($files), 'defined' => count($user), 'kinds' => $kinds,
    'rows' => array_map(fn (array $r) => row($bt, $r), $user),
    'external' => array_map(fn (array $r) => $r['name'], $external),
    'composite' => array_map(fn (array $r) => $r['name'], array_values(array_filter($bt->all(), fn (array $r) => $r['members']))),
    'errors' => $errors, 'stats' => $bt->stats(),
];

$re = $bt->reorganize();
$ops[] = ['reorganize', 'reorganize() of the backend table', "{$re['before']['records']} records, buckets {$re['before']['buckets']} -> {$re['after']['buckets']}, longest chain {$re['before']['longest']} -> {$re['after']['longest']}, average probes {$re['before']['avg_probes']} -> {$re['after']['avg_probes']}"];
$result['operations'] = $ops;

if (($argv[1] ?? '') === 'json') {
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    exit;
}

$print = function (array $rows) use ($flat): void {
    printf("%3s  %-34s %-12s %-5s %-4s %-24s %s\n", 'id', 'name', 'kind', 'size', 'decl', 'parent', 'interfaces / members');
    foreach ($rows as $r) {
        printf("%3d  %-34s %-12s %-5s %-4s %-24s %s\n", $r['id'], $r['name'], $r['kind'], $flat($r['size']), $flat($r['declarable']),
            $flat($r['parent']), $flat($r['members'] ?: $r['interfaces']));
    }
};
echo "== 1. The type table after the initialization ({$result['init']['count']} records) ==\n";
$print($result['init']['rows']);
$s1 = $result['init']['stats'];
echo "chains: {$s1['buckets']} buckets, longest {$s1['longest']}, empty {$s1['empty']}, average probes {$s1['avg_probes']}\n";
echo "\n== 2. After scanning sample.php: the user part ({$result['sample']['count']} records in all) ==\n";
$print($result['sample']['rows']);
echo "\nlog of the translator:\n  " . implode("\n  ", $result['sample']['log']) . "\n";
echo "\nthe end of a block deleted:\n";
foreach ($result['sample']['exits'] as $exit) {
    echo "  {$exit['scope']}: " . implode(', ', $exit['removed']) . "\n";
}
echo "\nerrors: " . ($result['sample']['errors'] ? implode('; ', $result['sample']['errors']) : 'none') . "\n";
echo "type names written, by construct:\n";
foreach ($result['sample']['constructs'] as $name => $count) {
    printf("  %-20s %3d\n", $name, $count);
}
echo "\n== 3. Operations on that table ==\n";
foreach ($result['operations'] as [$kind, $call, $value]) {
    printf("  %-10s %-40s %s\n", $kind, $call, $value);
}
$b = $result['backend'];
echo "\n== 4. The real backend (app/Enums, app/Models): {$b['files']} files ==\n";
echo "user types: {$b['defined']} (" . implode(', ', array_map(fn ($k, $n) => "$n $k", array_keys($b['kinds']), $b['kinds'])) . ")\n";
$print($b['rows']);
echo 'composite types found: ' . count($b['composite']) . ($b['composite'] ? ' (' . implode(', ', array_slice($b['composite'], 0, 12)) . ')' : '') . "\n";
echo 'types declared in other files (external stubs): ' . count($b['external']) . "\n  " . implode("\n  ", array_slice($b['external'], 0, 12)) . "\n";
echo 'errors: ' . ($b['errors'] ? implode('; ', $b['errors']) : 'none') . "\n";
