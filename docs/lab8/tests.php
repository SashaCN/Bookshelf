<?php

/**
 * Tests of laboratory work 8 (the type table of a PHP translator). A tiny runner, no PHPUnit.
 *   php docs/lab8/tests.php          prints one line per check and a summary (exit code 1 if something failed)
 *   php docs/lab8/tests.php json     prints all checks as JSON (used by the report)
 */

declare(strict_types=1);

use Lab8\ChainedNames;
use Lab8\Hash;
use Lab8\LinearList;
use Lab8\OpenTable;
use Lab8\Scanner;
use Lab8\SortedList;
use Lab8\TypeTable;

require __DIR__ . '/src/bootstrap.php';

/** @var array[] every check: group, case, expected, actual, ok */
$checks = [];
$group = '';

function group(string $name): void
{
    global $group;
    $group = $name;
}

function show(mixed $v): string
{
    return is_string($v) ? "'$v'" : (is_array($v) ? json_encode($v, JSON_UNESCAPED_SLASHES) : var_export($v, true));
}

/** One check: the expected result against the actual one. */
function eq(string $case, mixed $expected, mixed $actual): void
{
    global $checks, $group;
    $checks[] = ['group' => $group, 'case' => $case, 'expected' => show($expected), 'actual' => show($actual), 'ok' => $expected === $actual];
}

/** A check that the call throws an exception of the class whose message contains the text. */
function throws(string $case, callable $fn, string $text = '', string $class = LogicException::class): void
{
    try {
        $fn();
        eq($case, "$class: $text", 'no exception');
    } catch (Throwable $e) {
        $ok = $e instanceof $class && str_contains($e->getMessage(), $text);
        eq($case, "$class: $text", $ok ? "$class: $text" : get_class($e) . ': ' . $e->getMessage());
    }
}

/** Names of the types in a list of ids. */
function names(TypeTable $t, array $ids): array
{
    return array_map(fn (int $id) => $t->read($id, 'name'), $ids);
}

/** Scans a fragment and returns [table, scanner]. */
function scan(string $code, bool $external = false): array
{
    $t = new TypeTable();
    $s = new Scanner($t, $external);
    $s->scan($code);
    return [$t, $s];
}

function isPrime(int $n): bool
{
    for ($d = 2; $d * $d <= $n; $d++) {
        if ($n % $d === 0) {
            return false;
        }
    }
    return $n > 1;
}

// ------------------------------------------------------------------------------------------ initialization
group('Initialization');
$t = new TypeTable();
$builtin = array_filter($t->all(), fn (array $r) => $r['builtin']);
eq('the static part: 18 types of the language and 23 predefined classes', [41, 41], [count($builtin), $t->count()]);
$language = ['int', 'float', 'string', 'bool', 'true', 'false', 'null', 'array', 'object', 'callable', 'iterable', 'mixed', 'void', 'never', 'self', 'static', 'parent', 'resource'];
eq('all 18 built-in types of PHP 8.4 are found', $language, array_values(array_filter($language, fn (string $n) => $t->find($n) !== null)));
eq('kinds of int, array, null, mixed, self, resource', ['scalar', 'compound', 'special', 'special', 'relative', 'runtime'],
    array_map(fn (string $n) => $t->read($t->find($n), 'kind'), ['int', 'array', 'null', 'mixed', 'self', 'resource']));
eq('size of int is 8 bytes, bool 1, null 0, string depends on the value', [8, 1, 0, null],
    array_map(fn (string $n) => $t->read($t->find($n), 'size'), ['int', 'bool', 'null', 'string']));
eq('resource cannot be written in a declaration, int can', [false, true], [$t->read($t->find('resource'), 'declarable'), $t->read($t->find('int'), 'declarable')]);
eq('built-in records are marked as the static part', true, $t->read($t->find('int'), 'builtin') && $t->read($t->find('Exception'), 'builtin'));
eq('null and mixed accept null, int does not', [true, true, false],
    array_map(fn (string $n) => $t->read($t->find($n), 'nullable'), ['null', 'mixed', 'int']));
eq('the ids go from 0 in the order of initialization: int = 0, float = 1', [0, 1], [$t->find('int'), $t->find('float')]);
eq('Exception implements Throwable, which extends Stringable', [true, true],
    [$t->isSubclass($t->find('Exception'), $t->find('Throwable')), $t->isSubclass($t->find('Exception'), $t->find('Stringable'))]);
$ia = $t->find('InvalidArgumentException');
eq('InvalidArgumentException is a LogicException, which is an Exception', ['LogicException', 'Exception'],
    [$t->read($t->read($ia, 'parent'), 'name'), $t->read($t->read($t->read($ia, 'parent'), 'parent'), 'name')]);
eq('no user type exists after initialization', 0, count(array_filter($t->all(), fn (array $r) => !$r['builtin'])));

