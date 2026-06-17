<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Handlers\Handler;
use App\Support\Ticketing\Ticket;

// Minimal stub handlers for testing the base template.
class TestStopHandler extends Handler
{
    protected function process(Ticket $ticket): HandlerResult
    {
        $ticket->addAudit("[{$this->id()}] handled");
        $ticket->markResolved();
        return HandlerResult::Stop;
    }
}

class TestPassHandler extends Handler
{
    protected function process(Ticket $ticket): HandlerResult
    {
        $ticket->addAudit("[{$this->id()}] passing");
        return HandlerResult::Pass;
    }
}

function makeTicket(): Ticket
{
    return new Ticket('T999', 'Sam', Priority::LOW, Category::ACCOUNT, 'd');
}

it('stops the chain when a handler returns Stop', function () {
    $head = new TestPassHandler();
    $head->setNext(new TestStopHandler());

    $t = makeTicket();
    $head->handle($t);

    expect($t->status)->toBe(Status::RESOLVED)
        ->and($t->handlerCount)->toBe(2)
        ->and($t->auditLog)->toBe(['[TestPass] passing', '[TestStop] handled']);
});

it('marks the ticket escalated when the chain ends unhandled', function () {
    $head = new TestPassHandler();

    $t = makeTicket();
    $head->handle($t);

    expect($t->status)->toBe(Status::ESCALATED)
        ->and($t->auditLog)->toContain('[TestPass] reached end of chain unhandled');
});

it('setNext returns the next handler for fluent chaining', function () {
    $a = new TestPassHandler();
    $b = new TestStopHandler();
    expect($a->setNext($b))->toBe($b);
});

it('derives handler id from class name', function () {
    expect((new TestStopHandler())->name())->toBe('TestStop');
});
