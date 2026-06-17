<?php

namespace App\Support\Ticketing\Handlers;

use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Ticket;

abstract class Handler
{
    private ?Handler $next = null;

    public function setNext(Handler $handler): Handler
    {
        $this->next = $handler;
        return $handler;
    }

    public function name(): string
    {
        return $this->id();
    }

    final public function handle(Ticket $ticket): void
    {
        if ($ticket->wasVisitedBy($this->id())) {
            $ticket->addAudit("[{$this->id()}] circular link detected, stopping");
            $ticket->markEscalated();
            return;
        }

        $ticket->markVisited($this->id());
        $ticket->handlerCount++;

        $result = $this->process($ticket);

        if ($result === HandlerResult::Stop) {
            return;
        }

        // Pass: this handler declined.
        $ticket->passedCount++;
        if ($ticket->passedCount >= 3 && !$ticket->boosted) {
            $previous = $ticket->priority;
            $ticket->boostPriority();
            $ticket->addAudit(
                "[System] priority auto-boosted from {$previous->value} to {$ticket->priority->value} after {$ticket->passedCount} handlers"
            );
        }

        if ($this->next !== null) {
            $this->next->handle($ticket);
        } else {
            $ticket->addAudit("[{$this->id()}] reached end of chain unhandled");
            $ticket->markEscalated();
        }
    }

    protected function id(): string
    {
        return preg_replace('/Handler$/', '', (new \ReflectionClass($this))->getShortName());
    }

    abstract protected function process(Ticket $ticket): HandlerResult;
}