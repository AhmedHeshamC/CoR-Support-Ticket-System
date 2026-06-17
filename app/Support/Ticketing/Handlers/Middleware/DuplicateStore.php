<?php

namespace App\Support\Ticketing\Handlers\Middleware;

/**
 * Backing store for the duplicate detector. Decouples the handler from how
 * seen-descriptions are kept, so an in-memory store can be swapped for a
 * persistent one (e.g. cache) when duplicate detection must survive across
 * requests.
 */
interface DuplicateStore
{
    public function has(string $description): bool;

    public function add(string $description): void;
}
