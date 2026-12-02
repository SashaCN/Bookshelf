<?php

declare(strict_types=1);

namespace Lab8;

/**
 * The type table of a PHP translator.
 *
 * Organization: a hash table with overflow chains (ChainTable). The key is the lower-case full name of the type,
 * because type names in PHP are case-insensitive. A record keeps its number (id) while it lives, so the other tables
 * (identifiers, constants, procedures) can point to it.
 *
 * The table has a static part (the built-in types of the language and a few predefined classes: builtin = true)
 * and a dynamic part (user classes, interfaces, traits, enums and the composite types ?T, A|B, A&B).
 *
 * Record: id, name, key, kind, size, declarable, builtin, parent, interfaces, traits, members, scope, ident,
 * defined, nullable, props, line, modifiers.
 */
final class TypeTable
{
    /** Built-in types: name, kind, size of the value in bytes (null = depends on the value), may be written in a declaration. */
    private const TYPES = [
        ['int', 'scalar', 8, true], ['float', 'scalar', 8, true], ['string', 'scalar', null, true], ['bool', 'scalar', 1, true],
        ['true', 'scalar', 1, true], ['false', 'scalar', 1, true], ['null', 'special', 0, true],
        ['array', 'compound', null, true], ['object', 'compound', null, true], ['callable', 'compound', null, true],
        ['iterable', 'compound', null, true], ['mixed', 'special', null, true], ['void', 'special', 0, true],
        ['never', 'special', 0, true], ['self', 'relative', null, true], ['static', 'relative', null, true],
        ['parent', 'relative', null, true], ['resource', 'runtime', null, false],
    ];

    /** Predefined classes and interfaces that every program may use: name, kind, parent, interfaces. */
    private const CLASSES = [
        ['Traversable', 'interface', null, []], ['Iterator', 'interface', null, ['Traversable']],
        ['IteratorAggregate', 'interface', null, ['Traversable']], ['ArrayAccess', 'interface', null, []],
        ['Countable', 'interface', null, []], ['Stringable', 'interface', null, []],
        ['JsonSerializable', 'interface', null, []], ['Throwable', 'interface', null, ['Stringable']],
        ['UnitEnum', 'interface', null, []], ['BackedEnum', 'interface', null, ['UnitEnum']],
        ['DateTimeInterface', 'interface', null, []],
        ['stdClass', 'class', null, []], ['Closure', 'class', null, []], ['Generator', 'class', null, ['Iterator']],
        ['Exception', 'class', null, ['Throwable']], ['Error', 'class', null, ['Throwable']],
        ['TypeError', 'class', 'Error', []], ['ValueError', 'class', 'Error', []],
        ['LogicException', 'class', 'Exception', []], ['InvalidArgumentException', 'class', 'LogicException', []],
        ['RuntimeException', 'class', 'Exception', []],
        ['DateTime', 'class', null, ['DateTimeInterface']], ['DateTimeImmutable', 'class', null, ['DateTimeInterface']],
    ];

    /** Names that cannot be used for a user class. */
    private const RESERVED = ['int', 'float', 'string', 'bool', 'true', 'false', 'null', 'array', 'object', 'callable',
        'iterable', 'mixed', 'void', 'never', 'self', 'static', 'parent'];

    /** What gettype() returns, and the other names that PHP accepts in settype() and in casts: not valid in declarations. */
    private const ALIASES = [
        'gettype' => ['boolean' => 'bool', 'integer' => 'int', 'double' => 'float', 'string' => 'string', 'array' => 'array',
            'object' => 'object', 'resource' => 'resource', 'resource (closed)' => 'resource', 'NULL' => 'null'],
        'settype' => ['int' => 'int', 'integer' => 'int', 'float' => 'float', 'double' => 'float', 'string' => 'string',
            'bool' => 'bool', 'boolean' => 'bool', 'array' => 'array', 'object' => 'object', 'null' => 'null'],
        'cast' => ['int' => 'int', 'integer' => 'int', 'float' => 'float', 'double' => 'float', 'string' => 'string',
            'binary' => 'string', 'bool' => 'bool', 'boolean' => 'bool', 'array' => 'array', 'object' => 'object'],
    ];

    private const WRITABLE = ['ident', 'line', 'props', 'traits', 'modifiers'];
    private const CLASS_LIKE = ['class', 'interface', 'enum'];

