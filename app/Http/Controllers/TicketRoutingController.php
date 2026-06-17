<?php

namespace App\Http\Controllers;

use App\Support\Ticketing\Adapters\CacheDuplicateStore;
use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class TicketRoutingController extends Controller
{
    public function route(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'priority' => ['required', 'in:'.implode(',', array_column(Priority::cases(), 'value'))],
            'category' => ['required', 'in:'.implode(',', array_column(Category::cases(), 'value'))],
            'description' => ['required', 'string'],
            'customer_name' => ['sometimes', 'string'],
            'id' => ['sometimes', 'string'],
        ]);

        $builder = ChainBuilder::make();
        if ($request->boolean('spam')) {
            $builder->withSpam();
        }
        if ($request->boolean('duplicate')) {
            $builder->withDuplicate(new CacheDuplicateStore(Cache::store()));
        }
        $builder->basic()->technical()->engineering()->management();

        $ticket = new Ticket(
            id: $validated['id'] ?? 'T'.strtoupper(Str::random(5)),
            customerName: $validated['customer_name'] ?? 'API',
            priority: Priority::from($validated['priority']),
            category: Category::from($validated['category']),
            description: $validated['description'],
        );

        $builder->build()?->handle($ticket);

        return response()->json([
            'id' => $ticket->id,
            'customer_name' => $ticket->customerName,
            'priority' => $ticket->priority->value,
            'category' => $ticket->category->value,
            'description' => $ticket->description,
            'status' => $ticket->status->value,
            'boosted' => $ticket->boosted,
            'flags' => $ticket->flags,
            'audit_log' => $ticket->auditLog,
            'stats' => $builder->stats(),
        ]);
    }
}
