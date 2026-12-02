# Відповіді на контрольні питання, лабораторна робота 8 (Bookshelf)

# Answers to the control questions, laboratory work 8 (Bookshelf)

Це 6 контрольних питань із методички. Варіант 8: таблиця типів транслятора мови PHP, тому всі відповіді спираються на неї. Кожна відповідь коротка: її можна сказати вголос за хвилину. Під питанням є українська версія, англійська версія (рівень B1) і підказка, що показати у звіті `Zvit_LR8_Bookshelf.docx` (номери сторінок орієнтовні) чи в програмі.

These are the 6 control questions from the methodology. Variant 8 is the type table of a PHP translator, so all answers rely on it. Every answer is short: you can say it aloud in about one minute. Under each question there is a Ukrainian version, an English version (B1 level) and a hint about what to show in the report `Zvit_LR8_Bookshelf.docx` (the page numbers are approximate) or in the program.

---

## 1. Яким вимогам повинні задовольняти організація таблиць транслятора й реалізація операцій роботи з ними?

## 1. What requirements must the organization of the tables of a translator and the operations on them meet?

**Українською.** Пошук має бути швидким, бо на нього йде значна частина часу трансляції. Запис має займати мінімум пам'яті: поле, яке не має фіксованого розміру, замінюють покажчиком. У таблиці типів об'єднання `A|B` зберігає список номерів своїх складників, а не їх копії. Організація має підтримувати блокову структуру: типи функції видаляються, коли функція закінчилась. Операції (пошук, додавання, читання й запис атрибута, видалення, реорганізація) роблять окремими методами, щоб решта транслятора не залежала від структури. Зв'язки між таблицями не повинні ламатися, тому запис типу має незмінний номер. Вибір завжди компроміс між пам'яттю й швидкістю.

**In English.** The search must be fast, because a big part of the translation time is spent on it. A record must take as little memory as possible: a field that has no fixed size is replaced by a pointer. In the type table a union `A|B` keeps a list of the numbers of its members, not copies of them. The organization must support the block structure: the types of a function are deleted when the function ends. The operations (search, adding, reading and writing an attribute, deleting, reorganization) are made as separate methods, so that the rest of the translator does not depend on the structure. The links between the tables must not break, so a type record keeps its number. The choice is always a compromise between memory and speed.

**Що показати / What to show:** теорія, с. 2; поля запису й рис. 1, с. 6-7; операції, табл. 4 / theory, p. 2; the fields and Figure 1, pp. 6-7; the operations, Table 4.

---

## 2. Наведіть приклади статичних і динамічних таблиць транслятора.

## 2. Give examples of static and dynamic tables of a translator.

**Українською.** Статичні мають постійний вміст, який задає мова: таблиця операцій, ключових слів, вбудованих функцій. Динамічні змінюються під час трансляції: ідентифікаторів, констант, міток, користувацьких процедур. Таблиця типів динамічна, бо класи, інтерфейси, трейти, enum і складені типи (`?T`, `A|B`, `A&B`) додаються, поки читається програма. Але в ній є статична частина: 18 вбудованих типів PHP і 23 предвизначені класи записано до початку трансляції, вони тільки для читання. Для статичної частини є лише пошук і читання атрибута.

**In English.** Static tables have a constant content that the language defines: the table of operations, of keywords, of built-in functions. Dynamic tables change during the translation: identifiers, constants, labels, user procedures. The type table is dynamic, because classes, interfaces, traits, enums and composite types (`?T`, `A|B`, `A&B`) are added while the program is read. But it has a static part: the 18 built-in types of PHP and the 23 predefined classes are written before the translation and are read-only. For the static part only the search and the reading of an attribute are used.

**Що показати / What to show:** табл. 2 (с. 4-5), `php docs/lab8/demo.php | head -45` (41 запис), спроба запису в `int` у тесті «the static part is read-only» / Table 2 (pp. 4-5), the first 45 lines of the demo (41 records), the test "the static part is read-only".

---

## 3. Які методи прискорення пошуку можна ефективно використовувати для статичних таблиць транслятора?

## 3. What methods can speed up the search in the static tables of a translator?

**Українською.** Прямий доступ: місце запису обчислюють із ключа відразу (досконала хеш-функція, масив за кодом). Хеш-таблиця з відкритою адресацією, яку побудували один раз і яка має малий коефіцієнт заповнення. Двійковий пошук у таблиці, відсортованій один раз. Для дуже малої таблиці вистачає лінійного пошуку. Для статичної частини таблиці типів (41 запис) підійде будь-що з цього. У програмі вона лежить у тій самій хеш-таблиці, бо виграш від окремої таблиці приблизно одна проба.

**In English.** The direct access: the place of a record is computed from the key at once (a perfect hash function, an array indexed by a code). A hash table with open addressing that is built once and has a small load. The binary search in a table that is sorted once. For a very small table the linear search is enough. For the static part of the type table (41 records) any of these works. In the program it is in the same hash table, because the gain of a separate table is about one probe.

