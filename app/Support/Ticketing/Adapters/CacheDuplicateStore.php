<?php

namespace App\Support\Ticketing\Adapters;

use App\Support\Ticketing\Handlers\Middleware\DuplicateStore;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Cache-backed duplicate store. Persists seen-descriptions across requests so
 * the duplicate detector actually fires over HTTP. Entries TTL out to avoid
 * unbounded growth.
 */
class CacheDuplicateStore implements DuplicateStore
{
    public function __construct(
        private Cache $cache,
        private string $prefix = 'ticket:dup:',
        private int $ttlSeconds = 3600,
    ) {}

    public function has(string $description): bool
    {
        return $this->cache->has($this->key($description));
    }

    public function add(string $description): void
    {
        $this->cache->put($this->key($description), true, $this->ttlSeconds);
    }

    private function key(string $description): string
    {
        return $this->prefix.hash('sha256', $description);
    }
}
