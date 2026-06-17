<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\BasicSupportHandler;
use App\Support\Ticketing\Handlers\TechnicalSupportHandler;
use App\Support\Ticketing\Ticket;

it('stops a circular chain and marks the ticket escalated', function () {
    $a = new BasicSupportHandler();
    $b = new TechnicalSupportHandler();
    $a->setNext($b);
    $b->setNext($a); // circular: A -> B -> A

    // MEDIUM/BUSINESS is handled by neither, so it would loop forever without the guard.
    $t = new Ticket('T500', 'Loop', Priority::MEDIUM, Category::BUSINESS, 'd');
    $a->handle($t);

    expect($t->status)->toBe(Status::ESCALATED)
        ->and($t->auditLog)->toContain('[BasicSupport] circular link detected, stopping')
        // must not have run forever; chain terminated after one revisited handler
        ->and(count(array_filter($t->auditLog, fn ($l) => str_contains($l, 'circular link detected'))))->toBe(1);
});
