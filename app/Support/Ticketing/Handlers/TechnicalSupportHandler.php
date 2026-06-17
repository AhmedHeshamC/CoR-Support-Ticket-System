<?php

namespace App\Support\Ticketing\Handlers;

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Ticket;

class TechnicalSupportHandler extends Handler
{
    protected function process(Ticket $ticket): HandlerResult
    {
        $priorityOk = in_array($ticket->priority, [Priority::LOW, Priority::MEDIUM], true);
        $categoryOk = in_array($ticket->category, [Category::TECHNICAL, Category::BUG], true);

        if ($priorityOk && $categoryOk) {
            $ticket->addAudit("[{$this->id()}] Handling {$ticket->id}: {$ticket->description}");
            $ticket->markResolved();
            return HandlerResult::Stop;
        }

        $ticket->addAudit("[{$this->id()}] Cannot handle {$ticket->id}, passing to next...");
        return HandlerResult::Pass;
    }
}
