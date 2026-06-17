<?php

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Ticket;

it('counts tickets each handler owned', function () {
    $builder = ChainBuilder::make()->basic()->technical()->engineering()->management();
    $chain = $builder->build();

    // L1 owns LOW/ACCOUNT
    $chain->handle(new Ticket('S1', 'a', Priority::LOW, Category::ACCOUNT, 'pw'));
    // L3 owns HIGH/BUG
    $chain->handle(new Ticket('S2', 'b', Priority::HIGH, Category::BUG, 'crash'));
    // L4 owns CRITICAL/*
    $chain->handle(new Ticket('S3', 'c', Priority::CRITICAL, Category::BUSINESS, 'breach'));

    $stats = $builder->stats();

    expect($stats['BasicSupport'])->toBe(1)
        ->and($stats['TechnicalSupport'])->toBe(0)
        ->and($stats['Engineering'])->toBe(1)
        ->and($stats['Management'])->toBe(1);
});
