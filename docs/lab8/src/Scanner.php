<?php

declare(strict_types=1);

namespace Lab8;

/**
 * A small front end: reads a PHP fragment with token_get_all() and fills the type table from it.
 * It is not a full parser. It understands: namespace, use (imports), class / interface / trait / enum (also anonymous
 * classes), extends and implements, properties, class constants, functions, methods, closures and arrow functions
 * (parameter and return types), instanceof, new, catch, casts and settype(). The types ?T, A|B, A&B and (A&B)|null
 * are parsed and written to the table.
 */
final class Scanner
{
    private const SKIP = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_CLOSE_TAG];
    private const MODIFIERS = [T_PUBLIC, T_PRIVATE, T_PROTECTED, T_STATIC, T_READONLY, T_VAR, T_ABSTRACT, T_FINAL];
    private const NAMES = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STATIC, T_ARRAY, T_CALLABLE];
    private const CASTS = [T_INT_CAST, T_DOUBLE_CAST, T_STRING_CAST, T_BOOL_CAST, T_ARRAY_CAST, T_OBJECT_CAST];

    /** @var array[] tokens as [id, text, line] without spaces and comments */
    private array $t = [];
    private int $i = 0;
    private string $namespace = '';
    /** @var array<string,string> imports: lower-case alias => full name */
    private array $imports = [];
    /** @var array[] open braces: kind (class, function, block), class id, scope label */
    private array $frames = [];
    private ?array $pending = null;
    private int $functions = 0;
    private int $anonymous = 0;

    /** @var string[] what the translator did: declarations and scope exits */
    public array $log = [];
    /** @var string[] semantic errors */
    public array $errors = [];
    /** @var string[] keys of the types that were used, in the order of use (for the measurement) */
    public array $uses = [];
    /** @var string[] full names of the declared user types, in the order of declaration */
    public array $declared = [];
    /** @var array<string,int> how many times a type is written in each kind of construct */
    public array $constructs = [];
    /** @var array[] what was deleted when a block ended: scope and names */
    public array $exits = [];

    /** With $external = true a type that is never declared is not an error (a real file uses classes of other files). */
    public function __construct(private TypeTable $types, private bool $external = false)
    {
    }

    public function scan(string $source): void
    {
        $line = 1;
        foreach (token_get_all($source) as $token) {
            $token = is_array($token) ? $token : [-1, $token, $line];
            $line = $token[2] + substr_count($token[1], "\n");
            in_array($token[0], self::SKIP, true) || $this->t[] = $token;
        }
        for ($this->i = 0, $n = count($this->t); $this->i < $n; $this->i++) {
            $this->step();
        }
        foreach ($this->external ? [] : $this->types->undefined() as $id) {
            $name = $this->types->read($id, 'name');
            $hint = $this->types->alias(substr(strrchr('\\' . $name, '\\'), 1), 'gettype') !== null
                ? ' (this is a name that gettype() returns, not a type of a declaration)' : '';
            $this->errors[] = "type $name is used but never declared$hint";
        }
    }

    // ---- one token ---------------------------------------------------------------------------------------------

    private function step(): void
    {
        [$id, $text, $line] = $this->t[$this->i];
        $top = end($this->frames) ?: ['kind' => 'top', 'class' => null, 'scope' => ''];
        switch (true) {
            case $id === T_NAMESPACE && !$this->is(1, T_NS_SEPARATOR):
                $this->namespace = $this->isName(1) ? ltrim($this->t[++$this->i][1], '\\') : '';
                $this->imports = [];
                $this->log[] = "line $line: namespace " . ($this->namespace ?: '(global)');
                break;
            case $id === T_USE && $top['kind'] === 'class':
                $this->useTraits();
                break;
            case $id === T_USE && $top['kind'] !== 'function':
                $this->import();
                break;
            case in_array($id, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true) && !$this->prevIs(T_DOUBLE_COLON):
                $this->declaration($top);
                break;
            case $id === T_FUNCTION || $id === T_FN:
                $this->function($top);
                break;
            case in_array($id, self::MODIFIERS, true) && $top['kind'] === 'class':
                $this->member($top);
                break;
            case $id === T_CONST && $top['kind'] === 'class':
                $this->classConstant($top);
                break;
            case $id === T_INSTANCEOF && $this->isName(1):
                $this->nameUse($this->t[++$this->i], 'instanceof', $top);
                break;
            case $id === T_NEW && $this->isName(1):
                $this->nameUse($this->t[++$this->i], 'new', $top);
                break;
            case $id === T_CATCH:
                $this->catchClause($top);
                break;
            case in_array($id, self::CASTS, true):
                $this->cast($text);
                break;
            case $id === T_STRING && strtolower($text) === 'settype' && $this->is(1, -1, '('):
                $this->settype($line);
                break;
            case $text === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES:
                $this->frames[] = $this->pending ?? ['kind' => 'block', 'class' => $top['class'], 'scope' => $top['scope']];
                $this->pending = null;
                break;
            case $text === '}':
                $this->close();
                break;
        }
    }

    /** A block ends: the types that were declared inside a function are deleted. */
    private function close(): void
    {
        $frame = array_pop($this->frames);
        if (($frame['kind'] ?? '') === 'function') {
            try {
                $removed = $this->types->deleteScope($frame['scope']);
            } catch (\LogicException $e) {
                $this->errors[] = $e->getMessage();
                return;
            }
            $removed && $this->exits[] = ['scope' => $frame['scope'], 'removed' => $removed];
        }
    }

    // ---- declarations ------------------------------------------------------------------------------------------

    private function declaration(array $top): void
    {
        $line = $this->t[$this->i][2];
        $kind = strtolower($this->t[$this->i][1]);
        $modifiers = [];
        for ($j = $this->i - 1; $j >= 0 && in_array($this->t[$j][0], [T_ABSTRACT, T_FINAL, T_READONLY], true); $j--) {
            $modifiers[] = strtolower($this->t[$j][1]);
        }
        if ($this->prevIs(T_NEW)) {
            $name = 'class@anonymous#' . ++$this->anonymous;
            if ($this->is(1, -1, '(')) {
                $this->i = $this->closing($this->i + 1);
            }
        } else {
            if (!$this->is(1, T_STRING)) {
                return;
            }
            $name = ($this->namespace === '' ? '' : $this->namespace . '\\') . $this->t[++$this->i][1];
        }
        $backing = null;
        if ($kind === 'enum' && $this->is(1, -1, ':')) {
            $this->i += 2;
            $backing = $this->t[$this->i][1];
        }
        $extends = $implements = [];
        $list = null;
        while ($this->i + 1 < count($this->t) && $this->t[$this->i + 1][1] !== '{') {
            $token = $this->t[++$this->i];
            if ($token[0] === T_EXTENDS) {
                $list = 'extends';
            } elseif ($token[0] === T_IMPLEMENTS) {
                $list = 'implements';
            } elseif (in_array($token[0], self::NAMES, true)) {
                $list === 'extends' ? $extends[] = $token : $implements[] = $token;
            }
        }
        $parent = null;
        $interfaces = [];
        foreach ($extends as $token) {
            $ref = $this->classRef($token, 'extends');
            $kind === 'interface' ? $interfaces[] = $ref : $parent = $ref;
        }
        foreach ($implements as $token) {
            $interfaces[] = $this->classRef($token, 'implements');
        }
        if ($kind === 'enum') {
            $interfaces[] = $this->types->find($backing === null ? 'UnitEnum' : 'BackedEnum');
        }
        try {
            $new = $this->types->add($name, $kind, $parent, $interfaces, $top['scope'], $modifiers, $line);
            $this->declared[] = $name;
            $this->constructs['declaration'] = ($this->constructs['declaration'] ?? 0) + 1;
            $this->log[] = "line $line: $kind $name" . ($parent === null ? '' : ' extends ' . $this->types->read($parent, 'name'))
                . ($top['scope'] === '' ? '' : " (local to {$top['scope']})");
        } catch (\LogicException $e) {
            $this->errors[] = "line $line: " . $e->getMessage();
            $new = null;
        }
        $this->pending = ['kind' => 'class', 'class' => $new, 'scope' => $top['scope']];
    }

    /** The id of a class or an interface named in extends / implements; an unknown one is a stub that is completed later. */
    private function classRef(array $token, string $context): int
    {
        $this->constructs[$context] = ($this->constructs[$context] ?? 0) + 1;
        $name = $this->fullName($token[1]);
        $this->uses[] = strtolower($name);
        return $this->types->find($name) ?? $this->types->reference($name);
    }

    private function useTraits(): void
    {
        $class = end($this->frames)['class'];
        $ids = [];
        while ($this->i + 1 < count($this->t) && !in_array($this->t[$this->i + 1][1], [';', '{'], true)) {
            $token = $this->t[++$this->i];
            in_array($token[0], self::NAMES, true) && $ids[] = $this->classRef($token, 'use trait');
        }
        $class !== null && $this->types->write($class, 'traits', $ids);
        if ($this->is(1, -1, '{')) {
            $this->i = $this->closing($this->i + 1, '{', '}');
        }
    }

    /** `use A\B;`, `use A\B as C;`, `use A\B, C\D;` (group use and use function / const are not read). */
    private function import(): void
    {
        $tokens = [];
        for ($this->i++; $this->i < count($this->t) && $this->t[$this->i][1] !== ';'; $this->i++) {
            $tokens[] = $this->t[$this->i];
        }
        if (!$tokens || in_array($tokens[0][0], [T_FUNCTION, T_CONST], true)) {
            return;
        }
        $clause = [];
        foreach ([...$tokens, [-1, ',', 0]] as $token) {
            if ($token[1] !== ',') {
                $clause[] = $token;
                continue;
            }
            $name = ltrim($clause[0][1] ?? '', '\\');
            $alias = ($clause[1][0] ?? 0) === T_AS ? $clause[2][1] : substr(strrchr('\\' . $name, '\\'), 1);
            $name !== '' && !str_ends_with($name, '\\') && ($this->imports[strtolower($alias)] = $name);
            $clause = [];
        }
    }

    // ---- functions, members ------------------------------------------------------------------------------------

    private function function(array $top): void
    {
        $j = $this->i + 1;
        $this->amp($this->t[$j]) && $j++;
        $name = $this->t[$j][1] === '(' ? '' : $this->t[$j++][1];
        if (($this->t[$j][1] ?? '') !== '(') {
            return;
        }
        $end = $this->closing($j);
        foreach ($this->split($j + 1, $end) as $param) {
            $this->parameter($param, $top);
        }
        $this->i = $end;
        if ($this->is(1, T_USE)) {
            $this->i = $this->closing($this->i + 2);
        }
        if ($this->is(1, -1, ':')) {
            $slice = [];
            for ($this->i += 2; !in_array($this->t[$this->i][1], ['{', ';'], true) && $this->t[$this->i][0] !== T_DOUBLE_ARROW; $this->i++) {
                $slice[] = $this->t[$this->i];
            }
            $this->i--;
            $this->typeOf($slice, 'return', $top);
        }
        if ($this->is(1, -1, '{')) {
            $this->pending = ['kind' => 'function', 'class' => $top['class'],
                'scope' => 'fn#' . ++$this->functions . ($name === '' ? ' closure' : ' ' . $name)];
        }
    }

    /** One parameter: modifiers of a promoted property, then the type, then the variable. */
    private function parameter(array $tokens, array $top): void
    {
        $promoted = false;
        $type = [];
        $depth = 0;
        for ($k = 0, $n = count($tokens); $k < $n; $k++) {
            [$id, $text] = $tokens[$k];
            if ($id === T_ATTRIBUTE) {
                for ($level = 0; $k < $n; $k++) {
                    $level += $tokens[$k][1] === '[' || $tokens[$k][0] === T_ATTRIBUTE ? 1 : ($tokens[$k][1] === ']' ? -1 : 0);
                    if ($level === 0) {
                        break;
                    }
                }
            } elseif (in_array($id, self::MODIFIERS, true) && $depth === 0) {
                $promoted = true;
            } elseif ($depth === 0 && in_array($id, [T_VARIABLE, T_ELLIPSIS, T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG], true)) {
                break;
            } else {
                $depth += $text === '(' ? 1 : ($text === ')' ? -1 : 0);
                $type[] = $tokens[$k];
            }
        }
        $this->typeOf($type, $promoted ? 'property' : 'parameter', $top);
        $promoted && $this->addProperty($top);
    }

    /** A property: modifiers, an optional type, then the variable. A method and a constant are left to the main loop. */
    private function member(array $top): void
    {
        $j = $this->i;
        while (in_array($this->t[$j][0], self::MODIFIERS, true)) {
            $j++;
        }
        if (in_array($this->t[$j][0], [T_FUNCTION, T_CONST, T_FN], true)) {
            $this->i = $j - 1;
            return;
        }
        $slice = [];
        for (; $this->t[$j][0] !== T_VARIABLE && !in_array($this->t[$j][1], [';', '{', '}'], true); $j++) {
            $slice[] = $this->t[$j];
        }
        $this->typeOf($slice, 'property', $top);
        $this->t[$j][0] === T_VARIABLE && $this->addProperty($top);
        $this->i = $j;
    }

    private function addProperty(array $top): void
    {
        $top['class'] !== null && $this->types->write($top['class'], 'props', $this->types->read($top['class'], 'props') + 1);
    }

    /** `const NAME = ...` or, since PHP 8.3, `const TYPE NAME = ...` */
    private function classConstant(array $top): void
    {
        $slice = [];
        for ($j = $this->i + 1; $this->t[$j][1] !== '=' && $this->t[$j][1] !== ';'; $j++) {
            $slice[] = $this->t[$j];
        }
        array_pop($slice);
        $this->typeOf($slice, 'class constant', $top);
        $this->i = $j - 1;
    }

    /** catch (A | B $e): every name is the type of a class. */
    private function catchClause(array $top): void
    {
        for ($j = $this->i + 2; $this->t[$j][0] !== T_VARIABLE && $this->t[$j][1] !== ')'; $j++) {
            in_array($this->t[$j][0], self::NAMES, true) && $this->nameUse($this->t[$j], 'catch', $top);
        }
        $this->i = $j - 1;
    }

    private function cast(string $text): void
    {
        $id = $this->types->alias(trim($text, '() '), 'cast');
        $this->constructs['cast'] = ($this->constructs['cast'] ?? 0) + 1;
        $this->uses[] = $this->types->read($id, 'key');
    }

    /** settype($v, 'int'): the second argument is a string with the name of a type. */
    private function settype(int $line): void
    {
        $end = $this->closing($this->i + 1);
        $literal = $this->t[$end - 1];
        if ($literal[0] === T_CONSTANT_ENCAPSED_STRING) {
            $name = trim($literal[1], '\'"');
            $id = $this->types->alias($name, 'settype');
            $this->constructs['settype'] = ($this->constructs['settype'] ?? 0) + 1;
            $id === null ? $this->errors[] = "line $line: settype() does not know the type '$name'" : $this->uses[] = $this->types->read($id, 'key');
        }
        $this->i = $end - 1;
    }

    // ---- type expressions --------------------------------------------------------------------------------------

    /** Parses a list of tokens that is a type (?T, A|B, A&B, (A&B)|null ...) and returns its id; errors go to the list. */
    private function typeOf(array $tk, string $context, array $top): ?int
    {
        if (!$tk) {
            return null;
        }
        $line = $tk[0][2];
        try {
            $p = 0;
            $nullable = $tk[0][1] === '?';
            $nullable && $p++;
            $members = [];
            $bare = false;
            do {
                $ids = [];
                $grouped = ($tk[$p][1] ?? '') === '(';
                $grouped && $p++;
                do {
                    isset($tk[$p]) && in_array($tk[$p][0], self::NAMES, true) || throw new \LogicException('a type name is expected');
                    $ids[] = $this->nameUse($tk[$p++], $context, $top);
                } while ($this->amp($tk[$p] ?? null) && ++$p);
                if ($grouped) {
                    ($tk[$p][1] ?? '') === ')' || throw new \LogicException('a closing parenthesis is expected');
                    $p++;
                }
                $members[] = count($ids) > 1 ? $this->types->intersection($ids) : $ids[0];
                $bare = $bare || (count($ids) > 1 && !$grouped);
            } while (($tk[$p][1] ?? '') === '|' && ++$p);
            isset($tk[$p]) && throw new \LogicException("unexpected {$tk[$p][1]} in a type");
            $bare && count($members) > 1 && throw new \LogicException('an intersection inside a union needs parentheses');
            if ($nullable) {
                count($members) === 1 || throw new \LogicException('?A|B is not allowed, write A|B|null');
                return $this->types->nullable($members[0]);
            }
            return count($members) === 1 ? $members[0] : $this->types->union($members);
        } catch (\LogicException $e) {
            $this->errors[] = "line $line: " . $e->getMessage();
            return null;
        }
    }

    /** One name of a type: the full name is found in the table (or a stub is made) and the use is counted. */
    private function nameUse(array $token, string $context, array $top): int
    {
        $this->constructs[$context] = ($this->constructs[$context] ?? 0) + 1;
        $lower = strtolower($token[1]);
        if (in_array($lower, ['self', 'static', 'parent'], true)) {
            $class = $top['class'];
            $lower === 'parent' && $class !== null && $class = $this->types->read($class, 'parent');
            if ($class === null) {
                $this->errors[] = "line {$token[2]}: $lower is used outside a class or in a class without a parent";
                return $this->types->find($lower);
            }
            $this->uses[] = $this->types->read($class, 'key');
            return $class;
        }
        $builtin = $this->types->find($token[1]);
        if ($builtin !== null && !str_contains($token[1], '\\') && in_array($this->types->read($builtin, 'kind'), ['scalar', 'compound', 'special', 'runtime'], true)) {
            $this->uses[] = $this->types->read($builtin, 'key');
            return $builtin;
        }
        $name = $this->fullName($token[1]);
        $this->uses[] = strtolower($name);
        return $this->types->find($name) ?? $this->types->reference($name);
    }

    /** The full name: a leading backslash, an import or the current namespace decides. */
    private function fullName(string $name): string
    {
        if ($name[0] === '\\') {
            return ltrim($name, '\\');
        }
        $first = strtolower(strtok($name, '\\'));
        if (isset($this->imports[$first])) {
            return $this->imports[$first] . substr($name, strlen($first));
        }
        return $this->namespace === '' ? $name : $this->namespace . '\\' . $name;
    }

    // ---- helpers -----------------------------------------------------------------------------------------------

    private function amp(?array $token): bool
    {
        return $token !== null && ($token[0] === T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG || $token[1] === '&');
    }

    private function is(int $offset, int $id, ?string $text = null): bool
    {
        $token = $this->t[$this->i + $offset] ?? null;
        return $token !== null && ($text === null ? $token[0] === $id : $token[1] === $text);
    }

    private function isName(int $offset): bool
    {
        $token = $this->t[$this->i + $offset] ?? null;
        return $token !== null && in_array($token[0], self::NAMES, true);
    }

    private function prevIs(int $id): bool
    {
        return $this->i > 0 && $this->t[$this->i - 1][0] === $id;
    }

    /** The index of the bracket that closes the one at `$open`. */
    private function closing(int $open, string $in = '(', string $out = ')'): int
    {
        for ($depth = 0, $n = count($this->t), $j = $open; $j < $n; $j++) {
            $depth += $this->t[$j][1] === $in ? 1 : ($this->t[$j][1] === $out ? -1 : 0);
            if ($depth === 0) {
                return $j;
            }
        }
        return $n - 1;
    }

    /** The tokens between `$from` and `$to`, split by the commas of the top level. */
    private function split(int $from, int $to): array
    {
        $parts = [[]];
        $depth = 0;
        for ($j = $from; $j < $to; $j++) {
            $text = $this->t[$j][1];
            $depth += in_array($text, ['(', '['], true) || $this->t[$j][0] === T_ATTRIBUTE ? 1 : (in_array($text, [')', ']'], true) ? -1 : 0);
            $text === ',' && $depth === 0 ? $parts[] = [] : $parts[array_key_last($parts)][] = $this->t[$j];
        }
        return array_values(array_filter($parts));
    }
}
