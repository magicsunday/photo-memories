<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Support;

use InvalidArgumentException;

/**
 * In-memory cache for objects keyed by string.
 *
 * @template TValue of object
 */
final class ObjectCache
{
    /**
     * @var array<string, TValue>
     */
    private array $store = [];

    /** @param class-string<TValue> $valueType */
    public function __construct(private readonly string $valueType)
    {
    }

    /** @return TValue|null */
    public function get(string $key): ?object
    {
        return $this->store[$key] ?? null;
    }

    /** @param TValue $value */
    public function set(string $key, object $value): void
    {
        if (!$value instanceof $this->valueType) {
            throw new InvalidArgumentException('Cannot cache a value of an incompatible type.');
        }

        $this->store[$key] = $value;
    }
}
