<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\ManagementHandler;
use App\Support\Ticketing\Ticket;

it('escalates CRITICAL tickets of any category', function (Category $c) {
    $t = new Ticket('T030', 'Vip', Priority::CRITICAL, $c, 'VIP client data breach');
    (new ManagementHandler())->handle($t);
    expect($t->status)->toBe(Status::ESCALATED)
        ->and($t->auditLog)->toContain('[Management] Handling CRITICAL ticket T030: VIP client data breach');
})->with([Category::BUSINESS, Category::BUG, Category::TECHNICAL, Category::ACCOUNT]);

it('passes on non-critical tickets', function () {
    $t = new Ticket('T031', 'Vip', Priority::HIGH, Category::BUSINESS, 'd');
    (new ManagementHandler())->handle($t);
    expect($t->status)->toBe(Status::ESCALATED) // fell off the end of a 1-link chain
        ->and($t->auditLog)->toContain('[Management] Cannot handle T031, passing to next...');
});