    private ChainTable $chain;
    /** @var array<string,array<int,bool>> the ids of the user types of each non-global scope (an index for deleteScope) */
    private array $byScope = [];

    public function __construct(string $hash = 'pjw', int $buckets = 61)
    {
        $this->chain = new ChainTable($hash, $buckets);
        foreach (self::TYPES as [$name, $kind, $size, $declarable]) {
            $this->insert($name, $name, $kind, $size, $declarable, true, null, [], [], '', true);
        }
        foreach (self::CLASSES as [$name, $kind, $parent, $interfaces]) {
            $this->insert($name, $name, $kind, null, true, true, $parent === null ? null : $this->find($parent),
                array_map(fn (string $i) => $this->find($i), $interfaces), [], '', true);
        }
    }

    // ---- search ------------------------------------------------------------------------------------------------

    /** Search by name (case-insensitive, a leading backslash is ignored). The id or null. */
    public function find(string $name): ?int
    {
        return $this->chain->find(strtolower(ltrim($name, '\\')));
    }

    /** The name of a type inside a namespace: the name of the namespace goes first, a leading backslash means the global name. */
    public function resolve(string $name, string $namespace = ''): ?int
    {
        if ($name !== '' && $name[0] === '\\') {
            return $this->find($name);
        }
        $id = $namespace === '' ? null : $this->find($namespace . '\\' . $name);
        return $id ?? (str_contains($name, '\\') ? null : $this->find($name));
    }

    /** The type of a name from gettype(), settype() or a cast, `$context` is 'gettype', 'settype' or 'cast'. Null when PHP has no such name. */
    public function alias(string $name, string $context): ?int
    {
        $canonical = self::ALIASES[$context][$context === 'gettype' ? $name : strtolower($name)] ?? null;
        return $canonical === null ? null : $this->find($canonical);
    }

    // ---- adding ------------------------------------------------------------------------------------------------

    /**
     * Adds a user type: kind is class, interface, trait or enum. A type that was only mentioned before (a stub made by
     * reference()) is completed, and its id stays the same.
     *
     * @param int[] $interfaces implemented interfaces (for an interface: the interfaces it extends)
     */
    public function add(string $name, string $kind, ?int $parent = null, array $interfaces = [], string $scope = '',
                        array $modifiers = [], ?int $line = null): int
    {
        in_array($kind, ['class', 'interface', 'trait', 'enum'], true) || throw new \InvalidArgumentException("Unknown kind $kind");
        $name = ltrim($name, '\\');
        $last = strtolower(substr(strrchr('\\' . $name, '\\'), 1));
        in_array($last, self::RESERVED, true) && throw new \LogicException("The name $name is reserved for a built-in type");
        $existing = $this->find($name);
        if ($existing !== null && $this->chain->read($existing, 'defined') !== false) {
            throw new \LogicException("Type $name is already declared");
        }
        if ($parent !== null) {
            $kind === 'class' || throw new \LogicException("A $kind cannot extend a class");
            $this->kindOf($parent) !== 'class' && $this->chain->read($parent, 'defined') !== false
                && throw new \LogicException("A class cannot extend {$this->kindOf($parent)} " . $this->read($parent, 'name'));
        }
        foreach ($interfaces as $i) {
            $this->kindOf($i) === 'interface' || $this->chain->read($i, 'defined') === false
                || throw new \LogicException("{$this->read($i, 'name')} is a {$this->kindOf($i)}, not an interface");
        }
        $id = $existing ?? $this->insert($name, $name, $kind, null, true, false, null, [], [], $scope, true);
        if ($this->reaches($parent, $id) || array_filter($interfaces, fn (int $i) => $this->reaches($i, $id))) {
            $existing === null && $this->chain->delete($id);
            throw new \LogicException("Type $name would be its own ancestor");
        }
        foreach (['kind' => $kind, 'parent' => $parent, 'interfaces' => $interfaces, 'scope' => $scope, 'defined' => true,
            'declarable' => $kind !== 'trait', 'modifiers' => $modifiers, 'line' => $line, 'size' => null] as $attr => $value) {
            $this->chain->write($id, $attr, $value);
        }
        $scope === '' || $this->byScope[$scope][$id] = true;
        return $id;
    }

    /** A class or an interface that is used before its declaration (or declared in another file): a stub that add() completes later. */
    public function reference(string $name): int
    {
        $existing = $this->find($name);
        if ($existing !== null) {
            return $existing;
        }
        return $this->insert(ltrim($name, '\\'), ltrim($name, '\\'), 'class', null, true, false, null, [], [], '', false);
    }