// ------------------------------------------------------------------------------------------ names and aliases
group('Names and aliases');
eq('search is case-insensitive: INT, Int, int give one record', true, $t->find('INT') === $t->find('Int') && $t->find('Int') === $t->find('int'));
eq('class names are case-insensitive too: exception', $t->find('Exception'), $t->find('exception'));
eq('a leading backslash is ignored: \\Exception', $t->find('Exception'), $t->find('\\Exception'));
eq('integer is not a type of a declaration', null, $t->find('integer'));
eq('double is not a type of a declaration', null, $t->find('double'));
eq('boolean is not a type of a declaration', null, $t->find('boolean'));
eq('gettype() returns "integer": it is the type int', 'int', $t->read($t->alias('integer', 'gettype'), 'name'));
eq('gettype() returns "double": it is the type float', 'float', $t->read($t->alias('double', 'gettype'), 'name'));
eq('gettype() returns "boolean": it is the type bool', 'bool', $t->read($t->alias('boolean', 'gettype'), 'name'));
eq('gettype() returns "NULL" (capital letters): it is the type null', 'null', $t->read($t->alias('NULL', 'gettype'), 'name'));
eq('gettype() returns "resource (closed)": it is resource', 'resource', $t->read($t->alias('resource (closed)', 'gettype'), 'name'));
eq('gettype() returns "unknown type": no type', null, $t->alias('unknown type', 'gettype'));
eq('the names of gettype() are case-sensitive: "Integer" is not known', null, $t->alias('Integer', 'gettype'));
eq('settype($v, "integer") means int', 'int', $t->read($t->alias('integer', 'settype'), 'name'));
eq('settype($v, "Double") means float', 'float', $t->read($t->alias('Double', 'settype'), 'name'));
eq('settype($v, "resource") is not allowed', null, $t->alias('resource', 'settype'));
eq('the cast (boolean) means bool', 'bool', $t->read($t->alias('boolean', 'cast'), 'name'));
eq('the cast (binary) means string', 'string', $t->read($t->alias('binary', 'cast'), 'name'));
eq('the cast (real) was removed in PHP 8', null, $t->alias('real', 'cast'));
eq('there is no cast to a class: (Exception)', null, $t->alias('Exception', 'cast'));

// ------------------------------------------------------------------------------------------ search
group('Search');
$t = new TypeTable();
eq('a name that is not in the table', null, $t->find('App\\Models\\Book'));
$t->resetCounters();
$t->find('int');
eq('one search counts one search and at least one probe', [1, true], [$t->searches(), $t->probes() >= 1]);
$ns = $t->add('App\\Models\\Book', 'class');
eq('a full name is found', $ns, $t->find('app\\models\\BOOK'));
eq('resolve: the name in the namespace goes first', $ns, $t->resolve('Book', 'App\\Models'));
eq('resolve: a built-in name is found in a namespace too', $t->find('int'), $t->resolve('int', 'App\\Models'));
eq('resolve: a leading backslash is the global name', $t->find('Exception'), $t->resolve('\\Exception', 'App\\Models'));
eq('resolve: a name that is not there', null, $t->resolve('Author', 'App\\Models'));
eq('resolve: a qualified name goes after the namespace: Models\\Book in App', $ns, $t->resolve('Models\\Book', 'App'));
eq('resolve: a qualified name is not searched in the global namespace', null, $t->resolve('Models\\Book', 'Other'));
eq('every record is in some chain: the count of the table equals the records of the chains', $t->count(), $t->stats()['records']);

// ------------------------------------------------------------------------------------------ add
group('Adding');
$t = new TypeTable();
$a = $t->add('App\\A', 'class');
$i = $t->add('App\\I', 'interface');
$tr = $t->add('App\\T', 'trait');
$e = $t->add('App\\E', 'enum');
eq('the new ids follow the last one: 41, 42, 43, 44', [41, 42, 43, 44], [$a, $i, $tr, $e]);
eq('kinds of the new types', ['class', 'interface', 'trait', 'enum'], array_map(fn (int $x) => $t->read($x, 'kind'), [$a, $i, $tr, $e]));
eq('a user type is not in the static part', false, $t->read($a, 'builtin'));
eq('a trait is not a type of a declaration', [true, false], [$t->read($a, 'declarable'), $t->read($tr, 'declarable')]);
throws('the same name twice: App\\A', fn () => $t->add('App\\A', 'class'), 'already declared');
throws('the same name in other letters: app\\a', fn () => $t->add('app\\a', 'interface'), 'already declared');
throws('a class named Int is not allowed', fn () => $t->add('Int', 'class'), 'reserved');
throws('a class App\\Mixed is not allowed (the name is reserved in a namespace too)', fn () => $t->add('App\\Mixed', 'class'), 'reserved');
throws('a class named self is not allowed', fn () => $t->add('self', 'class'), 'reserved');
$integer = $t->add('integer', 'class');
eq('a class named integer is allowed (it is only a name that gettype() returns)', 'class', $t->read($integer, 'kind'));
$b = $t->add('App\\B', 'class', $a, [$i]);
eq('a class with a parent and an interface', [$a, [$i]], [$t->read($b, 'parent'), $t->read($b, 'interfaces')]);
throws('a class cannot extend an interface', fn () => $t->add('App\\C', 'class', $i), 'cannot extend interface');
throws('a class cannot implement a class', fn () => $t->add('App\\C', 'class', null, [$a]), 'not an interface');
throws('an interface cannot have a parent class', fn () => $t->add('App\\J', 'interface', $a), 'cannot extend a class');
throws('an unknown kind', fn () => $t->add('App\\K', 'struct'), 'Unknown kind', InvalidArgumentException::class);
eq('a failed add does not leave a record', null, $t->find('App\\C'));
eq('the count: 41 + A, I, T, E, integer, B', 47, $t->count());
$stub = $t->reference('App\\Later');
eq('a type used before its declaration is a stub (defined = no)', [false, [$stub]], [$t->read($stub, 'defined'), $t->undefined()]);
$user = $t->add('App\\User', 'class', $stub);
eq('a class may extend a type that is declared later', $stub, $t->read($user, 'parent'));
$completed = $t->add('App\\Later', 'class');
eq('the declaration completes the stub: the id stays the same', [$stub, true, []], [$completed, $t->read($stub, 'defined'), $t->undefined()]);
throws('after that the second declaration is an error', fn () => $t->add('App\\Later', 'class'), 'already declared');
$x = $t->reference('App\\X');
throws('a cycle: X extends Y, Y extends X', function () use ($t, $x) {
    $y = $t->add('App\\Y', 'class', $x);
    $t->add('App\\X', 'class', $y);
}, 'own ancestor');
eq('reference() of a known name returns the same id', $a, $t->reference('app\\a'));
$f = $t->add('App\\F', 'class', null, [], '', ['final'], 7);
eq('the modifiers and the line are kept', [['final'], 7], [$t->read($f, 'modifiers'), $t->read($f, 'line')]);

