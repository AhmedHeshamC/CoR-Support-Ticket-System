<?php

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Ticket;

function fullChain(): \App\Support\Ticketing\Handlers\Handler
{
    return ChainBuilder::make()->basic()->technical()->engineering()->management()->build();
}

it('routes the four spec examples correctly', function () {
    $chain = fullChain();

    $t1 = new Ticket('T001', 'Alice', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    $t2 = new Ticket('T002', 'Bob', Priority::HIGH, Category::BUG, 'App crashes on login');
    $t3 = new Ticket('T003', 'Carol', Priority::CRITICAL, Category::BUSINESS, 'VIP client data breach');
    $t4 = new Ticket('T004', 'Dave', Priority::MEDIUM, Category::BUSINESS, 'Invoice question');

    foreach ([$t1, $t2, $t3, $t4] as $t) {
        $chain->handle($t);
    }

    expect($t1->status)->toBe(Status::RESOLVED)
        ->and($t1->auditLog)->toContain('[BasicSupport] Handling T001: Forgot password');

    expect($t2->status)->toBe(Status::RESOLVED)
        ->and($t2->auditLog)->toContain('[Engineering] Handling T002: App crashes on login')
        ->and($t2->auditLog)->toContain('[BasicSupport] Cannot handle T002, passing to next...')
        ->and($t2->auditLog)->toContain('[TechnicalSupport] Cannot handle T002, passing to next...');

    expect($t3->status)->toBe(Status::ESCALATED)
        ->and($t3->auditLog)->toContain('[Management] Handling CRITICAL ticket T003: VIP client data breach');

    expect($t4->status)->toBe(Status::ESCALATED)
        ->and($t4->auditLog)->toContain('[Management] reached end of chain unhandled');
});

it('dynamically skips L2 when offHours is true', function () {
    // MEDIUM/TECHNICAL would be handled by L2 normally; with L2 skipped it must fall through.
    $chain = ChainBuilder::make()->basic()->technical(offHours: true)->engineering()->management()->build();

    $t = new Ticket('T100', 'Eve', Priority::MEDIUM, Category::TECHNICAL, 'API 404');
    $chain->handle($t);

    expect($t->auditLog)->not->toContain('[TechnicalSupport] Handling T100: API 404')
        ->and($t->auditLog)->not->toContain('[TechnicalSupport] Cannot handle T100, passing to next...');
});

it('returns null when no handlers added', function () {
    expect(ChainBuilder::make()->build())->toBeNull();
});
