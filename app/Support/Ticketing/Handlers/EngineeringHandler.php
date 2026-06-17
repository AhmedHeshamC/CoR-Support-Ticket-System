<?php

namespace App\Support\Ticketing\Handlers;

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Ticket;

class EngineeringHandler extends Handler
{
    protected function process(Ticket $ticket): HandlerResult
    {
        $categoryOk = in_array($ticket->category, [Category::BUG, Category::TECHNICAL], true);

        if ($ticket->priority === Priority::HIGH && $categoryOk) {
            $ticket->addAudit("[{$this->id()}] Handling {$ticket->id}: {$ticket->description}");
            $ticket->markResolved();
            return HandlerResult::Stop;
        }

        $ticket->addAudit("[{$this->id()}] Cannot handle {$ticket->id}, passing to next...");
        return HandlerResult::Pass;
    }
}
