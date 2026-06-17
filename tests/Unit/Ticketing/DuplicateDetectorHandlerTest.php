<?php

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\Middleware\MemoryDuplicateStore;
use App\Support\Ticketing\Ticket;

it('flags a repeated description and still routes normally', function () {
    $chain = ChainBuilder::make()->withDuplicate()->basic()->engineering()->management()->build();

    $first  = new Ticket('T800', 'A', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    $second = new Ticket('T801', 'B', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    $chain->handle($first);
    $chain->handle($second);

    expect($first->flags)->toBe([])                       // first sighting: not a duplicate
        ->and($second->flags)->toContain('DUPLICATE')
        ->and($second->auditLog)->toContain('[DuplicateDetector] duplicate detected')
        ->and($second->status)->toBe(Status::RESOLVED);   // still routed through to BasicSupport
});

it('detects duplicates across separate chains when a shared store is injected', function () {
    // Simulates the cross-request case: each request builds its own chain, but they
    // share one persistent store (e.g. cache), so a repeat description is caught.
    $store = new MemoryDuplicateStore();

    $first = new Ticket('D1', 'A', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    ChainBuilder::make()->withDuplicate($store)->basic()->build()?->handle($first);

    $second = new Ticket('D2', 'B', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    ChainBuilder::make()->withDuplicate($store)->basic()->build()?->handle($second);

    expect($first->flags)->toBe([])
        ->and($second->flags)->toContain('DUPLICATE');
});
