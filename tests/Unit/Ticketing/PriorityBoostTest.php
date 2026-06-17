<?php

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Ticket;

it('boosts priority once after three handlers decline', function () {
    // MEDIUM/BUSINESS is declined by L1, L2, L3, then falls off the end.
    // After the 3rd decline the priority is boosted MEDIUM -> HIGH before reaching L4.
    $chain = ChainBuilder::make()->basic()->technical()->engineering()->management()->build();

    $t = new Ticket('T600', 'Boost', Priority::MEDIUM, Category::BUSINESS, 'd');
    $chain->handle($t);

    expect($t->boosted)->toBeTrue()
        ->and($t->priority)->toBe(Priority::HIGH)
        ->and($t->auditLog)->toContain('[System] priority auto-boosted from MEDIUM to HIGH after 3 handlers')
        ->and($t->status)->toBe(Status::ESCALATED); // L4 only handles CRITICAL, so dead-end
});

it('does not boost when a handler resolves the ticket first', function () {
    // HIGH/BUG is resolved by L3; only 2 declines (L1, L2) precede it -> no boost.
    $chain = ChainBuilder::make()->basic()->technical()->engineering()->management()->build();

    $t = new Ticket('T601', 'NoBoost', Priority::HIGH, Category::BUG, 'd');
    $chain->handle($t);

    expect($t->boosted)->toBeFalse()
        ->and($t->priority)->toBe(Priority::HIGH)
        ->and($t->status)->toBe(Status::RESOLVED);
});

it('boosts at most once', function () {
    // 4-handler chain, ticket declined by all four -> boost fires exactly once.
    $chain = ChainBuilder::make()->basic()->technical()->engineering()->management()->build();

    $t = new Ticket('T602', 'Once', Priority::LOW, Category::BUSINESS, 'd'); // declined by all four
    $chain->handle($t);

    $boostLines = array_filter($t->auditLog, fn ($l) => str_contains($l, 'priority auto-boosted'));
    expect(count($boostLines))->toBe(1)
        ->and($t->priority)->toBe(Priority::MEDIUM); // boosted once: LOW -> MEDIUM
});

it('does not emit a boost audit when priority is already CRITICAL', function () {
    $chain = ChainBuilder::make()->basic()->technical()->engineering()->management()->build();

    // CRITICAL/BUSINESS is declined by L1, L2, L3 (3 declines -> boost attempted),
    // but priority is already CRITICAL so boost is a no-op: no audit line, priority unchanged.
    $t = new Ticket('T030', 'Vip', Priority::CRITICAL, Category::BUSINESS, 'VIP breach');
    $chain->handle($t);

    $boostLines = array_filter($t->auditLog, fn ($l) => str_contains($l, 'priority auto-boosted'));
    expect(count($boostLines))->toBe(0)
        ->and($t->priority)->toBe(Priority::CRITICAL)
        ->and($t->boosted)->toBeFalse() // no-op boost must not report boosted
        ->and($t->status)->toBe(Status::ESCALATED); // Management handles CRITICAL
});