    /** ?T. T must be a single type that is not null, mixed or already nullable. */
    public function nullable(int $id): int
    {
        return $this->union([$id, $this->find('null')]);
    }

    /**
     * A union A|B|... (two or more members; the order does not matter, the same set gives the same record).
     * A member can be an intersection (the DNF types of PHP 8.2).
     *
     * @param int[] $ids
     */
    public function union(array $ids): int
    {
        count($ids) >= 2 || throw new \LogicException('A union needs at least two types');
        $keys = [];
        foreach ($ids as $id) {
            $r = $this->rec($id);
            in_array($r['kind'], ['union', 'nullable'], true) && throw new \LogicException("The union cannot contain the union {$r['name']}");
            in_array($r['key'], ['void', 'never', 'mixed', 'resource'], true) && throw new \LogicException("{$r['name']} cannot be a part of a union");
            $r['kind'] === 'trait' && throw new \LogicException("The trait {$r['name']} is not a type");
            isset($keys[$r['key']]) && throw new \LogicException("The type {$r['name']} is repeated in the union");
            $keys[$r['key']] = $id;
        }
        $has = fn (string $k) => isset($keys[$k]);
        ($has('bool') && ($has('false') || $has('true'))) && throw new \LogicException('bool|false is redundant');
        ($has('true') && $has('false')) && throw new \LogicException('true|false must be written as bool');
        ($has('iterable') && ($has('array') || $has('traversable'))) && throw new \LogicException('iterable already contains array and Traversable');
        if ($has('object') && array_filter($ids, fn (int $i) => in_array($this->kindOf($i), self::CLASS_LIKE, true))) {
            throw new \LogicException('object already contains every class type');
        }
        ksort($keys);
        $members = array_values($keys);
        $nullable = $has('null');
        $others = array_values(array_filter($members, fn (int $i) => $this->rec($i)['key'] !== 'null'));
        if ($nullable && count($others) === 1 && $this->kindOf($others[0]) !== 'intersection') {
            $key = '?' . $this->rec($others[0])['key'];
            return $this->find($key) ?? $this->composite($key, '?' . $this->rec($others[0])['name'], 'nullable', $members);
        }
        // members in the sorted order of their keys, null at the end (as PHP prints A|B|null)
        $members = array_merge($others, $nullable ? [$keys['null']] : []);
        $key = implode('|', array_map(fn (int $i) => $this->shown($i, 'key'), $members));
        return $this->find($key) ?? $this->composite($key, implode('|', array_map(fn (int $i) => $this->shown($i, 'name'), $members)), 'union', $members);
    }

    /**
     * An intersection A&B (two or more classes or interfaces).
     *
     * @param int[] $ids
     */
    public function intersection(array $ids): int
    {
        count($ids) >= 2 || throw new \LogicException('An intersection needs at least two types');
        $keys = [];
        foreach ($ids as $id) {
            $r = $this->rec($id);
            in_array($r['kind'], ['class', 'interface'], true) || throw new \LogicException("{$r['name']} cannot be a part of an intersection");
            isset($keys[$r['key']]) && throw new \LogicException("The type {$r['name']} is repeated in the intersection");
            $keys[$r['key']] = $id;
        }
        ksort($keys);
        $members = array_values($keys);
        $key = implode('&', array_keys($keys));
        return $this->find($key) ?? $this->composite($key, implode('&', array_map(fn (int $i) => $this->rec($i)['name'], $members)), 'intersection', $members);
    }

    // ---- reading and writing attributes ------------------------------------------------------------------------

    public function has(int $id): bool
    {
        return $this->chain->has($id);
    }

    /** The whole record, or one attribute. */
    public function read(int $id, ?string $attr = null): mixed
    {
        return $this->has($id) ? $this->chain->read($id, $attr) : throw new \OutOfBoundsException("No type $id");
    }

    /** Only some attributes can be written, and never in the static part: it is filled before the translation and does not change. */
    public function write(int $id, string $attr, mixed $value): void
    {
        $this->rec($id)['builtin'] && throw new \LogicException('The static part of the table is read-only');
        in_array($attr, self::WRITABLE, true) || throw new \LogicException("The attribute $attr cannot be written");
        $this->chain->write($id, $attr, $value);
    }

