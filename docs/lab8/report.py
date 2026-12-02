"""The report on laboratory work 8: the type table of a PHP translator (variant 8) and the operations on it."""

from __future__ import annotations

import json
from pathlib import Path

from listing import line_count, lines_of

HERE = Path(__file__).resolve().parent
RESULTS = HERE / 'results'

# The files of the appendix: (path, first line, last line, note).
LISTING = [
    ('src/Hash.php', 1, None, 'The three hash functions.'),
    ('src/ChainTable.php', 1, None, 'The hash table with overflow chains: the storage of the type table.'),
    ('src/TypeTable.php', 1, None, 'The type table: the static part, search, adding, composite types, attributes, deleting, reorganization, compatibility.'),
]


def data() -> dict:
    def load(name: str) -> dict:
        return json.loads((RESULTS / name).read_text(encoding='utf-8'))
    return {'tests': load('tests.json'), 'demo': load('demo.json'), 'measure': load('measure.json')}


def flat(value) -> str:
    if isinstance(value, bool):
        return 'yes' if value else 'no'
    if isinstance(value, list):
        return ', '.join(flat(v) for v in value) or '-'
    return '-' if value is None else str(value)


# Checks shown in the table of expected and actual results: the beginning of the case name.
SELECTED = [
    'all 18 built-in types of PHP 8.4 are found', 'integer is not a type of a declaration',
    'gettype() returns "integer"', 'search is case-insensitive', 'a class named Int is not allowed',
    'the declaration completes the stub', 'a cycle: X extends Y', 'the static part is read-only: int',
    '?int and int|null are the same record', 'int|string: the members are sorted', 'DNF: (I&J)|null', 'bool|false is redundant',
    'int to float (the only conversion in strict mode)', 'void to mixed is not allowed', 'not strict: string to int is possible',
    'delete A: A and the composite types', 'B is the parent of C', 'delete the scope fn#1', 'a type outside the scope depends',
    'every user type has the same id and is still found', 'integer is not a type: the hint about gettype()',
    'the anonymous class was deleted', 'search of the last key: 7 probes',
]


def short(text: str, limit: int = 80) -> str:
    return text if len(text) <= limit else text[:limit - 3] + '...'


