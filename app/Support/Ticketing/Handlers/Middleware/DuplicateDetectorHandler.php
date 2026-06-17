<?php

namespace App\Support\Ticketing\Handlers\Middleware;

use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Handlers\Handler;
use App\Support\Ticketing\Ticket;

class DuplicateDetectorHandler extends Handler
{
    /** @var string[] */
    private array $seen = [];

    protected function countsAsDecline(): bool
    {
        return false;
    }

    protected function process(Ticket $ticket): HandlerResult
    {
        if (in_array($ticket->description, $this->seen, true)) {
            $ticket->flags[] = 'DUPLICATE';
            $ticket->addAudit("[{$this->id()}] duplicate detected");
        } else {
            $this->seen[] = $ticket->description;
        }
        return HandlerResult::Pass;
    }
}