    // ---- deleting ----------------------------------------------------------------------------------------------

    /** Deletes a user type and the composite types that use it. The static part and a type that is a parent of a live type stay. */
    public function delete(int $id): void
    {
        $this->deleteSet([$id]);
    }

    /**
     * Deletes all user types of a block (for example a class declared inside a function when the function ends).
     * Nothing is deleted if a type outside the block depends on one of them.
     *
     * @return string[] names of the deleted types
     */
    public function deleteScope(string $scope): array
    {
        $scope !== '' || throw new \LogicException('The global scope is not deleted');
        return $this->deleteSet(array_keys($this->byScope[$scope] ?? []));
    }

    // ---- reorganization ----------------------------------------------------------------------------------------

    /** Rebuilds the chains for the current number of records (a prime number of buckets, the load is at most 1). The ids stay the same. */
    public function reorganize(?int $buckets = null, ?string $hash = null): array
    {
        $before = $this->chain->stats();
        // by default one bucket for each record (a load of 1 or less), but not fewer than 61
        $this->chain->reorganize($buckets ?? ChainTable::nextPrime(max(61, $this->count())), $hash);
        return ['before' => $before, 'after' => $this->chain->stats()];
    }

    // ---- relations between types -------------------------------------------------------------------------------

    /** Is `$from` the same type as `$ancestor` or a descendant of it (through extends, implements and interface extends)? */
    public function isSubclass(int $from, int $ancestor): bool
    {
        return $this->reaches($from, $ancestor);
    }

    /**
     * May a value of type `$from` be used where type `$to` is required?
     * strict = declare(strict_types=1): only int to float is converted. Not strict: the scalar types convert into each other.
     */
    public function accepts(int $to, int $from, bool $strict = true): bool
    {
        $T = $this->rec($to);
        $F = $this->rec($from);
        foreach ([$T, $F] as $r) {
            $r['kind'] === 'relative' && throw new \LogicException("{$r['name']} must be resolved to a class first");
        }
        if ($F['key'] === 'never') {
            return true;
        }
        if ($F['key'] === 'void' || $T['key'] === 'void') {
            return $F['key'] === $T['key'];
        }
        if ($T['key'] === 'mixed' || $to === $from) {
            return true;
        }
        if (in_array($F['kind'], ['union', 'nullable'], true)) {
            return !array_filter($F['members'], fn (int $m) => !$this->accepts($to, $m, $strict));
        }
        if (in_array($T['kind'], ['union', 'nullable'], true)) {
            return (bool) array_filter($T['members'], fn (int $m) => $this->accepts($m, $from, $strict));
        }
        if ($T['kind'] === 'intersection') {
            return !array_filter($T['members'], fn (int $m) => !$this->accepts($m, $from, $strict));
        }
        if ($F['kind'] === 'intersection') {
            return (bool) array_filter($F['members'], fn (int $m) => $this->accepts($to, $m, $strict));
        }
        return $this->atomic($T, $F, $strict);
    }

    // ---- information -------------------------------------------------------------------------------------------

    /** @return array[] all records in the order of ids */
    public function all(): array
    {
        return array_map(fn (int $id) => $this->chain->read($id), $this->chain->ids());
    }

    /** Ids of the types that were mentioned but never declared. */
    public function undefined(): array
    {
        return array_values(array_filter($this->chain->ids(), fn (int $id) => $this->chain->read($id, 'defined') === false));
    }

    public function count(): int
    {
        return $this->chain->count();
    }

    public function stats(): array
    {
        return $this->chain->stats();
    }

    public function searches(): int
    {
        return $this->chain->searches;
    }

    public function probes(): int
    {
        return $this->chain->probes;
    }

    public function resetCounters(): void
    {
        $this->chain->resetCounters();
    }

    // ---- inside ------------------------------------------------------------------------------------------------

