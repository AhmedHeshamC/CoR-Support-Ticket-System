<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\TechnicalSupportHandler;
use App\Support\Ticketing\Ticket;

it('handles LOW/MEDIUM + TECHNICAL/BUG', function (Priority $p, Category $c) {
    $t = new Ticket('T010', 'Bob', $p, $c, 'API returns 404');
    (new TechnicalSupportHandler())->handle($t);
    expect($t->status)->toBe(Status::RESOLVED);
})->with([
    [Priority::LOW, Category::TECHNICAL],
    [Priority::MEDIUM, Category::TECHNICAL],
    [Priority::LOW, Category::BUG],
    [Priority::MEDIUM, Category::BUG],
]);

it('passes on HIGH or non-technical categories', function (Priority $p, Category $c) {
    $t = new Ticket('T011', 'Bob', $p, $c, 'd');
    (new TechnicalSupportHandler())->handle($t);
    expect($t->status)->toBe(Status::ESCALATED)
        ->and($t->auditLog)->toContain('[TechnicalSupport] Cannot handle T011, passing to next...');
})->with([
    [Priority::HIGH, Category::BUG],
    [Priority::LOW, Category::ACCOUNT],
    [Priority::MEDIUM, Category::BUSINESS],
]);