// ------------------------------------------------------------------------------------------ read, write
group('Read and write of an attribute');
$t = new TypeTable();
$a = $t->add('App\\A', 'class');
eq('read the whole record: name and kind', ['App\\A', 'class'], [$t->read($a)['name'], $t->read($a)['kind']]);
eq('read one attribute', 'app\\a', $t->read($a, 'key'));
eq('an attribute that does not exist is null', null, $t->read($a, 'color'));
throws('a record that does not exist', fn () => $t->read(9999), 'No type', OutOfBoundsException::class);
$t->write($a, 'ident', 17);
eq('write the link to the identifier table', 17, $t->read($a, 'ident'));
$t->write($a, 'props', 3);
eq('write the number of properties', 3, $t->read($a, 'props'));
throws('the name cannot be written', fn () => $t->write($a, 'name', 'B'), 'cannot be written');
throws('the kind cannot be written', fn () => $t->write($a, 'kind', 'trait'), 'cannot be written');
throws('the static part is read-only: int', fn () => $t->write($t->find('int'), 'ident', 1), 'read-only');
throws('write to a record that does not exist', fn () => $t->write(9999, 'ident', 1), 'No type', OutOfBoundsException::class);

// ------------------------------------------------------------------------------------------ composite types
group('Composite types');
$t = new TypeTable();
$int = $t->find('int');
$string = $t->find('string');
$null = $t->find('null');
$A = $t->add('A', 'class');
$B = $t->add('B', 'class');
$I = $t->add('I', 'interface');
$J = $t->add('J', 'interface');
$q = $t->nullable($int);
eq('?int: the name, the kind and the members', ['?int', 'nullable', [$int, $null]], [$t->read($q, 'name'), $t->read($q, 'kind'), $t->read($q, 'members')]);
eq('the same ?int is not added twice', $q, $t->nullable($int));
eq('?int and int|null are the same record', $q, $t->union([$null, $int]));
eq('?int accepts null (the flag of the record)', true, $t->read($q, 'nullable'));
$u = $t->union([$string, $int]);
eq('int|string: the members are sorted, so the name does not depend on the order', ['int|string', $u], [$t->read($u, 'name'), $t->union([$int, $string])]);
eq('a union without null does not accept null', false, $t->read($u, 'nullable'));
$u3 = $t->union([$null, $int, $A]);
eq('a union of three with null: A|int|null (null is last)', ['A|int|null', 'union', true], [$t->read($u3, 'name'), $t->read($u3, 'kind'), $t->read($u3, 'nullable')]);
$and = $t->intersection([$J, $I]);
eq('I&J: the name, the kind and the members (sorted)', ['I&J', 'intersection', [$I, $J]], [$t->read($and, 'name'), $t->read($and, 'kind'), $t->read($and, 'members')]);
eq('J&I is the same record', $and, $t->intersection([$I, $J]));
$dnf = $t->union([$and, $null]);
eq('DNF: (I&J)|null', ['(I&J)|null', 'union', true], [$t->read($dnf, 'name'), $t->read($dnf, 'kind'), $t->read($dnf, 'nullable')]);
eq('the composite types are in the dynamic part and have no scope', [false, ''], [$t->read($q, 'builtin'), $t->read($q, 'scope')]);
throws('?null', fn () => $t->nullable($null), 'repeated');
throws('?mixed', fn () => $t->nullable($t->find('mixed')), 'mixed cannot be a part');
throws('?void', fn () => $t->nullable($t->find('void')), 'void cannot be a part');
throws('int|never', fn () => $t->union([$int, $t->find('never')]), 'never cannot be a part');
throws('int|resource', fn () => $t->union([$int, $t->find('resource')]), 'resource cannot be a part');
throws('int|int', fn () => $t->union([$int, $int]), 'repeated');
throws('one type in a union', fn () => $t->union([$int]), 'at least two');
throws('a nested union', fn () => $t->union([$u, $A]), 'cannot contain the union');
throws('bool|false is redundant', fn () => $t->union([$t->find('bool'), $t->find('false')]), 'redundant');
throws('true|false must be bool', fn () => $t->union([$t->find('true'), $t->find('false')]), 'must be written as bool');
throws('iterable|array is redundant', fn () => $t->union([$t->find('iterable'), $t->find('array')]), 'already contains');
throws('object|A is redundant', fn () => $t->union([$t->find('object'), $A]), 'already contains');
throws('a trait in a union', fn () => $t->union([$t->add('Tr', 'trait'), $int]), 'not a type');
throws('int&string: scalars cannot be intersected', fn () => $t->intersection([$int, $string]), 'cannot be a part of an intersection');
throws('I&I', fn () => $t->intersection([$I, $I]), 'repeated');
throws('one type in an intersection', fn () => $t->intersection([$I]), 'at least two');
eq('B|A has the sorted name A|B', 'A|B', $t->read($t->union([$B, $A]), 'name'));

