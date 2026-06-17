# Support Ticket System — Chain of Responsibility

A demonstration of the **Chain of Responsibility** behavioral pattern, built as a
self-contained module inside a Laravel application. Customer support tickets flow
through an ordered chain of support levels; the first level that can handle the
ticket does so, and the chain stops. Levels are decoupled (each knows only its
successor) and the chain can be reconfigured at runtime.

## Requirements

- PHP 8.4+
- Composer
- SQLite (PHP `pdo_sqlite` / `sqlite3` extensions)

## Installation

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

The app ships configured for SQLite (`DB_CONNECTION=sqlite`).

## How it works

A `Ticket` is submitted to the **head** of a chain of `Handler` instances. The
abstract `Handler` owns the chain template (`final handle()`):

1. **Circular guard** — if this handler already saw the ticket, stop (ESCALATED).
2. Record the visit.
3. Run the handler's `process()`, which returns `HandlerResult::Stop` (handled)
   or `HandlerResult::Pass` (declined).
4. On `Stop`: the ticket is owned — chain halts.
5. On `Pass`: forward to the next handler. If there is no next handler, the ticket
   is **ESCALATED** (dead-end).

Cross-cutting behavior lives once in the base class and applies to every handler:
audit logging, priority auto-boost after 3 declines, per-handler statistics, and
the circular-chain guard.

### Routing rules

| Level | Handler | Handles when | Result |
|-------|---------|--------------|--------|
| L1 | `BasicSupportHandler` | priority `LOW` + category `ACCOUNT` | RESOLVED |
| L2 | `TechnicalSupportHandler` | priority `LOW`/`MEDIUM` + category `TECHNICAL`/`BUG` | RESOLVED |
| L3 | `EngineeringHandler` | priority `HIGH` + category `BUG`/`TECHNICAL` | RESOLVED |
| L4 | `ManagementHandler` | priority `CRITICAL` (any category) | **ESCALATED** |

Management is **not** a catch-all — it only handles `CRITICAL` tickets. Any ticket
that no level matches falls off the end of the chain and is marked ESCALATED by the
base handler.

### Advisory middleware

Two pass-through handlers can be prepended to the chain. They never stop it
(`process()` always returns `Pass`) and do **not** count toward the boost threshold:

- **`SpamFilterHandler`** — flags descriptions containing blocklist tokens
  (`casino`, `viagra`, `lottery`) with a `SPAM` flag.
- **`DuplicateDetectorHandler`** — flags a description seen before with a
  `DUPLICATE` flag. Backed by a swappable `DuplicateStore` (in-memory by default,
  cache-backed for cross-request use).

### Extensions included

- **Audit trail** — every handler appends to `ticket->auditLog`.
- **Priority boosting** — after 3 handler declines, priority bumps one level
  (capped at CRITICAL, once only). Fires on declines, never altering a handler's
  own decision.
- **Circular-chain guard** — a misconfigured cycle terminates safely instead of
  looping forever.
- **Handler statistics** — each handler counts the tickets it owned; exposed via
  `ChainBuilder::stats()`.
- **Middleware** — spam + duplicate detection (above).

## Usage

### Artisan demo

Runs the four canonical spec tickets and prints each audit trail + final status:

```bash
php artisan tickets:demo
```

### Programmatic

```php
use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Ticket;

$chain = ChainBuilder::make()
    ->basic()
    ->technical(offHours: false)   // pass true to skip L2 (dynamic reconfig)
    ->engineering()
    ->management()
    ->build();

$ticket = new Ticket('T002', 'Bob', Priority::HIGH, Category::BUG, 'App crashes on login');
$chain->handle($ticket);

echo $ticket->status->value;        // RESOLVED
print_r($ticket->auditLog);
```

### HTTP API

`POST /api/tickets/route` runs a ticket through the chain and returns the result
as JSON.

```bash
php artisan serve
curl -s -X POST http://127.0.0.1:8000/api/tickets/route \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"priority":"HIGH","category":"BUG","description":"App crashes on login","id":"T002"}'
```

Request body:

| Field | Required | Notes |
|-------|----------|-------|
| `priority` | yes | `LOW` / `MEDIUM` / `HIGH` / `CRITICAL` |
| `category` | yes | `ACCOUNT` / `TECHNICAL` / `BUG` / `BUSINESS` |
| `description` | yes | issue text |
| `customer_name` | no | defaults to `API` |
| `id` | no | auto-generated if omitted |

Query params `?spam=1` and `?duplicate=1` prepend the advisory middleware. With
`?duplicate=1` the detector uses a cache-backed store, so repeats are caught
**across separate requests**.

Response:

```json
{
  "id": "T002",
  "priority": "HIGH",
  "category": "BUG",
  "description": "App crashes on login",
  "status": "RESOLVED",
  "boosted": false,
  "flags": [],
  "audit_log": ["[BasicSupport] Cannot handle T002, passing to next...",
                "[TechnicalSupport] Cannot handle T002, passing to next...",
                "[Engineering] Handling T002: App crashes on login"],
  "stats": {"BasicSupport": 0, "TechnicalSupport": 0, "Engineering": 1, "Management": 0}
}
```

## Testing

[Pest](https://pestphp.com/) is the test runner.

```bash
php artisan test
```

Coverage includes per-handler routing matrices, the four spec examples, dynamic
chain reconfiguration, the circular guard, priority boosting, statistics,
middleware (including cross-request duplicate detection), the demo command, and a
full integration test.

## Project structure

```
app/Support/Ticketing/
├── Enums/
│   ├── Priority.php
│   ├── Category.php
│   └── Status.php
├── HandlerResult.php            # Pass | Stop
├── Ticket.php                   # DTO + mutation helpers
├── ChainBuilder.php             # fluent chain assembly + stats()
├── Adapters/
│   └── CacheDuplicateStore.php  # cache-backed DuplicateStore (HTTP)
└── Handlers/
    ├── Handler.php              # abstract base; final handle() template
    ├── BasicSupportHandler.php
    ├── TechnicalSupportHandler.php
    ├── EngineeringHandler.php
    ├── ManagementHandler.php
    └── Middleware/
        ├── SpamFilterHandler.php
        ├── DuplicateDetectorHandler.php
        ├── DuplicateStore.php        # interface
        └── MemoryDuplicateStore.php  # default, in-process

app/Http/Controllers/TicketRoutingController.php
app/Console/Commands/TicketsDemoCommand.php
routes/api.php
```

## Design notes

- **No persistence.** Tickets are in-memory objects; the pattern is the point.
  SQLite is the configured default DB driver for cache/sessions only.
- **Decoupling.** Each handler knows only `setNext`/`handle`. Chain topology is
  decided solely by `ChainBuilder`, so levels can be reordered, skipped, or
  extended without touching handler code.
- **One handler instance per concrete type per chain.** Handler identity is
  derived from the class name (used by the circular guard and `stats()`), so a
  chain must not contain two instances of the same handler type.

## License

MIT.
