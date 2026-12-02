<?php

declare(strict_types=1);

namespace App\Demo;

use Countable;
use DateTimeInterface as Moment;
use Stringable;

enum Status: string
{
    case Want = 'want';
    case Reading = 'reading';

    public function label(): string
    {
        return (string) $this->value;
    }
}

interface Shape extends Countable
{
    public function area(): float;
}

trait Loggable
{
    private ?string $last = null;
}

abstract class Base implements Shape, Stringable
{
    use Loggable;

    public const string VERSION = '1.0';
    protected int|string $id = 0;
    public ?Moment $created = null;

    abstract public function name(): string;

    public function __toString(): string
    {
        return $this->name();
    }
}

final class Circle extends Base
{
    public function __construct(private readonly float $r = 1.0, private ?Cache $cache = null)
    {
    }

    public function name(): string
    {
        return 'circle';
    }

    public function area(): float
    {
        return M_PI * $this->r ** 2;
    }

    public function count(): int
    {
        return 1;
    }

    public function same(self|Cache|null $other): static
    {
        return $this;
    }
}

class Cache
{
    public function both((Shape&Countable)|null $x, Shape&Stringable $y): iterable|bool
    {
        return $x instanceof Circle ? [$x] : false;
    }
}

function total(Shape ...$shapes): float|int
{
    $sum = 0;
    foreach ($shapes as $s) {
        $sum += $s->area();
    }
    settype($sum, 'float');
    return (int) $sum;
}

function probe(mixed $value): string
{
    try {
        $local = new class () extends Cache implements Countable {
            public function count(): int
            {
                return 0;
            }
        };
        return gettype($value) . (string) ($local instanceof Countable);
    } catch (\InvalidArgumentException | \TypeError $e) {
        return '';
    }
}

$fn = fn (int|float $n): ?Status => $n > 1 ? Status::Want : null;