// ------------------------------------------------------------------------------------------ compatibility
group('Compatibility of types');
$t = new TypeTable();
$f = fn (string $n) => $t->find($n);
$Shape = $t->add('Shape', 'interface');
$Base = $t->add('Base', 'class', null, [$Shape]);
$Circle = $t->add('Circle', 'class', $Base);
$Other = $t->add('Other', 'class');
$Color = $t->add('Color', 'enum', null, [$f('UnitEnum')]);
$Str = $t->add('Name', 'class', null, [$f('Stringable')]);
$Tr = $t->add('Tr', 'trait');
$cmp = [
    ['int to int', 'int', 'int', true], ['int to float (the only conversion in strict mode)', 'float', 'int', true],
    ['float to int is not allowed', 'int', 'float', false], ['string to int is not allowed in strict mode', 'int', 'string', false],
    ['bool to int is not allowed in strict mode', 'int', 'bool', false], ['true to bool', 'bool', 'true', true],
    ['false to bool', 'bool', 'false', true], ['bool to true is not allowed', 'true', 'bool', false],
    ['true to false is not allowed', 'false', 'true', false], ['array to iterable', 'iterable', 'array', true],
    ['iterable to array is not allowed', 'array', 'iterable', false], ['a class to object', 'object', 'Circle', true],
    ['an enum to object', 'object', 'Color', true], ['array to object is not allowed', 'object', 'array', false],
    ['a class to its parent', 'Base', 'Circle', true], ['a parent to its class is not allowed', 'Circle', 'Base', false],
    ['a class to the interface of its parent', 'Shape', 'Circle', true], ['a class to an unrelated class', 'Other', 'Circle', false],
    ['an enum to UnitEnum', 'UnitEnum', 'Color', true], ['an enum to BackedEnum is not allowed (it is not backed)', 'BackedEnum', 'Color', false],
    ['Generator to iterable (it is a Traversable)', 'iterable', 'Generator', true], ['a class to iterable is not allowed', 'iterable', 'Circle', false],
    ['Closure to callable', 'callable', 'Closure', true], ['string to callable is not decided by the type, so no', 'callable', 'string', false],
    ['an Exception to Throwable', 'Throwable', 'Exception', true], ['a TypeError to Exception is not allowed', 'Exception', 'TypeError', false],
    ['null to null', 'null', 'null', true], ['null to int is not allowed', 'int', 'null', false], ['null to a class is not allowed', 'Circle', 'null', false],
    ['never to int', 'int', 'never', true], ['never to a class', 'Circle', 'never', true], ['never to void', 'void', 'never', true],
    ['everything to mixed: int', 'mixed', 'int', true], ['everything to mixed: null', 'mixed', 'null', true], ['everything to mixed: a class', 'mixed', 'Circle', true],
    ['void to mixed is not allowed (void is not a value)', 'mixed', 'void', false], ['void to void', 'void', 'void', true], ['int to void is not allowed', 'void', 'int', false],
    ['mixed to int is not allowed', 'int', 'mixed', false], ['mixed to mixed', 'mixed', 'mixed', true],
    ['a resource does not go to int', 'int', 'resource', false], ['a resource to mixed', 'mixed', 'resource', true],
    ['a trait to the same trait (the same record)', 'Tr', 'Tr', true], ['a class to a trait is not allowed (a trait is not a type)', 'Tr', 'Circle', false],
];
foreach ($cmp as [$case, $to, $from, $expected]) {
    eq("$case ($from to $to)", $expected, $t->accepts($f($to), $f($from)));
}
$int = $f('int');
$null = $f('null');
$qInt = $t->nullable($int);
$qCircle = $t->nullable($Circle);
$intStr = $t->union([$int, $f('string')]);
$intFloat = $t->union([$int, $f('float')]);
$both = $t->intersection([$Base, $Shape]);
$dnf = $t->union([$both, $null]);
$ex = [
    ['null to ?int', $qInt, $null, true], ['int to ?int', $qInt, $int, true], ['string to ?int is not allowed', $qInt, $f('string'), false],
    ['?int to int is not allowed', $int, $qInt, false], ['?int to mixed', $f('mixed'), $qInt, true], ['?int to ?int', $qInt, $qInt, true],
    ['int to ?float (int becomes float)', $t->nullable($f('float')), $int, true], ['?Circle to ?Base', $t->nullable($Base), $qCircle, true],
    ['?Base to ?Circle is not allowed', $qCircle, $t->nullable($Base), false], ['int to int|string', $intStr, $int, true],
    ['bool to int|string is not allowed', $intStr, $f('bool'), false], ['int|string to int|string|null', $t->union([$int, $f('string'), $null]), $intStr, true],
    ['int|string to int is not allowed (every member must fit)', $int, $intStr, false], ['int|float to float (every member fits)', $f('float'), $intFloat, true],
    ['int|float to int is not allowed', $int, $intFloat, false], ['Circle to Base&Shape', $both, $Circle, true], ['Other to Base&Shape is not allowed', $both, $Other, false],
    ['Base&Shape to Shape (one member is enough)', $Shape, $both, true], ['Base&Shape to Other is not allowed', $Other, $both, false],
    ['null to (Base&Shape)|null', $dnf, $null, true], ['Circle to (Base&Shape)|null', $dnf, $Circle, true], ['Circle to Circle|Other', $t->union([$Circle, $Other]), $Circle, true],
    ['Circle|Other to Base is not allowed', $Base, $t->union([$Circle, $Other]), false],
];
foreach ($ex as [$case, $to, $from, $expected]) {
    eq($case, $expected, $t->accepts($to, $from));
}
eq('not strict: string to int is possible (the value decides)', true, $t->accepts($int, $f('string'), false));
eq('not strict: bool to string is possible', true, $t->accepts($f('string'), $f('bool'), false));
eq('not strict: array to string is not allowed', false, $t->accepts($f('string'), $f('array'), false));
eq('not strict: a class with __toString (Stringable) to string', true, $t->accepts($f('string'), $Str, false));
eq('strict: the same class to string is not allowed', false, $t->accepts($f('string'), $Str, true));
eq('not strict: null to int is still not allowed', false, $t->accepts($int, $null, false));
throws('self must be resolved first', fn () => $t->accepts($f('self'), $Circle), 'must be resolved');
eq('isSubclass: Circle is a Shape (through Base)', true, $t->isSubclass($Circle, $Shape));
eq('isSubclass: Shape is not a Circle', false, $t->isSubclass($Shape, $Circle));
eq('isSubclass: a type is its own subtype', true, $t->isSubclass($Circle, $Circle));

