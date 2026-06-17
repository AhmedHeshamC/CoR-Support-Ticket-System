<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\BasicSupportHandler;
use App\Support\Ticketing\Ticket;

it('handles LOW + ACCOUNT tickets', function () {
    $t = new Ticket('T001', 'Alice', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    (new BasicSupportHandler())->handle($t);

    expect($t->status)->toBe(Status::RESOLVED)
        ->and($t->auditLog)->toContain('[BasicSupport] Handling T001: Forgot password');
});

it('passes on anything else', function (Priority $p, Category $c) {
    $t = new Ticket('T009', 'X', $p, $c, 'd');
    (new BasicSupportHandler())->handle($t);

    expect($t->status)->toBe(Status::ESCALATED) // fell off the end of a 1-link chain
        ->and($t->auditLog)->toContain('[BasicSupport] Cannot handle T009, passing to next...');
})->with([
    [Priority::LOW, Category::TECHNICAL],
    [Priority::MEDIUM, Category::ACCOUNT],
    [Priority::HIGH, Category::BUG],
    [Priority::CRITICAL, Category::BUSINESS],
]);
