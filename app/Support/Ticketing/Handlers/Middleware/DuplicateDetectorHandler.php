<?php

namespace App\Support\Ticketing\Handlers\Middleware;

use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Handlers\Handler;
use App\Support\Ticketing\Ticket;

class DuplicateDetectorHandler extends Handler
{
    public function __construct(
        private DuplicateStore $store = new MemoryDuplicateStore(),
    ) {}

    protected function countsAsDecline(): bool
    {
        return false;
    }

    protected function process(Ticket $ticket): HandlerResult
    {
        if ($this->store->has($ticket->description)) {
            $ticket->flags[] = 'DUPLICATE';
            $ticket->addAudit("[{$this->id()}] duplicate detected");
        } else {
            $this->store->add($ticket->description);
        }
        return HandlerResult::Pass;
    }
}
