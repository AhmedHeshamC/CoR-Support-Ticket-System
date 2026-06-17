<?php

namespace App\Support\Ticketing;

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;

class Ticket
{
    public Status $status = Status::PENDING;
    public array $auditLog = [];
    public array $flags = [];
    public array $visitedHandlers = [];
    public int $handlerCount = 0;
    public int $passedCount = 0;
    public bool $boosted = false;

    public function __construct(
        public readonly string $id,
        public readonly string $customerName,
        public Priority $priority,
        public readonly Category $category,
        public readonly string $description,
    ) {}

    public function addAudit(string $line): void
    {
        $this->auditLog[] = $line;
    }

    public function markVisited(string $handlerId): void
    {
        $this->visitedHandlers[] = $handlerId;
    }

    public function wasVisitedBy(string $handlerId): bool
    {
        return in_array($handlerId, $this->visitedHandlers, true);
    }

    public function boostPriority(): void
    {
        $next = match ($this->priority) {
            Priority::LOW => Priority::MEDIUM,
            Priority::MEDIUM => Priority::HIGH,
            Priority::HIGH, Priority::CRITICAL => Priority::CRITICAL,
        };

        // Only flag as boosted when the priority actually changes — a CRITICAL
        // ticket cannot be boosted further, so the once-only guard must not
        // report a boost that never happened.
        if ($next !== $this->priority) {
            $this->priority = $next;
            $this->boosted = true;
        }
    }

    public function markResolved(): void
    {
        $this->status = Status::RESOLVED;
    }

    public function markEscalated(): void
    {
        $this->status = Status::ESCALATED;
    }
}
