<?php

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\Middleware\SpamFilterHandler;
use App\Support\Ticketing\Ticket;

it('flags spam and still lets the ticket through for normal routing', function () {
    $head = ChainBuilder::make()
        ->withSpam()
        ->basic()
        ->engineering()
        ->management()
        ->build();

    $t = new Ticket('T700', 'Spam', Priority::LOW, Category::ACCOUNT, 'Click for casino bonus');
    $head->handle($t);

    expect($t->flags)->toContain('SPAM')
        ->and($t->auditLog)->toContain("[SpamFilter] flagged possible spam ('casino')")
        ->and($t->status)->toBe(Status::RESOLVED); // BasicSupport still handled it
});

it('does not flag clean descriptions', function () {
    $head = ChainBuilder::make()->withSpam()->basic()->build();
    $t = new Ticket('T701', 'Clean', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    $head->handle($t);

    expect($t->flags)->toBe([])
        ->and($t->status)->toBe(Status::RESOLVED);
});