def write(d, ctx, r: dict) -> None:
    tests, demo, measure = r['tests'], r['demo'], r['measure']
    init = demo['init']['rows']
    builtin_n = sum(1 for row in init if row['kind'] in ('scalar', 'compound', 'special', 'relative', 'runtime'))
    predefined_n = len(init) - builtin_n

    d.h1('Objective', page_break=True)
    d.p('To get practical skills in the design and the implementation of the tables of a translator and of the operations '
        'on them.')

    d.h1('Task')
    d.p('The methodology gives a list of tables for a translator of the language C (items 1-6) and a list of tables for a '
        'translator of the language PHP (items 7-12): identifiers, types, constants, operations, labels and procedures. '
        'The variant of this work is No. 8. It is the second item of the list for PHP: the type table and its '
        'initialization. So the work builds one table only, the type table of a translator of PHP, and does not implement '
        'the other five tables. They appear in the report only as the tables that point to the records of the type table.')
    d.p('Variant 8: the type table of a PHP translator and its initialization. The table must be filled with all the '
        'types that are built into the language before the translation starts. The operations are made as separate '
        'methods: search, adding, reading and writing of an attribute, deleting and reorganization. The report gives the '
        'constructs of PHP that define and use types, the record structure and the links with the other tables, the method '
        'of the organization with a justification, the program and the test data with the expected results.')
    d.p('The language of the tool is PHP too: the server part of Bookshelf is written in PHP 8.4, so the table is made for '
        'the language of the project, and the user types for the demonstration are taken from the real code of the '
        'project (the models and the enums).')

    d.h1('Theoretical background')
    d.p('A table is a set of records; every record has named fields, and one of them is the key by which the record is '
        'searched and added. The declarations fill the tables, and the executable part of the program is translated with '
        'the help of the information from them: the semantic checks (is this value allowed here?) and the generation of '
        'the code need the attributes of the names. A big part of the translation time is spent on the search in the '
        'tables, so the search must be fast, and a record must be small.')
    d.p('PHP has a potentially unlimited number of types, because every class, interface, trait and enum is a type. '
        'Such a language cannot code a type with a small number. The information about a type is kept in a record of '
        'the type table, and the other tables keep a pointer to that record. The table is dynamic, because user types '
        'are added during the translation, but it has a static part: the types that are built into the language are '
        'written before the translation starts and never change. For the static part only the search and the reading of '
        'an attribute are defined. For the dynamic part all five operations are used.')

    # ------------------------------------------------------------------ constructs
    d.h1('Constructs of PHP that define and use types')
    d.p(ctx.ref('tab:constructs') + ' lists the constructs of PHP 8.4 that create a record of the type table or read it. '
        'The scanner of the program (`src/Scanner.php`) understands all of them.')
    ctx.table(d, 'tab:constructs', 'Constructs of PHP and what they do with the type table')
    d.table(['Construct', 'Example', 'Action on the table'], [
        ['Declaration of a class, interface, trait, enum', '`final class A extends B implements I`, `enum E: string`',
         'adding a record; links to the parent and the interfaces; a backed enum implements BackedEnum, a pure one UnitEnum'],
        ['Use of a trait', '`class A { use T; }`', 'a link from the record of A to the record of T'],
        ['Type of a parameter, a result, a property, a class constant', '`function f(int $a): ?string`, `public ?Foo $x`, `const string X`',
         'search of every name; a composite record is added when the type is not a single name'],
        ['Nullable type', '`?int`', 'a composite record ?int with the members int and null'],
        ['Union type', '`int|string`', 'a composite record with the members, sorted by name'],
        ['Intersection type, DNF type', '`A&B`, `(A&B)|null`', 'a composite record of kind intersection, and a union that has it as a member'],
        ['Special types', '`mixed`, `void`, `never`, `static`, `self`, `parent`', 'records of the static part; self and parent are replaced by the class of the context'],
        ['Namespace and imports', '`namespace App; use Lib\\Thing as T;`', 'the full name of a type: the import or the namespace goes before the name'],
        ['Check of an object', '`$x instanceof A`, `new A`, `catch (A | B $e)`', 'search of the class (and a stub when it is not declared yet)'],
        ['Cast', '`(int)`, `(float)`, `(string)`, `(bool)`, `(array)`, `(object)`', 'search of a built-in type; the old names (integer, double, boolean, binary) are accepted here'],
        ['Run-time functions', '`settype($v, "int")`, `gettype($v)`', 'the names of these functions (integer, double, NULL) are not names of declarations'],
        ['A class inside a function, an anonymous class', '`new class extends A {}`', 'a record with a scope; it is deleted when the function ends'],
    ], [3.0, 4.6, 6.4], align=['left'] * 3, size=19)

    # ------------------------------------------------------------------ static part
    d.h1('Initialization: the static part of the table')
    d.p(f'The table is initialized with {builtin_n} types of the language and {predefined_n} predefined classes and '
        f'interfaces, {len(init)} records in all. They get the ids from 0 to {len(init) - 1} in the order of initialization '
        'and are marked as the static part (`builtin = yes`). ' + ctx.ref('tab:builtin') + ' shows the types of the language.')
    ctx.table(d, 'tab:builtin', 'The built-in types of PHP 8.4 in the table')
    by_name = {row['name']: row for row in init}
    notes = {
        'int': '64 bits', 'float': '64 bits', 'string': 'the size depends on the value', 'bool': 'true or false',
        'true': 'a type of its own since PHP 8.2', 'false': 'a type of its own since PHP 8.0', 'null': 'since PHP 8.2 it can be used alone',
        'array': 'the size depends on the value', 'object': 'any instance of a class', 'callable': 'a Closure or a callable value',
        'iterable': 'array or Traversable', 'mixed': 'any value, null too', 'void': 'only as a result, no value',
        'never': 'only as a result, the function does not return', 'self': 'replaced by the current class',
        'static': 'replaced by the class of the late binding', 'parent': 'replaced by the parent class',
        'resource': 'a run-time type: it cannot be written in a declaration',
    }
    order = ['int', 'float', 'string', 'bool', 'true', 'false', 'null', 'array', 'object', 'callable', 'iterable', 'mixed',
             'void', 'never', 'self', 'static', 'parent', 'resource']
    d.table(['Name', 'Kind', 'Size, bytes', 'Declarable', 'Note'],
            [[f'`{n}`', by_name[n]['kind'], 'variable' if by_name[n]['size'] is None else str(by_name[n]['size']),
              flat(by_name[n]['declarable']), notes[n]] for n in order],
            [2.0, 2.2, 2.4, 2.4, 7.0], align=['left', 'left', 'center', 'center', 'left'], size=19)
    d.p('Several choices need an explanation.')
    d.bullets([
        '`resource` is in the table, because every run-time value has a type and the function gettype() can return it, '
        'but it is not declarable: PHP does not allow it in a declaration, so the table marks it so and refuses it in '
        'unions.',
        '`self`, `static` and `parent` are types of the language, but they mean different classes in different places. '
        'The table keeps one record for each, and the scanner replaces them by the class of the context before it makes '
        'a link. The method `accepts` refuses an unresolved relative type.',
        '`iterable` is kept as a type, because PHP 8.4 still accepts it (since PHP 8.2 it means array|Traversable). '
        '`true` and `false` are separate types, and `bool` accepts both of them.',
        'The names integer, double and boolean are not types of a declaration. They are the names that gettype() returns '
        'and that settype() and the casts accept. `function f(integer $x)` means a class named integer. So the search by '
        'name does not find them, and the method `alias($name, $context)` translates them for the contexts gettype, '
        'settype and cast. The names are case-insensitive: INT is the same as int.',
        'The type names are reserved: a user class cannot be named int, mixed, self and so on, also inside a namespace '
        '(App\\Mixed is refused). A class named integer is allowed.',
        'A trait is a record of the table, but it is not a type of a declaration (`declarable = no`): PHP accepts the '
        'name syntactically, but no value is ever an instance of a trait.',
        f'The predefined classes ({predefined_n} records: Traversable, Iterator, Countable, Stringable, Throwable, '
        'Exception, Error, TypeError, Closure, Generator, DateTime and others) are in the static part, because the checks '
        'of the types need them: Closure for callable, Traversable for iterable, Stringable for the conversion to string, '
        'UnitEnum and BackedEnum for enums.',
    ])

    # ------------------------------------------------------------------ record and links
    d.h1('Record structure and links with other tables', page_break=True)
    d.p(ctx.ref('fig:record') + ' shows the record of the type table and the pointers that come to it from the other '
        'tables. A link is not a copy of data: a field keeps the number (id) of a record. The id of a record never changes '
        'while the record lives, also after the reorganization of the table, so the links stay correct. ' + ctx.ref('tab:fields') +
        ' describes the fields.')
    with ctx.landscape(d):
        ctx.figure(d, 'fig:record', 'record_and_links.png', 'The record of the type table and the links with other tables', landscape=True)
    ctx.table(d, 'tab:fields', 'The fields of a record of the type table')
    d.table(['Field', 'Meaning', 'Link'], [
        ['`id`', 'the number of the record, never changes; the pointer for other tables', 'target of the links from other tables'],
        ['`name`, `key`', 'the name as it is written and the lower-case key of the search (type names are case-insensitive)', '-'],
        ['`kind`', 'scalar, compound, special, relative, runtime (built-in); class, interface, trait, enum (user); nullable, union, intersection (composite)', '-'],
        ['`size`', 'the size of a value in bytes, or variable (null) when it depends on the value', '-'],
        ['`declarable`', 'may be written in a declaration (no for resource and for traits)', '-'],
        ['`builtin`', 'the record is in the static part: it is read-only and cannot be deleted', '-'],
        ['`parent`', 'the parent class (extends)', 'type table'],
        ['`interfaces`', 'the implemented interfaces; for an interface, the interfaces it extends; for an enum, UnitEnum or BackedEnum', 'type table'],
        ['`traits`', 'the traits that the class uses', 'type table'],
        ['`members`', 'for ?T, A|B and A&B: the ids of the parts, sorted by key', 'type table'],
        ['`scope`', 'empty for a global type; the label of the function for a local class or an anonymous class', '-'],
        ['`ident`', 'the record of the identifier table that holds the name of the class', 'identifier table'],
        ['`defined`', 'no for a stub: the type was mentioned but has not been declared yet', '-'],
        ['`nullable`', 'the type accepts null (null, mixed, ?T, a union with null)', '-'],
        ['`props`, `line`, `modifiers`', 'the number of declared properties, the line of the declaration, abstract / final / readonly', '-'],
    ], [2.6, 9.0, 3.4], align=['left'] * 3, size=19)
    d.p('The links from the other tables go to the type table: the identifier table keeps the type of a variable and, for a '
        'class name, the type that this name declares; the constant table keeps the type of a constant; the procedure table '
        'keeps the types of the parameters and of the result; the operation table keeps the types of the operands and of '
        'the result. The only link that goes out of the type table is `ident`. These tables are not implemented in this '
        'work. The field `ident` is written by the operation of writing an attribute, so that the translator can fill it '
        'when it creates the identifier of the class.')
    d.p('A user type that is used before its declaration (a class that extends a class declared further in the file, or a '
        'class from another file) gets a stub record with `defined = no`. The declaration completes the same record, so '
        'the id stays the same and the links made before the declaration are correct. At the end of the translation the '
        'stubs that are still not defined are reported as unknown types.')

    # ------------------------------------------------------------------ operations
    d.h1('Operations on the table')
    d.p(ctx.ref('tab:ops') + ' lists the operations that the methodology requires and the methods of the class '
        '`TypeTable` that implement them. The class is in `src/TypeTable.php`.')
    ctx.table(d, 'tab:ops', 'Operations on the type table')
    d.table(['Operation', 'Method', 'What it does'], [
        ['Search', '`find($name)`, `resolve($name, $namespace)`, `alias($name, $context)`',
         'finds the id by the name without regard to the case; resolve takes a namespace into account; alias translates the names of gettype(), settype() and casts'],
        ['Adding', '`add(...)`, `reference($name)`, `nullable($id)`, `union($ids)`, `intersection($ids)`',
         'adds a class, an interface, a trait or an enum; completes a stub; adds a composite type once (the same set of members gives the same record)'],
        ['Reading an attribute', '`read($id, $attr)`', 'returns an attribute or the whole record; works for the static part too'],
        ['Writing an attribute', '`write($id, $attr, $value)`', 'only the attributes ident, line, props, traits and modifiers; never in the static part'],
        ['Deleting', '`delete($id)`, `deleteScope($scope)`', 'deletes a user type with the composite types that use it, or all types of a block; refuses when another type depends on it'],
        ['Reorganization', '`reorganize($buckets, $hash)`', 'builds the chains again for a new prime number of buckets; the ids do not change'],
        ['Compatibility', '`accepts($to, $from, $strict)`, `isSubclass($from, $ancestor)`', 'may a value of one type be used where another type is required'],
    ], [2.6, 5.6, 8.0], align=['left'] * 3, size=19)

    # ------------------------------------------------------------------ organization
    d.h1('Method of organization', page_break=True)
    d.p('Four organizations of a name table were compared: an unordered list with the linear search, an ordered array with the '
        'binary search, hashing with open addressing and hashing with overflow chains. The comparison is a measurement on '
        'the real code: the scanner read every PHP file of the project (A) and of its libraries without the tests (B). The '
        'declared classes, interfaces, traits and enums, and the 41 built-in records, filled the table; every type name '
        'written in a declaration, in extends, implements, new, instanceof, catch or a cast was one search. The same '
        'searches were made in every structure, and the compared keys (probes) were counted. ' + ctx.ref('tab:measure_a') +
        ' and ' + ctx.ref('tab:measure_b') + ' give the results.')
    for key, (title, w) in zip(('tab:measure_a', 'tab:measure_b'), measure.items()):
        ctx.table(d, key, title.split(' (')[0] + ': ' + f'{w["files"]} files, {w["types"]} types in the table, {w["searches"]} searches')
        d.table(['Organization', 'Probes per search', 'Moves per adding', 'Search time, ms'],
                [[name, str(v['probes_per_search']), str(v['moves_per_add']), str(v['search_ms'])] for name, v in w['rows'].items()],
                [7.6, 2.6, 2.6, 2.6], align=['left', 'right', 'right', 'right'], size=19)
        d.after_table()
    a, b = list(measure.values())
    ra, rb = a['rows'], b['rows']
    names = list(ra)
    lin, srt, opn, fix, hsum, hpoly, hpjw = (names[i] for i in range(7))
    d.p(f'The linear search needs {ra[lin]["probes_per_search"]} probes on average with {a["types"]} types and '
        f'{rb[lin]["probes_per_search"]} with {b["types"]}: it grows with the table, and it is the slowest. The binary search '
        f'needs {ra[srt]["probes_per_search"]} and {rb[srt]["probes_per_search"]} probes, but the adding of a new type moves '
        f'{ra[srt]["moves_per_add"]} and {rb[srt]["moves_per_add"]} records on average, because the array must stay sorted. '
        f'The open addressing needs {ra[opn]["probes_per_search"]} and {rb[opn]["probes_per_search"]} probes, the fewest, but '
        f'only because the array is kept at most half full: it has {ra[opn]["size"]} and {rb[opn]["size"]} places for '
        f'{a["types"]} and {b["types"]} types, and a deleted record leaves a hole in a probe sequence, so the deleting of a block needs '
        f'marks of deleted places. Chains with a prime number of buckets that fits the number of records (one bucket for each record) need '
        f'{ra[hpjw]["probes_per_search"]} and {rb[hpjw]["probes_per_search"]} probes. Chains that were never reorganized (61 '
        f'buckets) fall to {ra[fix]["probes_per_search"]} and {rb[fix]["probes_per_search"]}, so the number of buckets matters much more '
        f'than the hash function, and the reorganization is needed. After it the three functions are close '
        f'({ra[hsum]["probes_per_search"]}, {ra[hpoly]["probes_per_search"]} and {ra[hpjw]["probes_per_search"]} for A; '
        f'{rb[hsum]["probes_per_search"]}, {rb[hpoly]["probes_per_search"]} and {rb[hpjw]["probes_per_search"]} for B, in the order '
        'sum, polynomial, PJW). PJW is the only one that gives the same result on both sets, so the program uses it. '
        'The unsuccessful searches (a name that is not declared in the scanned files, about a quarter of the names of set A) are '
        'in the numbers: they walk the whole chain, so the average is higher than 1.')
    d.h2('The chosen method')
    d.p('The type table is organized as a hash table with overflow chains (`ChainTable`), the key is the lower-case full name '
        'of the type, the hash function is PJW, the number of buckets is a prime number. ' + ctx.ref('fig:chains') + ' shows '
        'the table with 7 buckets and the real values of the program. The reasons are these.')
    d.bullets([
        'The table is dynamic: user types are added all the time, so the structures that need the sorted order at every '
        'adding (the ordered array) are slower to fill, and the table with open addressing must be doubled when it is full.',
        'Types of a block are deleted at the end of the block (a class in a function, an anonymous class). A chain loses a '
        'record without any trace, and the other records stay where they are. With open addressing the deleted place must '
        'be marked.',
        'A record keeps its id, because the other tables point to it. The records are not moved by the adding, the deleting '
        'and the reorganization, only the chains are built again.',
        'The static part (the built-in types) is in the same table. A built-in name is found as fast as the others, so a '
        'separate table is not needed. The methodology allows a separate static table with a faster search, but the gain '
        'is about one probe.',
        'The search is the most used operation, and the measurement shows about 1.45 probes with the reorganized table, '
        'against 97 and 884 probes for the linear search. The open addressing is a little faster, but it needs 2.7 to 3.6 times '
        'more places and marks of deleted records.',
        'The price is a pointer in every record (the next record of the chain) and the need to call the reorganization when '
        'the table grows. The program does it after the scan of a big fragment.',
    ])
    with ctx.landscape(d):
        ctx.figure(d, 'fig:chains', 'organization.png', 'The type table: buckets and overflow chains', landscape=True)

    # ------------------------------------------------------------------ compatibility
    d.h1('Compatibility of types')
    d.p('The type table is also used to answer one question of the semantic checks: may a value of type A be used where type B '
        'is required (`accepts`). ' + ctx.ref('fig:compat') + ' shows the rules, and ' + ctx.ref('tab:compat') + ' lists them. '
        'The default mode is `declare(strict_types=1)`, the mode used in Bookshelf; the argument `$strict = false` adds the '
        'conversions between the scalar types.')
    ctx.figure(d, 'fig:compat', 'compatibility.png', 'The rules of compatibility of types')
    ctx.table(d, 'tab:compat', 'Rules of the method accepts (a value of type from, a place of type to)')
    d.table(['Rule', 'Example'], [
        ['The same type fits', 'int to int'],
        ['never fits every type, and every value fits mixed; void fits only void', 'never to Circle, Circle to mixed, void to mixed is refused'],
        ['int fits float, true and false fit bool, array fits iterable', 'int to float, false to bool'],
        ['A class fits object, its parent classes and all its interfaces (also through the parents)', 'Circle to Base, to Shape, to object'],
        ['A Traversable fits iterable, a Closure fits callable', 'Generator to iterable'],
        ['null fits null, mixed and every nullable type', 'null to ?int, null to int is refused'],
        ['A union as the source: every member must fit; as the target: one member is enough', 'int|float to float, int to int|string'],
        ['An intersection as the target: all members must accept; as the source: one member is enough', 'Circle to Base&Shape, Base&Shape to Shape'],
        ['Not strict mode: the scalar types int, float, string, bool fit each other; a Stringable fits string', 'string to int is allowed, null to int is not'],
        ['A resource fits only mixed and resource', 'resource to int is refused'],
    ], [9.0, 7.0], align=['left'] * 2, size=19)

    # ------------------------------------------------------------------ scopes
    d.h1('Scopes, deleting and reorganization')
    d.p('Types in PHP are global: a namespace only adds a prefix to the name, and a class is not removed when the block ends. '
        'The exception is a class that is declared inside a function (it exists only after the function is executed) and an '
        'anonymous class. The scanner gives such a type the label of the function as its scope, and when the function ends '
        'it calls `deleteScope`. The call deletes the types of the scope and the composite types that use them, and refuses, '
        'before any change, when a type outside of the scope extends one of them. Deleting a single type with `delete` works the '
        'same way: the composite types ?A and A|B go with the type A, but a class that is the parent of a live class stays. The '
        'ids of the other records do not change, and a name can be declared again later; the new record gets a new id.')
    d.p('The reorganization builds the chains again. It is useful after many types were added or deleted: by default the '
        'number of buckets becomes the first prime number that is not less than the number of records (and not less than 61), '
        'so the load is at most 1. The records are not moved and keep their ids, which is checked by the tests.')

    # ------------------------------------------------------------------ program
    d.h1('The program')
    d.p('The files are in `docs/lab8`; the appendix gives the text of the first three.')
    ctx.table(d, 'tab:files', 'The files of the program')
    d.table(['File', 'Lines', 'Content'], [
        [f'`src/{n}`', str(line_count(f'src/{n}')), text] for n, text in [
            ('TypeTable.php', 'the type table: the static part and all the operations'),
            ('ChainTable.php', 'the hash table with overflow chains (the storage)'),
            ('Hash.php', 'the hash functions: sum, polynomial, PJW'),
            ('Scanner.php', 'a small front end: reads a PHP fragment with token_get_all() and fills the table'),
            ('Alternatives.php', 'the other organizations (a list, a sorted array, open addressing), for the measurement'),
        ]] + [[f'`{n}`', str(line_count(n)), text] for n, text in [
            ('tests.php', 'the tests with expected results'), ('demo.php', 'the demonstration'),
            ('measure.php', 'the measurement on the real code'), ('sample.php', 'the PHP fragment of the demonstration')]],
        [4.0, 1.5, 10.5], align=['left', 'right', 'left'], size=19)
    d.p('The scanner is not a full parser. It reads the declarations of types, the types of parameters, results, properties '
        'and class constants, the use of types in `new`, `instanceof`, `catch` and casts, and settype() with a constant string. '
        'It is enough to fill the table from a real file.')

    # ------------------------------------------------------------------ tests
    d.h1('Test data and results')
    d.p(f'The tests are in `tests.php`; a tiny runner without PHPUnit compares the expected result with the actual one. There are '
        f'{tests["total"]} checks, {tests["total"] - tests["failed"]} passed and {tests["failed"]} failed. The expected results were written '
        'from the rules of PHP before the run. ' + ctx.ref('tab:groups') + ' shows the groups, and ' + ctx.ref('tab:tests') +
        ' shows selected checks with the expected and the actual result. All checks are in `results/tests.txt`.')
    groups: dict = {}
    for c in tests['checks']:
        groups.setdefault(c['group'], []).append(c['ok'])
    ctx.table(d, 'tab:groups', 'The groups of the tests')
    d.table(['Group', 'What is checked', 'Checks', 'Passed'], [
        [g, text, str(len(v)), str(sum(v))] for (g, v), text in zip(groups.items(), [
            'the 41 records of the static part, their attributes', 'case-insensitive names, integer / double / boolean, gettype, settype, casts',
            'find, resolve, the counters', 'user types, errors of the declarations, stubs, a cycle',
            'read and write, the static part is read-only', 'nullable, union, intersection, DNF and the refused combinations',
            'the matrix of the compatibility, strict and not strict', 'delete, cascade, scope, refused deleting',
            'the ids after the reorganization, the chains', 'the scan of sample.php, links, scopes', 'the types written in the PHP fragments',
            'the errors of the scanner', 'casts, instanceof, new, catch, traits, aliases', 'the other structures, the hash functions'])]
        + [['Total', '', str(tests['total']), str(tests['total'] - tests['failed'])]],
        [4.2, 8.6, 1.6, 1.6], align=['left', 'left', 'right', 'right'], size=19, shade={len(groups)})
    chosen = []
    for prefix in SELECTED:
        match = next((c for c in tests['checks'] if c['case'].startswith(prefix)), None)
        assert match is not None, prefix
        chosen.append(match)
    ctx.table(d, 'tab:tests', 'Selected checks')
    d.table(['Case', 'Expected', 'Actual'], [[short(c['case'], 90), short(c['expected'], 46), short(c['actual'], 46)] for c in chosen],
            [8.0, 4.0, 4.0], align=['left'] * 3, size=17)
    d.after_table()

    # ------------------------------------------------------------------ demo
    d.h1('Demonstration')
    d.p('The command `php docs/lab8/demo.php` prints the table after the initialization ' + f'({demo["init"]["count"]} records)'
        ' and after the scan of `sample.php`, which is given in Appendix B. ' + ctx.ref('tab:sample') + ' shows the user part of the table. '
        'The records of Cache and ?Cache show a forward reference: Circle uses Cache before it is declared, and the record gets '
        'the id 49, which is smaller than the id of ?Cache. The anonymous class of the function probe was added with the scope '
        'of that function and deleted when the function ended, and the table has no record for it. No errors were found.')
    sample = demo['sample']
    ctx.table(d, 'tab:sample', 'The user part of the type table after the scan of sample.php')
    d.table(['Id', 'Name', 'Kind', 'Parent', 'Interfaces or members'],
            [[str(x['id']), f'`{x["name"]}`' if len(x['name']) < 36 else x['name'], x['kind'], flat(x['parent']).replace('App\\Demo\\', ''),
              flat(x['members'] or x['interfaces']).replace('App\\Demo\\', '')] for x in sample['rows']],
            [1.0, 6.4, 2.2, 2.2, 5.6], align=['right', 'left', 'left', 'left', 'left'], size=17)
    d.after_table()
    d.p(ctx.ref('tab:demo_ops') + ' shows the operations on this table, as the program printed them.')
    ctx.table(d, 'tab:demo_ops', 'Operations in the demonstration')
    d.table(['Operation', 'Call', 'Result'], [[o, f'`{c}`' if len(c) < 36 else c, str(v)] for o, c, v in demo['operations']],
            [2.2, 6.0, 8.0], align=['left'] * 3, size=17)
    d.after_table()
    back = demo['backend']
    kinds = ', '.join(f'{n} {k}' for k, n in back['kinds'].items())
    d.p(f'The same scanner read the {back["files"]} files of `app/Enums`, `app/Models` and `app/Models/Concerns` of the Bookshelf '
        f'backend. It found {back["defined"]} user types ({kinds}). Every model extends a class of the framework that is in another '
        f'package, so {len(back["external"])} types (for example Illuminate\\Database\\Eloquent\\Model) stay stubs with `defined = no`, '
        f'as expected. All enums are backed and implement BackedEnum. The scan found {len(back["composite"])} composite types in the '
        'declarations of the models. The table of this scan was reorganized at the end: ' + demo['operations'][-1][2] + '.')

    d.h1('Conclusion')
    d.p(f'In this laboratory work the type table of a translator of PHP (variant 8) was designed and implemented. It is initialized '
        f'with the {builtin_n} built-in types of PHP 8.4 and {predefined_n} predefined classes. The record has the name, the kind, '
        'the size, the links to the parent, the interfaces and the members of a composite type, the scope and the link to the '
        'identifier table. The five operations are separate methods; the static part is read-only. User classes, interfaces, traits '
        'and enums, and the composite types ?T, A|B, A&B and (A&B)|null are added during the translation, and the types of a '
        'block are deleted at its end. The table is a hash table with overflow chains; the measurement on the code of Bookshelf '
        'and of its libraries showed that it needs about 1.45 probes per search, against 97 and 884 for the linear search, and '
        'that the reorganization with a prime number of buckets is needed. The method `accepts` checks the compatibility of types. '
        f'{tests["total"]} tests passed.')


