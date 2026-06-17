<?php

namespace App\Support\Ticketing\Handlers;

use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Ticket;

abstract class Handler
{
    private ?Handler $next = null;
    private int $processedCount = 0;

    public function processedCount(): int
    {
        return $this->processedCount;
    }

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
            $this->processedCount++;
            return;
        }

        // Pass: this handler declined.
        if ($this->countsAsDecline()) {
            $ticket->passedCount++;
        }
        if ($ticket->passedCount >= 3 && !$ticket->boosted) {
            $previous = $ticket->priority;
            $ticket->boostPriority();
            if ($ticket->priority !== $previous) {
                $ticket->addAudit(
                    "[System] priority auto-boosted from {$previous->value} to {$ticket->priority->value} after {$ticket->passedCount} handlers"
                );
            }
        }

        if ($this->next !== null) {
            $this->next->handle($ticket);
        } else {
            $ticket->addAudit("[{$this->id()}] reached end of chain unhandled");
            $ticket->markEscalated();
        }
    }

    /**
     * Whether a Pass from this handler counts as a decline for the priority-boost threshold.
     * Advisory middleware override this to return false so transparent pass-throughs
     * do not inflate the decline count.
     */
    protected function countsAsDecline(): bool
    {
        return true;
    }

    /**
     * Handler identifier derived from the class name. One instance per concrete type per chain —
     * two instances of the same type would collide on the circular-guard visit check and stats keys.
     */
    protected function id(): string
    {
        return preg_replace('/Handler$/', '', (new \ReflectionClass($this))->getShortName());
    }

    abstract protected function process(Ticket $ticket): HandlerResult;
}
