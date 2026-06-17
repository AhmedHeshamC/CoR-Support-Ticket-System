<?php

namespace App\Support\Ticketing\Handlers\Middleware;

use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Handlers\Handler;
use App\Support\Ticketing\Ticket;

class SpamFilterHandler extends Handler
{
    public function __construct(
        private array $blocklist = ['casino', 'viagra', 'lottery'],
    ) {}

    protected function countsAsDecline(): bool
    {
        return false;
    }

    protected function process(Ticket $ticket): HandlerResult
    {
        $haystack = strtolower($ticket->description);
        foreach ($this->blocklist as $token) {
            if (str_contains($haystack, $token)) {
                $ticket->flags[] = 'SPAM';
                $ticket->addAudit("[{$this->id()}] flagged possible spam ('{$token}')");
                break;
            }
        }
        return HandlerResult::Pass;
    }
}