QUESTIONS = [
    ('What requirements must the organization of the tables of a translator and the operations on them meet?',
     ['The search must be fast, because a big part of the translation time is spent on it. A record must take as little memory '
      'as possible, so that big programs fit in memory. A field that cannot have a fixed size is replaced by a pointer: in the '
      'type table a union keeps the list of the ids of its members, not a copy of them. The organization must support the block '
      'structure: the types of a function are deleted when the function ends. The operations must be separate procedures, so '
      'that the rest of the translator does not depend on the structure. The links between the tables must not break, so a '
      'record of the type table keeps its id. The choice is always a compromise between the memory and the speed.']),
    ('Give examples of static and dynamic tables of a translator.',
     ['A static table has a constant content that the language defines: the table of operations, of keywords, of built-in '
      'functions. A dynamic table changes during the translation: the identifiers, the constants, the labels, the user '
      'procedures. The type table is dynamic, because the user classes, interfaces, traits, enums and the composite types are added '
      'while the program is read, but it has a static part: the 18 built-in types of PHP and the 23 predefined classes are written '
      'before the translation and are read-only. For the static part only the search and the reading of an attribute are used.']),
    ('What methods can speed up the search in the static tables of a translator?',
     ['The direct access: the place of a record is computed from the key at once (a perfect hash function, an array indexed by a '
      'code). A hash table with open addressing that is built once and has a small load. The binary search in a table that is '
      'sorted once. For a very small table the linear search is enough. For the static part of the type table (41 records) '
      'any of these is fast; the program keeps it in the same hash table, because the gain of a separate table is about '
      'one probe.']),
    ('By what methods can the search in the dynamic tables of a translator be speeded up?',
     ['The hash addressing with overflow chains or with open addressing; the number of buckets grows when the table is '
      'full (the reorganization). A sorted array with the binary search, if the records are added rarely. A tree (binary, AVL, '
      'red-black), where the search and the adding take a logarithmic time. A table for every scope. A cache of the last '
      'found record. The measurement of this work showed that for the type table the chains with a reorganized number of buckets '
      'need about 1.45 probes, and the binary search needs 7 to 13.']),
    ('Offer several hash functions for a table of names.',
     ['Three functions were implemented and measured on real type names. The sum of the character codes: `h = c1 + c2 + ... + cn`. '
      'The polynomial function: `h = h * 31 + c` for every character. The PJW (ELF) function: `h = (h << 4) + c`, and the high 4 bits '
      'are mixed back into the low bits. The bucket is `h mod M`, where M is a prime number. Other simple functions are the first '
      'and the last letter with the length, the folding of the name into groups of characters, and FNV-1a. Type names are long '
      'and begin with the same namespace (App\\Models\\...), but in the measurement the three functions gave close results '
      'when the number of buckets was a prime number that fits the number of records; the number of buckets mattered more.']),
    ('Formulate the advantages and disadvantages of the different structures of the tables of a translator.',
     ['The unordered table: the simplest, the adding is at the end, but the search is linear. The ordered table: the binary search '
      'is fast, but the adding in the middle moves the records, so it is good for a table that is filled once. The tree: the '
      'search and the adding are logarithmic, but a record has two pointers. The hash table with open addressing: fast and compact, '
      'but the deleting is hard, and it slows down when it is full. The hash table with chains: the deleting is easy and a full '
      'table degrades slowly, but every record has a pointer and a bad function makes long chains. For the type table, where '
      'the types of a block are deleted and the ids must not change, the chains are the best.']),
]


