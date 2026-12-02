<?php

declare(strict_types=1);

namespace Lab8;

/**
 * The other ways to organize a name table, for the measurement only (measure.php). Each one counts the compared keys
 * (probes) of every search and the moved or written places (moves) of every adding.
 */
interface NameTable
{
    public function add(string $key): void;

    public function find(string $key): bool;

    public function stats(): array;
}

/** Unordered table: a list, the new key at the end, a linear search. */
final class LinearList implements NameTable
{
    private array $keys = [];
    private int $probes = 0;
    private int $searches = 0;
    private int $moves = 0;

    public function add(string $key): void
    {
        $this->keys[] = $key;
        $this->moves++;
    }

    public function find(string $key): bool
    {
        $this->searches++;
        foreach ($this->keys as $k) {
            $this->probes++;
            if ($k === $key) {
                return true;
            }
        }
        return false;
    }

    public function stats(): array
    {
        return ['searches' => $this->searches, 'probes' => $this->probes, 'moves' => $this->moves];
    }
}

/** Ordered table: an array sorted by the key, the binary search; adding in the middle moves the tail. */
final class SortedList implements NameTable
{
    private array $keys = [];
    private int $probes = 0;
    private int $searches = 0;
    private int $moves = 0;

    public function add(string $key): void
    {
        [$at] = $this->locate($key, false);
        $this->moves += count($this->keys) - $at + 1;
        array_splice($this->keys, $at, 0, [$key]);
    }

    public function find(string $key): bool
    {
        $this->searches++;
        return $this->locate($key, true)[1];
    }

    /** @return array{int,bool} the place of the key (or where it must be inserted) and whether it is there */
    private function locate(string $key, bool $count): array
    {
        $low = 0;
        $high = count($this->keys) - 1;
        while ($low <= $high) {
            $mid = intdiv($low + $high, 2);
            $count && $this->probes++;
            $cmp = strcmp($key, $this->keys[$mid]);
            if ($cmp === 0) {
                return [$mid, true];
            }
            $cmp < 0 ? $high = $mid - 1 : $low = $mid + 1;
        }
        return [$low, false];
    }

    public function stats(): array
    {
        return ['searches' => $this->searches, 'probes' => $this->probes, 'moves' => $this->moves];
    }
}

/** Hashing with open addressing (linear probing). The array doubles when it is more than half full. */
final class OpenTable implements NameTable
{
    private array $slots;
    private int $size;
    private int $used = 0;
    private int $probes = 0;
    private int $searches = 0;
    private int $moves = 0;

    public function __construct(private string $hash = 'pjw', int $size = 61)
    {
        $this->size = $size;
        $this->slots = array_fill(0, $size, null);
    }

    public function add(string $key): void
    {
        if (($this->used + 1) * 2 > $this->size) {
            $this->grow();
        }
        $this->place($key);
        $this->used++;
    }

    public function find(string $key): bool
    {
        $this->searches++;
        for ($i = Hash::bucket($this->hash, $key, $this->size); $this->slots[$i] !== null; $i = ($i + 1) % $this->size) {
            $this->probes++;
            if ($this->slots[$i] === $key) {
                return true;
            }
        }
        $this->probes++;
        return false;
    }

    private function place(string $key): void
    {
        $i = Hash::bucket($this->hash, $key, $this->size);
        while ($this->slots[$i] !== null) {
            $i = ($i + 1) % $this->size;
        }
        $this->slots[$i] = $key;
        $this->moves++;
    }

    private function grow(): void
    {
        $old = array_filter($this->slots, fn ($k) => $k !== null);
        $this->size = ChainTable::nextPrime($this->size * 2);
        $this->slots = array_fill(0, $this->size, null);
        foreach ($old as $key) {
            $this->place($key);
        }
    }

    public function stats(): array
    {
        return ['searches' => $this->searches, 'probes' => $this->probes, 'moves' => $this->moves,
            'size' => $this->size, 'load' => round($this->used / $this->size, 2)];
    }
}

/** Hashing with overflow chains: the table of the lab (ChainTable). */
final class ChainedNames implements NameTable
{
    private ChainTable $chain;

    public function __construct(string $hash = 'pjw', int $buckets = 61)
    {
        $this->chain = new ChainTable($hash, $buckets);
    }

    public function add(string $key): void
    {
        $this->chain->add($key, []);
    }

    public function find(string $key): bool
    {
        return $this->chain->find($key) !== null;
    }

    /** One bucket for each record, as TypeTable::reorganize() does: the first prime number that is not less than the count. */
    public function reorganize(): void
    {
        $this->chain->reorganize(ChainTable::nextPrime(max(61, $this->chain->count())));
    }

    public function stats(): array
    {
        return ['searches' => $this->chain->searches, 'probes' => $this->chain->probes, 'moves' => $this->chain->count()]
            + ['buckets' => $this->chain->bucketCount()];
    }
}
