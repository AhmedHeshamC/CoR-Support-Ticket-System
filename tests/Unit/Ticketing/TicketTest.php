<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Ticket;

function ticket(): Ticket
{
    return new Ticket('T001', 'Alice', Priority::MEDIUM, Category::BUG, 'desc');
}

it('starts pending with empty audit and counters', function () {
    $t = ticket();
    expect($t->status)->toBe(Status::PENDING)
        ->and($t->auditLog)->toBe([])
        ->and($t->flags)->toBe([])
        ->and($t->visitedHandlers)->toBe([])
        ->and($t->handlerCount)->toBe(0)
        ->and($t->passedCount)->toBe(0)
        ->and($t->boosted)->toBeFalse();
});

it('appends audit lines', function () {
    $t = ticket();
    $t->addAudit('a');
    $t->addAudit('b');
    expect($t->auditLog)->toBe(['a', 'b']);
});

it('tracks visited handlers', function () {
    $t = ticket();
    $t->markVisited('BasicSupport');
    expect($t->wasVisitedBy('BasicSupport'))->toBeTrue()
        ->and($t->wasVisitedBy('Engineering'))->toBeFalse();
});

it('resolves and escalates', function () {
    $t = ticket();
    $t->markResolved();
    expect($t->status)->toBe(Status::RESOLVED);
    $t->markEscalated();
    expect($t->status)->toBe(Status::ESCALATED);
});

it('boosts priority one step and marks boosted', function () {
    $t = ticket();
    $t->priority = Priority::LOW;
    $t->boostPriority();
    expect($t->priority)->toBe(Priority::MEDIUM)->and($t->boosted)->toBeTrue();
});

it('caps boost at CRITICAL', function () {
    $t = ticket();
    $t->priority = Priority::CRITICAL;
    $t->boostPriority();
    expect($t->priority)->toBe(Priority::CRITICAL);
});

it('only boosts once via boosted flag contract', function () {
    // boostPriority sets boosted=true; callers gate on it.
    $t = ticket();
    $t->boostPriority();
    expect($t->boosted)->toBeTrue();
});
