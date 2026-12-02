"""The figures of the report on laboratory work 8 (drawn with Pillow): python3 docs/lab8/figures.py"""

from __future__ import annotations

import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'tools'))

from diagram import BLUE, GREEN, GREY, LIGHT, RED, WHITE, YELLOW, Canvas  # noqa: E402

OUT = HERE / 'figures'
LINE = 21  # height of one field line


def pjw(key: str) -> int:
    """The same function as Hash::pjw in src/Hash.php."""
    h = 0
    for ch in key.encode():
        h = ((h << 4) + ch) & 0xFFFFFFFF
        high = h & 0xF0000000
        if high:
            h ^= high >> 24
        h &= ~high & 0xFFFFFFFF
    return h


def box(c: Canvas, x: float, y: float, w: float, title: str, note: str, fields: list, fill: str, dashed: bool = False) -> tuple:
    """A table drawn as a box: the title, a short note and the list of fields. Returns (x, y, w, h)."""
    h = 58 + LINE * len(fields) + 8
    c.rect(x, y, w, h, WHITE, 'black', 2, 6)
    c.rect(x, y, w, 50, fill, 'black', 2, 6)
    c.text(x + w / 2, y + 16, title, 18, bold=True)
    c.text(x + w / 2, y + 36, note, 14, italic=True)
    for i, field in enumerate(fields):
        c.text(x + 12, y + 58 + LINE * i + LINE / 2, field, 14.5, mono=True, anchor='lm', align='left')
    return x, y, w, h


def label(c: Canvas, x: float, y: float, text: str) -> None:
    width = c.measure(text, 14) + 8
    c.rect(x - width / 2, y - 10, width, 20, WHITE, None, 0, 0)
    c.text(x, y, text, 14)


def record_and_links() -> Path:
    c = Canvas(1100, 720)
    fields = [
        'id            number, never changes', 'name, key     as written / lower case', 'kind          scalar compound special',
        '              relative runtime class', '              interface trait enum', '              nullable union intersection',
        'size          bytes, or variable', 'declarable    may be used in a declaration', 'builtin       static part, read-only',
        'parent        -> Type  (extends)', 'interfaces[]   -> Type  (implements)', 'traits[]       -> Type  (use)',
        'members[]     -> Type  (parts of ?T, A|B, A&B)', 'scope         "" or the block of a local class',
        'ident         -> Identifier  (the class name)', 'defined, nullable, props, line, modifiers']
    tx, ty, tw = 330, 120, 440
    t = box(c, tx, ty, tw, 'Type table', 'hash, overflow chains; one record = one type', fields, GREY)
    ident = box(c, 20, 40, 270, 'Identifier table', 'not implemented here', ['name', 'kind', 'type        -> Type', 'ref         -> Type'], BLUE)
    const = box(c, 810, 40, 270, 'Constant table', 'not implemented here', ['name, value', 'type        -> Type'], YELLOW)
    proc = box(c, 20, 470, 270, 'Procedure table', 'not implemented here', ['name', 'params[]    -> Type', 'returns[]   -> Type'], GREEN)
    ops = box(c, 810, 470, 270, 'Operation table', 'not implemented here', ['lexeme, priority', 'operands[]  -> Type', 'result      -> Type'], RED)

    def link(points: list, text: str, at: tuple, head: str = 'end') -> None:
        c.arrow(points, 2, head)
        label(c, at[0], at[1], text)

    link([(290, 130), (310, 130), (310, 175), (tx, 175)], 'type, ref / ident', (200, 205), head='both')
    link([(810, 100), (790, 100), (790, 175), (tx + tw, 175)], 'type', (790, 140))
    link([(290, 500), (310, 500), (310, 440), (tx, 440)], 'params, returns', (200, 470))
    link([(810, 500), (790, 500), (790, 440), (tx + tw, 440)], 'operands, result', (940, 455))
    # the links inside the table
    c.arrow([(tx + tw, 255), (tx + tw + 30, 255), (tx + tw + 30, 235), (tx + tw, 235)], 2)
    c.text(tx + tw + 36, 245, 'parent,\ninterfaces,\nmembers', 13, anchor='lm', align='left')
    c.text(550, 700, 'A pointer is the number (id) of a record of another table. The id never changes while the record lives.', 14, italic=True, anchor='mb')
    return c.save(OUT / 'record_and_links.png')