// ------------------------------------------------------------------------------------------ delete
group('Deleting');
$t = new TypeTable();
$a = $t->add('A', 'class');
$b = $t->add('B', 'class');
$c = $t->add('C', 'class', $b);
$qa = $t->nullable($a);
$ab = $t->union([$a, $b]);
$qint = $t->nullable($t->find('int'));
$count = $t->count();
$t->delete($a);
eq('delete A: A and the composite types ?A and A|B go, ?int stays', [null, false, false, true], [$t->find('A'), $t->has($qa), $t->has($ab), $t->has($qint)]);
eq('the ids of the other records do not change', [$b, $c, $qint], [$t->find('B'), $t->find('C'), $t->find('?int')]);
eq('the count after the delete is smaller by three', $count - 3, $t->count());
throws('B is the parent of C, so it stays', fn () => $t->delete($b), 'is used by');
eq('after the failed delete B is still there', $b, $t->find('B'));
$t->delete($c);
$t->delete($b);
eq('C first, then B: both are deleted', [null, null], [$t->find('B'), $t->find('C')]);
throws('a built-in type cannot be deleted: int', fn () => $t->delete($t->find('int')), 'built-in');
throws('a built-in class cannot be deleted: Exception', fn () => $t->delete($t->find('Exception')), 'built-in');
throws('delete a record that does not exist', fn () => $t->delete(9999), 'No type', OutOfBoundsException::class);
$new = $t->add('A', 'class');
eq('a name can be declared again after the delete; it gets a new id, not the old one', true, $new > $c);
$t = new TypeTable();
$g = $t->add('Global', 'class');
$l1 = $t->add('Local1', 'class', null, [], 'fn#1');
$l2 = $t->add('Local2', 'class', $l1, [], 'fn#1');
$other = $t->add('Other', 'class', null, [], 'fn#2');
$qLocal = $t->nullable($l1);
$removed = $t->deleteScope('fn#1');
eq('delete the scope fn#1: the local classes and ?Local1 go, the names are reported', ['Local1', 'Local2', '?Local1'], $removed);
eq('the other scope and the global type stay', [$g, $other], [$t->find('Global'), $t->find('Other')]);
eq('the deleted scope has no types', [null, null, false], [$t->find('Local1'), $t->find('Local2'), $t->has($qLocal)]);
eq('delete a scope that is empty', [], $t->deleteScope('fn#9'));
throws('the global scope is not deleted', fn () => $t->deleteScope(''), 'global scope');
$o2 = $t->add('Child', 'class', $other);
throws('a type outside the scope depends on a type of the scope: nothing is deleted', fn () => $t->deleteScope('fn#2'), 'is used by');
eq('after the refused delete both are still there', [$other, $o2], [$t->find('Other'), $t->find('Child')]);
eq('user types left: Global, Other, Child', 3, count(array_filter($t->all(), fn (array $r) => !$r['builtin'])));

