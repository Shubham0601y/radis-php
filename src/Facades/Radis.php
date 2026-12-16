<?php

declare(strict_types=1);

namespace Radis\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static mixed set(string $key, mixed $value, int $ttl = 0)
 * @method static mixed get(string $key)
 * @method static ?array getWithMetadata(string $key)
 * @method static bool del(string $key)
 * @method static bool delete(string $key)
 * @method static bool exists(string $key)
 * @method static string type(string $key)
 * @method static ?int ttl(string $key)
 * @method static bool persist(string $key)
 * @method static bool rename(string $key, string $newKey)
 * @method static bool copy(string $key, string $newKey)
 * @method static bool mset(array $values, int $ttl = 0)
 * @method static array mget(array $keys)
 * @method static int mdel(array $keys)
 * @method static bool expireMultiple(array $keys, int $ttl)
 * @method static array entries()
 */
class Radis extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Radis\Radis::class;
    }
}