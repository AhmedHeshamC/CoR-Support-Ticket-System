<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;

it('has the expected Priority cases with string values', function () {
    $values = array_map(fn (Priority $p) => $p->value, Priority::cases());
    expect($values)->toBe(['LOW', 'MEDIUM', 'HIGH', 'CRITICAL']);
});

it('has the expected Category cases', function () {
    $values = array_map(fn (Category $c) => $c->value, Category::cases());
    expect($values)->toBe(['ACCOUNT', 'TECHNICAL', 'BUG', 'BUSINESS']);
});

it('has the expected Status cases', function () {
    $values = array_map(fn (Status $s) => $s->value, Status::cases());
    expect($values)->toBe(['PENDING', 'IN_PROGRESS', 'RESOLVED', 'ESCALATED']);
});