    private function atomic(array $T, array $F, bool $strict): bool
    {
        $t = $T['key'];
        $f = $F['key'];
        $classLike = fn (array $r) => in_array($r['kind'], self::CLASS_LIKE, true);
        if ($F['kind'] === 'runtime' || $T['kind'] === 'runtime') {
            return false;
        }
        if ($t === 'float' && $f === 'int') {
            return true;
        }
        if ($t === 'bool' && ($f === 'true' || $f === 'false')) {
            return true;
        }
        if ($t === 'iterable') {
            return $f === 'array' || ($classLike($F) && $this->reaches($F['id'], $this->find('Traversable')));
        }
        if ($t === 'object') {
            return $classLike($F);
        }
        if ($t === 'callable') {
            return $f === 'callable' || ($classLike($F) && $this->reaches($F['id'], $this->find('Closure')));
        }
        if ($classLike($T) && $classLike($F)) {
            return $this->reaches($F['id'], $T['id']);
        }
        if (!$strict) {
            $scalar = ['int', 'float', 'string', 'bool', 'true', 'false'];
            if (in_array($t, ['int', 'float', 'string', 'bool'], true) && in_array($f, $scalar, true)) {
                return true;
            }
            return $t === 'string' && $classLike($F) && $this->reaches($F['id'], $this->find('Stringable'));
        }
        return false;
    }

    /** Does the chain parent / interfaces from `$from` reach `$target` (a type reaches itself)? */
    private function reaches(?int $from, int $target, array &$seen = []): bool
    {
        if ($from === null) {
            return false;
        }
        if ($from === $target) {
            return true;
        }
        if (isset($seen[$from]) || !$this->has($from)) {
            return false;
        }
        $seen[$from] = true;
        $r = $this->chain->read($from);
        foreach (array_merge($r['parent'] === null ? [] : [$r['parent']], $r['interfaces']) as $next) {
            if ($this->reaches($next, $target, $seen)) {
                return true;
            }
        }
        return false;
    }

    /** @param int[] $ids @return string[] */
    private function deleteSet(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $victims = [];
        foreach ($ids as $id) {
            $this->rec($id)['builtin'] && throw new \LogicException('A built-in type cannot be deleted');
            $victims[$id] = true;
        }
        // the composite types that use a deleted type go too (and the composite types that use them)
        do {
            $grown = false;
            foreach ($this->all() as $r) {
                if (!isset($victims[$r['id']]) && $r['members'] && array_intersect($r['members'], array_keys($victims))) {
                    $victims[$r['id']] = $grown = true;
                }
            }
        } while ($grown);
        foreach ($this->all() as $r) {
            if (isset($victims[$r['id']])) {
                continue;
            }
            foreach (array_merge($r['parent'] === null ? [] : [$r['parent']], $r['interfaces'], $r['traits']) as $dep) {
                isset($victims[$dep]) && throw new \LogicException("{$this->read($dep, 'name')} is used by {$r['name']} and is not deleted");
            }
        }
        $names = [];
        foreach (array_reverse(array_keys($victims)) as $id) {
            $names[] = $this->chain->read($id, 'name');
            unset($this->byScope[$this->chain->read($id, 'scope')][$id]);
            $this->chain->delete($id);
        }
        return array_reverse($names);
    }

    private function composite(string $key, string $name, string $kind, array $members): int
    {
        $id = $this->insert($key, $name, $kind, null, true, false, null, [], $members, '', true);
        $nullable = array_filter($members, fn (int $m) => $this->chain->read($m, 'nullable'));
        $this->chain->write($id, 'nullable', (bool) $nullable);
        return $id;
    }

    /** The name of a member for the name of a composite: an intersection inside a union is in parentheses. */
    private function shown(int $id, string $attr): string
    {
        $r = $this->rec($id);
        return $r['kind'] === 'intersection' ? '(' . $r[$attr] . ')' : $r[$attr];
    }

    private function kindOf(int $id): string
    {
        return $this->rec($id)['kind'];
    }

    private function rec(int $id): array
    {
        return $this->has($id) ? $this->chain->read($id) : throw new \OutOfBoundsException("No type $id");
    }

    private function insert(string $key, string $name, string $kind, ?int $size, bool $declarable, bool $builtin, ?int $parent,
                            array $interfaces, array $members, string $scope, bool $defined): int
    {
        $lower = strtolower($key);
        $id = $this->chain->add($lower, ['id' => -1, 'name' => $name, 'key' => $lower, 'kind' => $kind, 'size' => $size,
            'declarable' => $declarable, 'builtin' => $builtin, 'parent' => $parent, 'interfaces' => $interfaces, 'traits' => [],
            'members' => $members, 'scope' => $scope, 'ident' => null, 'defined' => $defined,
            'nullable' => in_array($lower, ['null', 'mixed'], true), 'props' => 0, 'line' => null, 'modifiers' => []]);
        $this->chain->write($id, 'id', $id);
        return $id;
    }
}
