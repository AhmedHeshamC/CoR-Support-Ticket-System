<?php

namespace App\Console\Commands;

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Ticket;
use Illuminate\Console\Command;

class TicketsDemoCommand extends Command
{
    protected $signature = 'tickets:demo';
    protected $description = 'Demonstrate the support ticket chain of responsibility';

    public function handle(): int
    {
        $chain = ChainBuilder::make()
            ->basic()
            ->technical()
            ->engineering()
            ->management()
            ->build();

        $tickets = [
            new Ticket('T001', 'Alice', Priority::LOW, Category::ACCOUNT, 'Forgot password'),
            new Ticket('T002', 'Bob', Priority::HIGH, Category::BUG, 'App crashes on login'),
            new Ticket('T003', 'Carol', Priority::CRITICAL, Category::BUSINESS, 'VIP client data breach'),
            new Ticket('T004', 'Dave', Priority::MEDIUM, Category::BUSINESS, 'Invoice question'),
        ];

        foreach ($tickets as $ticket) {
            $chain->handle($ticket);

            $this->info(str_repeat('-', 60));
            foreach ($ticket->auditLog as $line) {
                $this->line($line);
            }
            $this->warn("=> {$ticket->id} Status: {$ticket->status->value}");
        }

        return self::SUCCESS;
    }
}
