<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\EngineeringHandler;
use App\Support\Ticketing\Ticket;

it('handles HIGH + BUG/TECHNICAL', function (Category $c) {
    $t = new Ticket('T020', 'C', Priority::HIGH, $c, 'Database crashes hourly');
    (new EngineeringHandler())->handle($t);
    expect($t->status)->toBe(Status::RESOLVED)
        ->and($t->auditLog)->toContain('[Engineering] Handling T020: Database crashes hourly');
})->with([Category::BUG, Category::TECHNICAL]);

it('passes on non-HIGH or unsupported categories', function (Priority $p, Category $c) {
    $t = new Ticket('T021', 'C', $p, $c, 'd');
    (new EngineeringHandler())->handle($t);
    expect($t->status)->toBe(Status::ESCALATED)
        ->and($t->auditLog)->toContain('[Engineering] Cannot handle T021, passing to next...');
})->with([
    [Priority::MEDIUM, Category::BUG],
    [Priority::CRITICAL, Category::TECHNICAL],
    [Priority::HIGH, Category::ACCOUNT],
]);
