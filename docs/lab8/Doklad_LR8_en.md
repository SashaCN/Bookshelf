# Presentation for Laboratory Work 8 (Bookshelf), English version

A spoken text for 5-6 minutes, in simple English (about B1 level). Topic: "Organization of tables in translators and operations on them". Variant 8: the type table of a PHP translator and its initialization. Why this table: in the manual, items 1-6 are tables for a translator of C, and items 7-12 are for PHP. Item 8 is "the type table and its initialization" for PHP. The other five tables (identifiers, constants, operations, labels, procedures) are not implemented; the report mentions them only as tables that point to the records of the type table. This work has a program, so there is a short live demo at the end.

The presentation follows the pages of the report `docs/lab8/Zvit_LR8_Bookshelf.docx`. The page numbers are approximate (the report was built without an export through Word: about 14 pages of text and about 13 pages of appendices). If the pages move, use the name of the section or the table.

## Route: page by page

| Page | What is on it | What I say |
|---|---|---|
| 1 | Title page | The topic, variant 8 |
| 2 | Objective, Task, Theoretical background | Why the type table, static and dynamic parts |
| 3 | Constructs of PHP, Table 1 | What defines and what uses types |
| 4-5 | Initialization, Table 2 | 18 built-in types and 23 predefined classes, why `resource`, why `integer` is not a type |
| 6 | Figure 1 (landscape page) | The record and the links with other tables |
| 7 | Table 3, Operations, Table 4 | The fields, the five operations |
| 8-9 | Method of organization, Tables 5-6 | The measurement of four methods on the code of Bookshelf |
| 10 | Figure 2 (landscape page), "The chosen method" | Hashing with chains and why |
| 11 | Compatibility of types, Figure 3, Table 7 | The rules of `accepts` |
| 11-12 | Scopes, deleting and reorganization, The program | Deleting a scope, reorganization, files |
| 12-13 | Test data and results, Tables 9-10 | 277 tests |
| 13-14 | Demonstration, Tables 11-12 | `sample.php` and the real models |
| 14 | Conclusion | The summary |
| 15 | Answers to the 6 control questions | Just turn the page |
| 16-27 | Appendix A | The text of `Hash.php`, `ChainTable.php`, `TypeTable.php` |
| 28 | Appendix B | `sample.php` |

---

## Part 1. The presentation

**Page 1: title page.**

Good afternoon. This is laboratory work eight, the organization of tables in translators. Our variant is number eight: the type table of a PHP translator and its initialization. It is the second item of the list for PHP, so we build one table, but in depth. The language is PHP, because the backend of Bookshelf is written in it.

**Pages 2-3: theory, Table 1.**

PHP has a potentially unlimited number of types, because every class, interface, trait and enum is a type. So the information about a type is in a record of the type table, and the other tables keep the number of that record. The table is dynamic: user types are added during the translation. But it has a static part, the built-in types, which is filled before the translation. For the static part only the search and the reading of an attribute are used. Table 1 lists the constructs of PHP: class declarations, the types of parameters and results, `?T`, `A|B`, `A&B`, `(A&B)|null`, `instanceof`, `new`, `catch`, casts and `settype`.

**Pages 4-5: initialization, Table 2.**

The table starts with 18 built-in types of PHP 8.4: `int`, `float`, `string`, `bool`, `true`, `false`, `null`, `array`, `object`, `callable`, `iterable`, `mixed`, `void`, `never`, `self`, `static`, `parent` and `resource`. It also has 23 predefined classes and interfaces, for example `Exception`, `Closure`, `Traversable` and `Stringable`, because the checks of compatibility need them. A few decisions. `resource` is there, because `gettype` can return it, but it cannot be written in a declaration. The names `integer`, `double` and `boolean` are not types. They are the names that `gettype` returns; `function f(integer $x)` means a class named integer. So the search does not find them, and a separate method `alias` serves `gettype`, `settype` and casts. Type names are case-insensitive: `INT` is `int`. A trait is a record, but it is not a type of a declaration.

**Pages 6-7: Figure 1, Tables 3 and 4.**

This is the record of the type table: the number, the name, the kind, the size, whether it can be used in a declaration, the static part flag, the parent, the interfaces, the traits, the members of a composite type, the scope and the link to the identifier table. The tables of identifiers, constants, procedures and operations point to the number of a type record. The number never changes while the record lives, also after the reorganization. The operations are separate methods: search `find`, adding `add`, `union` and `nullable`, reading and writing an attribute, deleting, reorganization, and also the check of compatibility. If a class is mentioned before its declaration, a stub with the same number is made, and the declaration completes it.

**Pages 8-10: the method, Tables 5-6, Figure 2.**

We compared four methods on real code. The scanner read 150 files of the project (set A, 191 types in the table) and 10676 files of the libraries without tests (set B, 9453 types). Every type name in a declaration is one search. The linear search needs 97 and 884 probes. The binary search needs 6.9 and 12.7 probes, but one adding moves 35 and 434 records. The open addressing needs 1.45 and 1.12 probes, the fewest, but the array must be half empty, so it is 2.7 and 3.6 times bigger, and deleting needs marks. Hashing with chains and a prime number of buckets needs 1.45 probes on both sets. Without the reorganization, with 61 buckets, set B needs 122 probes. So we chose hashing with chains and the PJW function. The reasons: the table is dynamic, the types of a block are deleted, the records do not move, the numbers are stable.

**Pages 11-12: compatibility, scopes, the program.**

The type table answers the question: may a value of type A be used where type B is required? The rules: `int` fits `float`, `null` fits `?T`, a class fits its parent and its interface, `never` fits everything, everything fits `mixed` except `void`. Types in PHP are global, but a class inside a function and an anonymous class live only while the function runs. The scanner gives such a type the label of the function and deletes the types of that label when the function ends, with the composite types that use them. The reorganization builds the chains again for a new prime number of buckets, and the numbers stay the same.

**Pages 12-14: tests, demonstration, conclusion.**

There are 277 tests, and all of them passed: initialization, names and aliases, search, adding, composite types, the matrix of compatibility, deleting, reorganization and the scanner. The expected results were written from the rules of PHP before the run. In the demonstration, after `sample.php` the table has 58 records, and the anonymous class is deleted at the end of its function. On the real backend: 23 files, 23 types (14 classes, 8 enums, 1 trait), and 12 types from the libraries stay stubs. In conclusion: the type table is initialized with all built-in types, the operations are implemented, and the method is justified by a measurement.

---

## Part 2. Live demo (up to 1 minute)

Everything from the root of the repository. No network is needed.

1. All tests:
   ```
   php docs/lab8/tests.php | tail -20
   ```
   Show the last line: `Total: 277 checks, 277 passed, 0 failed`.
2. The table after the initialization and after `sample.php`:
   ```
   php docs/lab8/demo.php | head -60
   ```
   Show the 41 records, then the user types, `Cache` with an id smaller than `?Cache` (a forward reference), "the end of a block deleted".
3. The operations and the real backend:
   ```
   php docs/lab8/demo.php | sed -n '/== 3/,$p'
   ```
   Show `accepts` (`int to float yes`, `string to int no / yes`), the deleting of `?Status`, the reorganization and the 23 types of the models.
4. If someone asks about the measurement (it takes about a minute):
   ```
   php docs/lab8/measure.php
   ```