// ------------------------------------------------------------------------------------------ reorganize
group('Reorganization');
$t = new TypeTable('pjw', 7);
$ids = [];
for ($k = 0; $k < 300; $k++) {
    $ids["App\\Models\\Type$k"] = $t->add("App\\Models\\Type$k", 'class');
}
$before = $t->stats();
$report = $t->reorganize();
$after = $t->stats();
eq('300 + 41 records: the count does not change', [341, 341], [$before['records'], $after['records']]);
eq('with 7 buckets the longest chain is long', true, $before['longest'] > 30);
eq('after the reorganization the number of buckets is prime and bigger', [true, true], [$after['buckets'] > 7, isPrime($after['buckets'])]);
eq('the longest chain is much shorter now', true, $after['longest'] * 4 < $before['longest']);
eq('the average probes of a search became smaller', true, $after['avg_probes'] < $before['avg_probes']);
$same = true;
foreach ($ids as $name => $id) {
    $same = $same && $t->find($name) === $id;
}
eq('every user type has the same id and is still found', true, $same);
eq('the static part is found too: int = 0', 0, $t->find('int'));
eq('the report has the statistics before and after', [7, $after['buckets']], [$report['before']['buckets'], $report['after']['buckets']]);
$t->reorganize(101, 'poly31');
eq('another hash function and 101 buckets: the ids are the same', [$ids['App\\Models\\Type7'], 101], [$t->find('App\\Models\\Type7'), $t->stats()['buckets']]);
$t->delete($ids['App\\Models\\Type5']);
$t->reorganize();
eq('after a delete and a reorganization: 340 records, the deleted one is not found', [340, null], [$t->count(), $t->find('App\\Models\\Type5')]);

// ------------------------------------------------------------------------------------------ scanner
group('Scanner: declarations');
[$t, $s] = scan(file_get_contents(__DIR__ . '/sample.php'));
$D = 'App\\Demo\\';
eq('sample.php: no errors', [], $s->errors);
eq('sample.php: the declared types in the order of the source', ["{$D}Status", "{$D}Shape", "{$D}Loggable", "{$D}Base", "{$D}Circle", "{$D}Cache", 'class@anonymous#1'], $s->declared);
eq('the enum with a backing type implements BackedEnum', [$t->find('BackedEnum')], $t->read($t->find("{$D}Status"), 'interfaces'));
eq('the interface Shape extends Countable (an import)', [$t->find('Countable')], $t->read($t->find("{$D}Shape"), 'interfaces'));
eq('Base implements Shape and Stringable and uses the trait Loggable', [["{$D}Shape", 'Stringable'], ["{$D}Loggable"]],
    [names($t, $t->read($t->find("{$D}Base"), 'interfaces')), names($t, $t->read($t->find("{$D}Base"), 'traits'))]);
eq('Circle extends Base', "{$D}Base", $t->read($t->read($t->find("{$D}Circle"), 'parent'), 'name'));
eq('Circle is a Shape and a Countable', [true, true], [$t->isSubclass($t->find("{$D}Circle"), $t->find("{$D}Shape")), $t->isSubclass($t->find("{$D}Circle"), $t->find('Countable'))]);
eq('the modifiers: Base is abstract, Circle is final', [['abstract'], ['final']], [$t->read($t->find("{$D}Base"), 'modifiers'), $t->read($t->find("{$D}Circle"), 'modifiers')]);
eq('the number of properties: Base 2, Circle 2 (promoted), Loggable 1', [2, 2, 1], array_map(fn (string $n) => $t->read($t->find($D . $n), 'props'), ['Base', 'Circle', 'Loggable']));
eq('Cache is used (?Cache in the constructor of Circle) before its declaration: it was a stub, now it is defined and has a smaller id than ?Cache',
    true, $t->read($t->find("{$D}Cache"), 'defined') && $t->find("{$D}Cache") < $t->find("?{$D}Cache"));