def organization() -> Path:
    c = Canvas(1100, 520)
    c.text(40, 24, 'Type table: 7 buckets, PJW hash of the lower-case name (the real values of the program)', 17, bold=True, anchor='lm', align='left')
    names = ['int', 'float', 'string', 'bool', 'array', 'object', 'mixed', 'null', 'exception', 'app\\models\\book', 'app\\models\\user',
             'app\\enums\\bookstatus', 'stringable', '?int']
    buckets: list = [[] for _ in range(7)]
    for name in names:
        buckets[pjw(name) % 7].insert(0, name)  # a new record goes to the head of its chain
    for b, chain in enumerate(buckets):
        y = 56 + b * 62
        c.rect(30, y, 60, 42, GREY, 'black', 2, 4)
        c.text(60, y + 21, f'[{b}]', 16, mono=True)
        px = 90
        for name in chain:
            c.arrow([(px, y + 21), (px + 26, y + 21)], 2)
            width = max(70, c.measure(name, 14, mono=True) + 20)
            c.rect(px + 26, y, width, 42, WHITE, 'black', 2, 4)
            c.text(px + 26 + width / 2, y + 21, name, 14, mono=True)
            px += 26 + width
        c.text(px + 8, y + 21, '-', 16, anchor='lm', align='left')
    c.box_text(790, 56, 290, 120, 'Search: take the key in lower case, compute the bucket with the hash, then compare the keys along the chain.', LIGHT, 15, radius=6)
    c.box_text(790, 190, 290, 120, 'Deleting a block: the types of the block and the composite types that use them are cut out of their chains. Other records keep their ids.', LIGHT, 15, radius=6)
    c.box_text(790, 324, 290, 120, 'Reorganization: a new prime number of buckets (not fewer than 61, about one per record), all chains are built again.', LIGHT, 15, radius=6)
    c.text(550, 505, 'A new record goes to the head of its chain.', 14, italic=True, anchor='mb')
    return c.save(OUT / 'organization.png')


def compatibility() -> Path:
    c = Canvas(1100, 580)

    def node(x: float, y: float, text: str, w: float = 110, fill: str = WHITE) -> tuple:
        c.box_text(x, y, w, 38, text, fill, 16, mono=True, radius=6, pad=4)
        return x, y, w

    mixed = node(430, 20, 'mixed', 240, GREY)
    # the second row: the types that accept
    obj = node(40, 150, 'object')
    itr = node(200, 150, 'iterable')
    cal = node(370, 150, 'callable')
    flt = node(540, 150, 'float')
    bol = node(700, 150, 'bool')
    nul = node(860, 150, '?T', 110, YELLOW)
    # the third row
    nodes = {}
    nodes['base'] = node(40, 280, 'Base (class)', 150)
    nodes['arr'] = node(210, 280, 'array')
    nodes['gen'] = node(350, 280, 'Generator', 120)
    nodes['clo'] = node(500, 280, 'Closure', 110)
    nodes['int'] = node(630, 280, 'int', 80)
    nodes['true'] = node(740, 280, 'true', 80)
    nodes['false'] = node(840, 280, 'false', 80)
    nodes['null'] = node(950, 280, 'null', 100, YELLOW)
    circ = node(40, 400, 'Circle', 150)
    never = node(330, 440, 'never: fits every type', 440, GREY)
    # arrows from the lower type to the type that accepts it (a value of the lower one may go there)
    for x in (95, 255, 405):
        pass
    c.polyline([(95, 100), (915, 100)], 2)
    c.arrow([(550, 100), (550, 58)], 2)
    for top in (95, 255, 425, 595, 755, 915):
        c.polyline([(top, 150), (top, 100)], 2)
    c.arrow([(115, 280), (115, 188)], 2)           # class to object
    label(c, 115, 235, 'class')
    c.arrow([(115, 400), (115, 318)], 2)           # Circle to Base
    label(c, 115, 360, 'extends')
    c.arrow([(265, 280), (265, 188)], 2)           # array to iterable
    c.arrow([(390, 280), (270, 188)], 2)           # Generator to iterable
    label(c, 345, 235, 'Traversable')
    c.arrow([(555, 280), (430, 188)], 2)           # Closure to callable
    c.arrow([(670, 280), (595, 188)], 2)           # int to float
    label(c, 650, 230, 'strict mode')
    c.arrow([(780, 280), (755, 188)], 2)           # true to bool
    c.arrow([(880, 280), (780, 188)], 2)           # false to bool
    c.arrow([(1000, 280), (930, 188)], 2)          # null to ?T
    c.arrow([(690, 280), (900, 188)], 2, dash=(6, 4))  # T to ?T (dashed)
    label(c, 795, 234, 'T')
    c.text(40, 520, 'An arrow goes from the type of the value to the type that accepts it. The type "never" fits every type, "mixed" accepts every value except void.', 14, italic=True, anchor='lm', align='left')
    c.text(40, 548, 'A class also fits its parent classes and the interfaces of the whole chain (Circle to Base and to Shape).', 14, italic=True, anchor='lm', align='left')
    return c.save(OUT / 'compatibility.png')


if __name__ == '__main__':
    print(record_and_links(), organization(), compatibility(), sep='\n')
