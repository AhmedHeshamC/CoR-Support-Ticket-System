<?php

namespace App\Support\Ticketing\Handlers\Middleware;

/**
 * In-memory seen-description store. Lives for the lifetime of a single chain
 * instance — sufficient for unit tests and single-run scripts, but state is
 * lost across requests. Use a persistent DuplicateStore (e.g. CacheDuplicateStore)
 * for HTTP request spans.
 */
class MemoryDuplicateStore implements DuplicateStore
{
    /** @var string[] */
    private array $items = [];

    public function has(string $description): bool
    {
        return in_array($description, $this->items, true);
    }

    public function add(string $description): void
    {
        $this->items[] = $description;
    }
}
