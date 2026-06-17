<?php

namespace App\Support\Ticketing\Handlers;

use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Ticket;

class ManagementHandler extends Handler
{
    protected function process(Ticket $ticket): HandlerResult
    {
        if ($ticket->priority === Priority::CRITICAL) {
            $ticket->addAudit("[{$this->id()}] Handling CRITICAL ticket {$ticket->id}: {$ticket->description}");
            $ticket->markEscalated();
            return HandlerResult::Stop;
        }

        $ticket->addAudit("[{$this->id()}] Cannot handle {$ticket->id}, passing to next...");
        return HandlerResult::Pass;
    }
}