**Що показати / What to show:** порівняння методів, табл. 5-6 (с. 8-9) / the comparison of the methods, Tables 5-6 (pp. 8-9).

---

## 4. Якими методами можна прискорити пошук у динамічних таблицях транслятора?

## 4. By what methods can the search in the dynamic tables of a translator be speeded up?

**Українською.** Хеш-адресація з ланцюжками переповнення або з відкритою адресацією; кількість кошиків збільшують, коли таблиця наповнилась (реорганізація). Відсортований масив із двійковим пошуком, якщо записи додають рідко. Дерево (двійкове, AVL, червоно-чорне): пошук і додавання за логарифмічний час. Окрема таблиця для кожної області видимості. Кеш останнього знайденого запису. У нашому вимірюванні на коді Bookshelf хеш з ланцюжками після реорганізації дає близько 1,45 проби на пошук, двійковий пошук 6,9 і 12,7 проби, лінійний 97 і 884.

**In English.** Hash addressing with overflow chains or with open addressing; the number of buckets grows when the table is full (reorganization). A sorted array with the binary search, if records are added rarely. A tree (binary, AVL, red-black): search and adding take a logarithmic time. A separate table for every scope. A cache of the last found record. In our measurement on the code of Bookshelf the hash table with chains gives about 1.45 probes per search after the reorganization, the binary search 6.9 and 12.7, the linear search 97 and 884.

**Що показати / What to show:** табл. 5-6 (с. 8-9) і текст під ними; `php docs/lab8/measure.php` / Tables 5-6 (pp. 8-9) and the text under them; `php docs/lab8/measure.php`.

---

## 5. Запропонуйте декілька хеш-функцій для таблиці імен.

## 5. Offer several hash functions for a table of names.

**Українською.** Реалізовано й виміряно три. Сума кодів символів: `h = c1 + c2 + ... + cn`. Поліноміальна: `h = h * 31 + c` для кожного символа. PJW (ELF): `h = (h << 4) + c`, а старші 4 біти домішують у молодші. Номер кошика це `h mod M`, де M просте. Є й інші: перша й остання літера з довжиною, згортання імені групами символів, FNV-1a. Імена типів довгі й починаються з однакового простору імен (`App\Models\...`). У вимірюванні після реорганізації три функції дали близькі результати (1,33-1,79 проби), важливішою виявилась кількість кошиків (61 кошик на наборі B дає 122 проби). PJW дала однаковий результат на обох наборах, тому її й обрано.

**In English.** Three functions were implemented and measured. The sum of the character codes: `h = c1 + c2 + ... + cn`. The polynomial function: `h = h * 31 + c` for every character. PJW (ELF): `h = (h << 4) + c`, and the high 4 bits are mixed back into the low bits. The bucket is `h mod M`, where M is a prime number. Others: the first and the last letter with the length, folding the name into groups of characters, FNV-1a. Type names are long and start with the same namespace (`App\Models\...`). In the measurement, after the reorganization, the three functions gave close results (1.33 to 1.79 probes), and the number of buckets mattered more (61 buckets on set B give 122 probes). PJW gave the same result on both sets, so it was chosen.

**Що показати / What to show:** `src/Hash.php` (додаток A), рядки хеш-функцій у табл. 5-6; тест `pjw('ab') = (97 << 4) + 98` / `src/Hash.php` (Appendix A), the hash rows in Tables 5-6; the test `pjw('ab') = (97 << 4) + 98`.

---

## 6. Сформулюйте переваги й недоліки різних структур таблиць транслятора.

## 6. Formulate the advantages and disadvantages of the different structures of the tables of a translator.

**Українською.** Неупорядкована таблиця: найпростіша, додавання в кінець, але пошук лінійний. Впорядкована: двійковий пошук швидкий, але додавання всередину зсуває записи, тож вона добра для таблиці, що заповнюється один раз. Дерево: пошук і додавання логарифмічні, але запис має два покажчики. Хеш із відкритою адресацією: швидкий і компактний, але видалення складне, а повна таблиця гальмує; в нашому вимірюванні вона потребує у 2,7-3,6 раза більше місць. Хеш з ланцюжками: видалення легке, повна таблиця деградує повільно, але кожен запис має покажчик, а погана функція дає довгі ланцюжки. Для таблиці типів, де типи блока видаляються, а номери мають бути стабільні, найкращі ланцюжки.

**In English.** The unordered table: the simplest, the adding is at the end, but the search is linear. The ordered table: the binary search is fast, but the adding in the middle moves records, so it is good for a table that is filled once. The tree: search and adding are logarithmic, but a record has two pointers. The hash table with open addressing: fast and compact, but deleting is hard and a full table slows down; in our measurement it needs 2.7 to 3.6 times more places. The hash table with chains: deleting is easy and a full table degrades slowly, but every record has a pointer, and a bad function makes long chains. For the type table, where the types of a block are deleted and the numbers must stay stable, the chains are the best.

**Що показати / What to show:** «The chosen method» і рис. 2 (с. 10), табл. 5-6 / "The chosen method" and Figure 2 (p. 10), Tables 5-6.