def write_answers(d, ctx) -> None:
    d.h1('Answers to the control questions')
    for number, (question, paragraphs) in enumerate(QUESTIONS, 1):
        d.p(f'{number}. {question}', indent=0, keep_next=True)
        for paragraph in paragraphs:
            d.p(paragraph)


def write_appendix(d, ctx, r: dict) -> None:
    d.h1('Appendix A. Program listing', page_break=True)
    d.p('The text of the files of the type table, as they are in the repository, with the numbers of the lines (the blank lines are '
        'left out). A line that is too long for the page is continued on the next line. The files `Scanner.php`, `Alternatives.php`, '
        '`tests.php`, `demo.php` and `measure.php` are in the folder `docs/lab8` and are not repeated here.')
    for number, (path, start, end, note) in enumerate(LISTING, 1):
        total = line_count(path)
        shown = f'lines {start}-{end} of {total}' if end or start > 1 else f'{total} lines'
        d.h2(f'A.{number} {path} ({shown})')
        d.p(note, keep_next=True)
        d.code(lines_of(path, start, end), size=14)
    d.h1('Appendix B. The fragment of PHP of the demonstration', page_break=True)
    d.p('The file `sample.php`. The program translates its declarations into the type table (`php docs/lab8/demo.php`).')
    d.code(lines_of('sample.php'), size=14)