eq('the anonymous class was deleted when the function probe ended', [null, ['class@anonymous#1']], [$t->find('class@anonymous#1'), $s->exits[0]['removed']]);
eq('the import "DateTimeInterface as Moment": ?Moment is ?DateTimeInterface', 'DateTimeInterface', names($t, $t->read($t->find('?DateTimeInterface'), 'members'))[0]);
eq('no type is waiting for its declaration', [], $t->undefined());
group('Scanner: type expressions');
eq('?string (a property of a trait)', 'nullable', $t->read($t->find('?string'), 'kind'));
eq('int|string (a property)', 'union', $t->read($t->find('int|string'), 'kind'));
eq('(Shape&Countable)|null (DNF)', 'union', $t->read($t->find("({$D}Shape&Countable)|null"), 'kind'));
eq('Shape&Stringable (intersection)', 'intersection', $t->read($t->find("{$D}Shape&Stringable"), 'kind'));
eq('iterable|bool is stored as bool|iterable', 'union', $t->read($t->find('bool|iterable'), 'kind'));
eq('int|float is stored as float|int', 'union', $t->read($t->find('float|int'), 'kind'));
eq('self|Cache|null inside Circle: self is Circle, so the union is Cache|Circle|null', 'union', $t->read($t->find("{$D}Cache|{$D}Circle|null"), 'kind'));
eq('constructs counted by the scanner: parameters, returns, properties, casts, instanceof, catch', [12, 15, 6, 3, 2, 2],
    [$s->constructs['parameter'], $s->constructs['return'], $s->constructs['property'], $s->constructs['cast'], $s->constructs['instanceof'], $s->constructs['catch']]);
eq('settype($sum, "float") was read', 1, $s->constructs['settype']);
eq('the log has the namespace line first', 'line 5: namespace App\\Demo', $s->log[0]);

$checkErrors = function (string $case, string $code, array $expected, bool $external = false) {
    [, $sc] = scan('<?php ' . $code, $external);
    eq($case, $expected, $sc->errors);
};
$hint = ' (this is a name that gettype() returns, not a type of a declaration)';
group('Scanner: errors');
$checkErrors('an unknown type is reported at the end', 'function f(Decimal $d): void {}', ['type Decimal is used but never declared']);
$checkErrors('integer is not a type: the hint about gettype()', 'function f(integer $n): void {}', ["type integer is used but never declared$hint"]);
$checkErrors('double and boolean as types', 'function f(double $a, boolean $b) {}', ["type double is used but never declared$hint", "type boolean is used but never declared$hint"]);
$checkErrors('the same class twice', 'class A {} class a {}', ['line 1: Type a is already declared']);
$checkErrors('a class with a reserved name', 'class Mixed {}', ['line 1: The name Mixed is reserved for a built-in type']);
$checkErrors('a class extends an interface', 'interface I {} class A extends I {}', ['line 1: A class cannot extend interface I']);
$checkErrors('a class implements a class', 'class B {} class A implements B {}', ['line 1: B is a class, not an interface']);
$checkErrors('?int|string', 'function f(?int|string $x) {}', ['line 1: ?A|B is not allowed, write A|B|null']);
$checkErrors('A&B|C without parentheses', 'interface A {} interface B {} interface C {} function f(A&B|C $x) {}', ['line 1: an intersection inside a union needs parentheses']);
$checkErrors('int&string', 'function f(int&string $x) {}', ['line 1: int cannot be a part of an intersection']);
$checkErrors('mixed|null', 'function f(mixed|null $x) {}', ['line 1: mixed cannot be a part of a union']);
$checkErrors('void in a union', 'function f(): void|int {}', ['line 1: void cannot be a part of a union']);
$checkErrors('int|int', 'function f(int|int $x) {}', ['line 1: The type int is repeated in the union']);
$checkErrors('bool|false', 'function f(bool|false $x) {}', ['line 1: bool|false is redundant']);
$checkErrors('self outside a class', 'function f(self $x) {}', ['line 1: self is used outside a class or in a class without a parent']);
$checkErrors('parent in a class without a parent', 'class A { function f(): parent {} }', ['line 1: parent is used outside a class or in a class without a parent']);
$checkErrors('settype with a wrong name', '$x = 1; settype($x, "integr");', ["line 1: settype() does not know the type 'integr'"]);
$checkErrors('a trait in a union', 'trait T {} function f(T|int $x) {}', ['line 1: The trait T is not a type']);
$checkErrors('a cycle through a forward reference (B stays only mentioned)', 'class A extends B {} class B extends A {}', ['line 1: Type B would be its own ancestor', 'type B is used but never declared']);
$checkErrors('a good fragment has no errors', 'interface I {} class A implements I { public function f(?I $i, int|string $x): static { return $this; } }', []);
$checkErrors('external mode: an unknown parent is not an error', 'use Vendor\\Base; class A extends Base {}', [], true);

