<?php

namespace App\Support\Ticketing;

use App\Support\Ticketing\Handlers\BasicSupportHandler;
use App\Support\Ticketing\Handlers\EngineeringHandler;
use App\Support\Ticketing\Handlers\Handler;
use App\Support\Ticketing\Handlers\ManagementHandler;
use App\Support\Ticketing\Handlers\Middleware\DuplicateDetectorHandler;
use App\Support\Ticketing\Handlers\Middleware\DuplicateStore;
use App\Support\Ticketing\Handlers\Middleware\MemoryDuplicateStore;
use App\Support\Ticketing\Handlers\Middleware\SpamFilterHandler;
use App\Support\Ticketing\Handlers\TechnicalSupportHandler;

class ChainBuilder
{
    /** @var Handler[] */
    private array $handlers = [];

    public static function make(): self
    {
        return new self();
    }

    public function basic(): self
    {
        $this->handlers[] = new BasicSupportHandler();
        return $this;
    }

    public function technical(bool $offHours = false): self
    {
        if (!$offHours) {
            $this->handlers[] = new TechnicalSupportHandler();
        }
        return $this;
    }

    public function engineering(): self
    {
        $this->handlers[] = new EngineeringHandler();
        return $this;
    }

    public function management(): self
    {
        $this->handlers[] = new ManagementHandler();
        return $this;
    }

    public function withSpam(array $blocklist = ['casino', 'viagra', 'lottery']): self
    {
        $this->handlers[] = new SpamFilterHandler($blocklist);
        return $this;
    }

    public function withDuplicate(DuplicateStore $store = new MemoryDuplicateStore()): self
    {
        $this->handlers[] = new DuplicateDetectorHandler($store);
        return $this;
    }

    public function build(): ?Handler
    {
        if ($this->handlers === []) {
            return null;
        }

        $head = $this->handlers[0];
        $current = $head;
        for ($i = 1, $n = count($this->handlers); $i < $n; $i++) {
            $current = $current->setNext($this->handlers[$i]);
        }
        return $head;
    }

    /**
     * @return array<string, int>
     */
    public function stats(): array
    {
        $out = [];
        foreach ($this->handlers as $handler) {
            $out[$handler->name()] = $handler->processedCount();
        }
        return $out;
    }
}
