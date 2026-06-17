<?php

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Ticket;

it('routes a mixed batch through the full chain with middleware', function () {
    $builder = ChainBuilder::make()
        ->withSpam()
        ->withDuplicate()
        ->basic()
        ->technical()
        ->engineering()
        ->management();
    $chain = $builder->build();

    $clean = new Ticket('I1', 'A', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    $spam  = new Ticket('I2', 'B', Priority::LOW, Category::ACCOUNT, 'casino bonus');
    $dupe  = new Ticket('I3', 'C', Priority::LOW, Category::ACCOUNT, 'Forgot password');

    $chain->handle($clean);
    $chain->handle($spam);
    $chain->handle($dupe);

    // Clean ticket resolved by L1, no flags.
    expect($clean->status)->toBe(Status::RESOLVED)->and($clean->flags)->toBe([]);

    // Spam flagged but still routed to L1 and resolved.
    expect($spam->flags)->toContain('SPAM')->and($spam->status)->toBe(Status::RESOLVED);

    // Duplicate flagged (same description as clean) but still resolved.
    expect($dupe->flags)->toContain('DUPLICATE')->and($dupe->status)->toBe(Status::RESOLVED);

    // L1 handled all three.
    $stats = $builder->stats();
    expect($stats['BasicSupport'])->toBe(3);
});

it('boosts and escalates an unresolvable ticket through the full chain', function () {
    $chain = ChainBuilder::make()->basic()->technical()->engineering()->management()->build();
    $t = new Ticket('I4', 'D', Priority::MEDIUM, Category::BUSINESS, 'Invoice question');
    $chain->handle($t);

    expect($t->boosted)->toBeTrue()
        ->and($t->priority)->toBe(Priority::HIGH)
        ->and($t->status)->toBe(Status::ESCALATED);
});

it('resolves HIGH/BUG at Engineering even with advisory middleware prepended', function () {
    $chain = ChainBuilder::make()
        ->withSpam()
        ->withDuplicate()
        ->basic()
        ->technical()
        ->engineering()
        ->management()
        ->build();

    $t = new Ticket('I5', 'E', Priority::HIGH, Category::BUG, 'App crashes on login');
    $chain->handle($t);

    expect($t->status)->toBe(Status::RESOLVED)
        ->and($t->auditLog)->toContain('[Engineering] Handling I5: App crashes on login');
});
