<?php

namespace App\Support\Ticketing\Handlers;

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Ticket;

class BasicSupportHandler extends Handler
{
    protected function process(Ticket $ticket): HandlerResult
    {
        if ($ticket->priority === Priority::LOW && $ticket->category === Category::ACCOUNT) {
            $ticket->addAudit("[{$this->id()}] Handling {$ticket->id}: {$ticket->description}");
            $ticket->markResolved();
            return HandlerResult::Stop;
        }

        $ticket->addAudit("[{$this->id()}] Cannot handle {$ticket->id}, passing to next...");
        return HandlerResult::Pass;
    }
}