group('Scanner: constructs');
[$t, $s] = scan('<?php namespace N; use Other\\Thing as T2; use function strlen; class C extends \\Exception implements \\Countable { use \\Loggable; const int X = 1; public function count(): int { return (int) "5" + (float) 1 + (bool) 0; } }');
eq('the class N\\C is declared', true, $t->find('N\\C') !== null);
eq('the backslash name extends Exception (a built-in class)', 'Exception', $t->read($t->read($t->find('N\\C'), 'parent'), 'name'));
eq('a trait that is not declared: a stub, linked to the class', ['Loggable'], names($t, $t->read($t->find('N\\C'), 'traits')));
eq('a typed class constant (PHP 8.3) is counted', 1, $s->constructs['class constant']);
eq('three casts are counted', 3, $s->constructs['cast']);
eq('the undeclared types: Loggable', ['type Loggable is used but never declared'], $s->errors);
[$t, $s] = scan('<?php namespace N; use Other\\Thing as T2; function f(T2 $a, \\Other\\Thing $b, Sub\\Name $c) {}');
eq('an alias, a full name and a relative name become full names',
    ['Other\\Thing', 'N\\Sub\\Name'], names($t, $t->undefined()));
[$t, $s] = scan('<?php function f() { class Local {} if ($a instanceof Local) { new Local(); } try {} catch (\\RuntimeException | \\TypeError $e) {} } class After {}');
eq('a class declared in a function is deleted at its end; the global one stays', [null, true], [$t->find('Local'), $t->find('After') !== null]);
eq('instanceof, new and catch were counted', [1, 1, 2], [$s->constructs['instanceof'], $s->constructs['new'], $s->constructs['catch']]);
eq('the exit of the scope is logged', [['scope' => 'fn#1 f', 'removed' => ['Local']]], $s->exits);
[$t, $s] = scan('<?php enum Suit { case A; } enum Level: int { case One = 1; }');
eq('a pure enum implements UnitEnum, a backed one BackedEnum', [[$t->find('UnitEnum')], [$t->find('BackedEnum')]], [$t->read($t->find('Suit'), 'interfaces'), $t->read($t->find('Level'), 'interfaces')]);
[$t, $s] = scan('<?php class A { public function f() { return Foo::class; } } $x = A::class;');
eq('Foo::class is not a class declaration', ['A'], $s->declared);
[$t, $s] = scan('<?php function f(int $a, string ...$rest): void {} function g(array &$a, ?callable $c = null) {}');
eq('parameters with ... and & and a default value: the types used', ['int', 'string', 'void', 'array', 'callable'], $s->uses);
eq('...and the record ?callable exists', 'nullable', $t->read($t->find('?callable'), 'kind'));

// ------------------------------------------------------------------------------------------ other structures, hash
group('Other organizations');
$keys = ['m', 'c', 'x', 'a', 'e', 'z', 'k'];
foreach ([new LinearList(), new SortedList(), new OpenTable('pjw', 7), new ChainedNames('pjw', 7)] as $table) {
    foreach ($keys as $k) {
        $table->add($k);
    }
    $found = array_map(fn (string $k) => $table->find($k), [...$keys, 'q', 'b']);
    eq('the structure ' . (new ReflectionClass($table))->getShortName() . ' finds the 7 keys and not q, b', [true, true, true, true, true, true, true, false, false], $found);
}
$lin = new LinearList();
$sorted = new SortedList();
foreach ($keys as $k) {
    $lin->add($k);
    $sorted->add($k);
}
$lin->find('k');
$sorted->find('k');
eq('search of the last key: 7 probes in the linear list; at most 3 in the binary search of 7 keys', [7, true], [$lin->stats()['probes'], $sorted->stats()['probes'] <= 3]);
eq('the sorted list moves the tail at the adding in the middle (more moves than keys)', true, $sorted->stats()['moves'] > count($keys));
eq("sum('ab') = 97 + 98", 195, Hash::sum('ab'));
eq("poly31('ab') = 97 * 31 + 98", 3105, Hash::poly31('ab'));
eq("pjw('ab') = (97 << 4) + 98", 1650, Hash::pjw('ab'));
eq('sum gives the same value for the anagrams abc and cba, poly31 does not', [true, true], [Hash::sum('abc') === Hash::sum('cba'), Hash::poly31('abc') !== Hash::poly31('cba')]);
throws('an unknown hash function', fn () => Hash::bucket('md5', 'a', 7), 'Unknown hash', InvalidArgumentException::class);

// ---------------------------------------------------------------------------------------------------- result
$failed = array_filter($checks, fn (array $c) => !$c['ok']);
if (($argv[1] ?? '') === 'json') {
    echo json_encode(['total' => count($checks), 'failed' => count($failed), 'checks' => $checks], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    exit($failed ? 1 : 0);
}
foreach ($checks as $n => $c) {
    printf("%s %3d  %-28s %s\n", $c['ok'] ? 'ok  ' : 'FAIL', $n + 1, $c['group'], $c['case']);
    $c['ok'] || printf("          expected %s\n          actual   %s\n", $c['expected'], $c['actual']);
}
$byGroup = [];
foreach ($checks as $c) {
    $byGroup[$c['group']][] = $c['ok'];
}
echo "\n";
foreach ($byGroup as $name => $oks) {
    printf("%-30s %3d checks, %3d passed\n", $name, count($oks), count(array_filter($oks)));
}
printf("\nTotal: %d checks, %d passed, %d failed\n", count($checks), count($checks) - count($failed), count($failed));
exit($failed ? 1 : 0);
