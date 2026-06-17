# Support Ticket Chain of Responsibility — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a Chain of Responsibility support-ticket router in a fresh Laravel app, with core routing plus five extensions (audit logging, advisory middleware, circular-chain guard, priority boosting, handler statistics).

**Architecture:** Plain-PHP pattern classes under `app/Support/Ticketing/`. An abstract `Handler` holds the chain template (circular guard, forwarding, dead-end escalation, boost, stats) as a `final` method; concrete handlers implement only `process()` returning a `HandlerResult` (`Pass`/`Stop`). A fluent `ChainBuilder` assembles the chain at runtime (reorderable, skippable). Tickets are in-memory DTOs — no persistence.

**Tech Stack:** PHP 8.4, Laravel (latest), Pest 3, SQLite (default driver).

## Global Constraints

- **No Claude/AI attribution in commits:** no `Co-Authored-By` trailer, no mention of Claude/AI in messages, never override git identity. Plain conventional-commit messages only (e.g. `feat: ...`, `test: ...`).
- **No persistence / migrations / controllers / routes:** tickets are plain objects. SQLite is the configured default DB driver only.
- **Namespace root:** `App\` (Laravel default). Pattern code under `App\Support\Ticketing\*`.
- **PHP 8.4 features allowed:** backed enums, constructor property promotion, readonly props, `match`, `str_contains`.
- **TDD:** every code task writes the failing test first, runs it red, implements, runs it green, then commits. Do not commit failing tests.
- **Frequent commits:** one commit per task (or per logical step where noted).

---

## File Structure

| Path | Responsibility |
|---|---|
| `app/Support/Ticketing/Enums/Priority.php` | Priority backed enum |
| `app/Support/Ticketing/Enums/Category.php` | Category backed enum |
| `app/Support/Ticketing/Enums/Status.php` | Status backed enum |
| `app/Support/Ticketing/HandlerResult.php` | `Pass` / `Stop` enum |
| `app/Support/Ticketing/Ticket.php` | Ticket DTO + mutation helpers |
| `app/Support/Ticketing/Handlers/Handler.php` | Abstract base; `final handle()` template |
| `app/Support/Ticketing/Handlers/BasicSupportHandler.php` | L1 terminal handler |
| `app/Support/Ticketing/Handlers/TechnicalSupportHandler.php` | L2 terminal handler |
| `app/Support/Ticketing/Handlers/EngineeringHandler.php` | L3 terminal handler |
| `app/Support/Ticketing/Handlers/ManagementHandler.php` | L4 terminal handler (CRITICAL→ESCALATED) |
| `app/Support/Ticketing/Handlers/Middleware/SpamFilterHandler.php` | Advisory blocklist middleware |
| `app/Support/Ticketing/Handlers/Middleware/DuplicateDetectorHandler.php` | Advisory duplicate-detection middleware |
| `app/Support/Ticketing/ChainBuilder.php` | Fluent chain assembly + stats |
| `app/Console/Commands/TicketsDemoCommand.php` | `php artisan tickets:demo` |
| `tests/Unit/Ticketing/*.php` | Pest test files per concern |

---

## Task 1: Scaffold Laravel + Pest + SQLite

**Files:**
- Create: the whole Laravel app scaffold inside `/Users/m/Desktop/sup_sys` (preserving existing `.git/` and `docs/`).
- Verify: `phpunit.xml`/`pest`, `.env` `DB_CONNECTION=sqlite`.

**Interfaces:**
- Produces: a runnable Laravel app; `./vendor/bin/pest` executes; `php artisan test` passes the default tests.

- [ ] **Step 1: Scaffold into a temp dir, then merge into the existing repo dir**

The target dir already has `.git/` and `docs/`. Scaffold to a temp name, then rsync everything except the temp's own `.git`:

```bash
cd /Users/m/Desktop
laravel new sup_sys_scaffold --pest --database=sqlite --no-interaction
# Merge scaffold into the real project dir, keeping our .git and docs
rsync -a --exclude='.git' sup_sys_scaffold/ sup_sys/
rm -rf sup_sys_scaffold
cd sup_sys
```

- [ ] **Step 2: Verify SQLite is configured and dependencies resolve**

Run:
```bash
cd /Users/m/Desktop/sup_sys
grep '^DB_CONNECTION=' .env
php artisan --version
```
Expected: `DB_CONNECTION=sqlite` and a Laravel version line (12.x or later).

If `.env` shows a different driver, set it: `sed -i '' 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/' .env` (macOS).

- [ ] **Step 3: Run the default test suite to confirm Pest works**

Run:
```bash
cd /Users/m/Desktop/sup_sys
php artisan test
```
Expected: PASS (the scaffolded `ExampleTest`s pass). If `pestphp/pest-plugin-laravel` is missing, run `composer require pestphp/pest-plugin-laravel --dev` and retry.

- [ ] **Step 4: Commit the scaffold**

```bash
cd /Users/m/Desktop/sup_sys
git add -A
git commit -m "chore: scaffold Laravel app with Pest and SQLite"
```

---

## Task 2: Enums (Priority, Category, Status)

**Files:**
- Create: `app/Support/Ticketing/Enums/Priority.php`
- Create: `app/Support/Ticketing/Enums/Category.php`
- Create: `app/Support/Ticketing/Enums/Status.php`
- Test: `tests/Unit/Ticketing/EnumTest.php`

**Interfaces:**
- Produces: `App\Support\Ticketing\Enums\Priority` (cases `LOW`,`MEDIUM`,`HIGH`,`CRITICAL`, string-backed), `Category` (`ACCOUNT`,`TECHNICAL`,`BUG`,`BUSINESS`), `Status` (`PENDING`,`IN_PROGRESS`,`RESOLVED`,`ESCALATED`).

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/EnumTest.php`:
```php
<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;

it('has the expected Priority cases with string values', function () {
    expect(Priority::cases())
        ->toHaveCount(4)
        ->map(fn (Priority $p) => $p->value)
        ->toBe(['LOW', 'MEDIUM', 'HIGH', 'CRITICAL']);
});

it('has the expected Category cases', function () {
    expect(Category::cases())
        ->toHaveCount(4)
        ->map(fn (Category $c) => $c->value)
        ->toBe(['ACCOUNT', 'TECHNICAL', 'BUG', 'BUSINESS']);
});

it('has the expected Status cases', function () {
    expect(Status::cases())
        ->toHaveCount(4)
        ->map(fn (Status $s) => $s->value)
        ->toBe(['PENDING', 'IN_PROGRESS', 'RESOLVED', 'ESCALATED']);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/EnumTest.php`
Expected: FAIL — class not found / unable to autoload the enums.

- [ ] **Step 3: Write the enums**

`app/Support/Ticketing/Enums/Priority.php`:
```php
<?php

namespace App\Support\Ticketing\Enums;

enum Priority: string
{
    case LOW = 'LOW';
    case MEDIUM = 'MEDIUM';
    case HIGH = 'HIGH';
    case CRITICAL = 'CRITICAL';
}
```

`app/Support/Ticketing/Enums/Category.php`:
```php
<?php

namespace App\Support\Ticketing\Enums;

enum Category: string
{
    case ACCOUNT = 'ACCOUNT';
    case TECHNICAL = 'TECHNICAL';
    case BUG = 'BUG';
    case BUSINESS = 'BUSINESS';
}
```

`app/Support/Ticketing/Enums/Status.php`:
```php
<?php

namespace App\Support\Ticketing\Enums;

enum Status: string
{
    case PENDING = 'PENDING';
    case IN_PROGRESS = 'IN_PROGRESS';
    case RESOLVED = 'RESOLVED';
    case ESCALATED = 'ESCALATED';
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/EnumTest.php`
Expected: PASS (3 tests).

- [ ] **Step 5: Commit**

```bash
git add app/ tests/Unit/Ticketing/EnumTest.php
git commit -m "feat: add Priority, Category, and Status enums"
```

---

## Task 3: HandlerResult enum + Ticket DTO

**Files:**
- Create: `app/Support/Ticketing/HandlerResult.php`
- Create: `app/Support/Ticketing/Ticket.php`
- Test: `tests/Unit/Ticketing/TicketTest.php`

**Interfaces:**
- Produces: `App\Support\Ticketing\HandlerResult` (`Pass`,`Stop`); `App\Support\Ticketing\Ticket` constructed as `new Ticket($id, $customerName, $priority, $category, $description)` with default `status=PENDING`, empty `auditLog`/`flags`/`visitedHandlers`, `handlerCount=0`, `passedCount=0`, `boosted=false`. Methods: `addAudit(string)`, `markVisited(string)`, `wasVisitedBy(string): bool`, `boostPriority()`, `markResolved()`, `markEscalated()`.

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/TicketTest.php`:
```php
<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Ticket;

function ticket(): Ticket
{
    return new Ticket('T001', 'Alice', Priority::MEDIUM, Category::BUG, 'desc');
}

it('starts pending with empty audit and counters', function () {
    $t = ticket();
    expect($t->status)->toBe(Status::PENDING)
        ->and($t->auditLog)->toBe([])
        ->and($t->flags)->toBe([])
        ->and($t->visitedHandlers)->toBe([])
        ->and($t->handlerCount)->toBe(0)
        ->and($t->passedCount)->toBe(0)
        ->and($t->boosted)->toBeFalse();
});

it('appends audit lines', function () {
    $t = ticket();
    $t->addAudit('a');
    $t->addAudit('b');
    expect($t->auditLog)->toBe(['a', 'b']);
});

it('tracks visited handlers', function () {
    $t = ticket();
    $t->markVisited('BasicSupport');
    expect($t->wasVisitedBy('BasicSupport'))->toBeTrue()
        ->and($t->wasVisitedBy('Engineering'))->toBeFalse();
});

it('resolves and escalates', function () {
    $t = ticket();
    $t->markResolved();
    expect($t->status)->toBe(Status::RESOLVED);
    $t->markEscalated();
    expect($t->status)->toBe(Status::ESCALATED);
});

it('boosts priority one step and marks boosted', function () {
    $t = ticket();
    $t->priority = Priority::LOW;
    $t->boostPriority();
    expect($t->priority)->toBe(Priority::MEDIUM)->and($t->boosted)->toBeTrue();
});

it('caps boost at CRITICAL', function () {
    $t = ticket();
    $t->priority = Priority::CRITICAL;
    $t->boostPriority();
    expect($t->priority)->toBe(Priority::CRITICAL);
});

it('only boosts once via boosted flag contract', function () {
    // boostPriority sets boosted=true; callers gate on it.
    $t = ticket();
    $t->boostPriority();
    expect($t->boosted)->toBeTrue();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/TicketTest.php`
Expected: FAIL — `HandlerResult` / `Ticket` not found.

- [ ] **Step 3: Write HandlerResult and Ticket**

`app/Support/Ticketing/HandlerResult.php`:
```php
<?php

namespace App\Support\Ticketing;

enum HandlerResult
{
    case Pass;
    case Stop;
}
```

`app/Support/Ticketing/Ticket.php`:
```php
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
        $this->priority = match ($this->priority) {
            Priority::LOW => Priority::MEDIUM,
            Priority::MEDIUM => Priority::HIGH,
            Priority::HIGH, Priority::CRITICAL => Priority::CRITICAL,
        };
        $this->boosted = true;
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
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/TicketTest.php`
Expected: PASS (7 tests).

- [ ] **Step 5: Commit**

```bash
git add app/ tests/Unit/Ticketing/TicketTest.php
git commit -m "feat: add HandlerResult enum and Ticket DTO"
```

---

## Task 4: Abstract Handler (chain template, no extensions yet)

**Files:**
- Create: `app/Support/Ticketing/Handlers/Handler.php`
- Test: `tests/Unit/Ticketing/HandlerTest.php`

**Interfaces:**
- Consumes: `Ticket`, `HandlerResult`.
- Produces: abstract `App\Support\Ticketing\Handlers\Handler` with `setNext(Handler): Handler` (returns the next handler for chaining), `final handle(Ticket): void` template that: marks visited, increments `handlerCount`, calls `process`, on `Stop` returns, on `Pass` forwards to `next` or else marks ESCALATED + audit `"reached end of chain unhandled"`. `abstract protected process(Ticket): HandlerResult`. `protected id(): string` returns short class name minus `Handler` suffix.

Note: circular guard, boost, and stats are added in later tasks. Build the minimal template first.

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/HandlerTest.php`:
```php
<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Handlers\Handler;
use App\Support\Ticketing\Ticket;

// Minimal stub handlers for testing the base template.
class TestStopHandler extends Handler
{
    protected function process(Ticket $ticket): HandlerResult
    {
        $ticket->addAudit("[{$this->id()}] handled");
        $ticket->markResolved();
        return HandlerResult::Stop;
    }
}

class TestPassHandler extends Handler
{
    protected function process(Ticket $ticket): HandlerResult
    {
        $ticket->addAudit("[{$this->id()}] passing");
        return HandlerResult::Pass;
    }
}

function makeTicket(): Ticket
{
    return new Ticket('T999', 'Sam', Priority::LOW, Category::ACCOUNT, 'd');
}

it('stops the chain when a handler returns Stop', function () {
    $head = new TestPassHandler();
    $head->setNext(new TestStopHandler());

    $t = makeTicket();
    $head->handle($t);

    expect($t->status)->toBe(Status::RESOLVED)
        ->and($t->handlerCount)->toBe(2)
        ->and($t->auditLog)->toBe(['[TestPass] passing', '[TestStop] handled']);
});

it('marks the ticket escalated when the chain ends unhandled', function () {
    $head = new TestPassHandler();

    $t = makeTicket();
    $head->handle($t);

    expect($t->status)->toBe(Status::ESCALATED)
        ->and($t->auditLog)->toContain('[TestPass] reached end of chain unhandled');
});

it('setNext returns the next handler for fluent chaining', function () {
    $a = new TestPassHandler();
    $b = new TestStopHandler();
    expect($a->setNext($b))->toBe($b);
});

it('derives handler id from class name', function () {
    expect((new TestStopHandler())->name())->toBe('TestStop');
});
```

Note: this test references a public `name()` method on `Handler` (used later by stats). Add it now.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/HandlerTest.php`
Expected: FAIL — `Handler` class not found.

- [ ] **Step 3: Write the abstract Handler**

`app/Support/Ticketing/Handlers/Handler.php`:
```php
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
        $ticket->markVisited($this->id());
        $ticket->handlerCount++;

        $result = $this->process($ticket);

        if ($result === HandlerResult::Stop) {
            return;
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
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/HandlerTest.php`
Expected: PASS (4 tests).

- [ ] **Step 5: Commit**

```bash
git add app/ tests/Unit/Ticketing/HandlerTest.php
git commit -m "feat: add abstract Handler chain template"
```

---

## Task 5: BasicSupportHandler (L1)

**Files:**
- Create: `app/Support/Ticketing/Handlers/BasicSupportHandler.php`
- Test: `tests/Unit/Ticketing/BasicSupportHandlerTest.php`

**Interfaces:**
- Consumes: `Handler`, `Ticket`, `HandlerResult`, enums.
- Produces: `BasicSupportHandler`. `canHandle` rule: `priority==LOW && category==ACCOUNT` → `markResolved()` + audit `"[BasicSupport] Handling {id}: {desc}"`, return `Stop`. Else audit `"[BasicSupport] Cannot handle {id}, passing to next..."`, return `Pass`.

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/BasicSupportHandlerTest.php`:
```php
<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\BasicSupportHandler;
use App\Support\Ticketing\Ticket;

it('handles LOW + ACCOUNT tickets', function () {
    $t = new Ticket('T001', 'Alice', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    (new BasicSupportHandler())->handle($t);

    expect($t->status)->toBe(Status::RESOLVED)
        ->and($t->auditLog)->toContain('[BasicSupport] Handling T001: Forgot password');
});

it('passes on anything else', function (Priority $p, Category $c) {
    $t = new Ticket('T009', 'X', $p, $c, 'd');
    (new BasicSupportHandler())->handle($t);

    expect($t->status)->toBe(Status::ESCALATED) // fell off the end of a 1-link chain
        ->and($t->auditLog)->toContain('[BasicSupport] Cannot handle T009, passing to next...');
})->with([
    [Priority::LOW, Category::TECHNICAL],
    [Priority::MEDIUM, Category::ACCOUNT],
    [Priority::HIGH, Category::BUG],
    [Priority::CRITICAL, Category::BUSINESS],
]);
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/BasicSupportHandlerTest.php`
Expected: FAIL — class not found.

- [ ] **Step 3: Write the handler**

`app/Support/Ticketing/Handlers/BasicSupportHandler.php`:
```php
<?php

namespace App\Support\Ticketing\Handlers;

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Ticket;

class BasicSupportHandler extends Handler
{
    protected function process(Ticket $ticket): HandlerResult
    {
        if ($ticket->priority === Priority::LOW && $ticket->category === Category::ACCOUNT) {
            $ticket->addAudit("[{$this->id()}] Handling {$ticket->id}: {$ticket->description}");
            $ticket->markResolved();
            return HandlerResult::Stop;
        }

        $ticket->addAudit("[{$this->id()}] Cannot handle {$ticket->id}, passing to next...");
        return HandlerResult::Pass;
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/BasicSupportHandlerTest.php`
Expected: PASS (5 tests).

- [ ] **Step 5: Commit**

```bash
git add app/ tests/Unit/Ticketing/BasicSupportHandlerTest.php
git commit -m "feat: add BasicSupportHandler (L1)"
```

---

## Task 6: TechnicalSupportHandler (L2)

**Files:**
- Create: `app/Support/Ticketing/Handlers/TechnicalSupportHandler.php`
- Test: `tests/Unit/Ticketing/TechnicalSupportHandlerTest.php`

**Interfaces:**
- Produces: `TechnicalSupportHandler`. `canHandle`: `priority ∈ {LOW,MEDIUM} && category ∈ {TECHNICAL,BUG}` → resolve + audit `"[TechnicalSupport] Handling {id}: {desc}"`, `Stop`. Else pass audit, `Pass`.

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/TechnicalSupportHandlerTest.php`:
```php
<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\TechnicalSupportHandler;
use App\Support\Ticketing\Ticket;

it('handles LOW/MEDIUM + TECHNICAL/BUG', function (Priority $p, Category $c) {
    $t = new Ticket('T010', 'Bob', $p, $c, 'API returns 404');
    (new TechnicalSupportHandler())->handle($t);
    expect($t->status)->toBe(Status::RESOLVED);
})->with([
    [Priority::LOW, Category::TECHNICAL],
    [Priority::MEDIUM, Category::TECHNICAL],
    [Priority::LOW, Category::BUG],
    [Priority::MEDIUM, Category::BUG],
]);

it('passes on HIGH or non-technical categories', function (Priority $p, Category $c) {
    $t = new Ticket('T011', 'Bob', $p, $c, 'd');
    (new TechnicalSupportHandler())->handle($t);
    expect($t->status)->toBe(Status::ESCALATED)
        ->and($t->auditLog)->toContain('[TechnicalSupport] Cannot handle T011, passing to next...');
})->with([
    [Priority::HIGH, Category::BUG],
    [Priority::LOW, Category::ACCOUNT],
    [Priority::MEDIUM, Category::BUSINESS],
]);
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/TechnicalSupportHandlerTest.php`
Expected: FAIL — class not found.

- [ ] **Step 3: Write the handler**

`app/Support/Ticketing/Handlers/TechnicalSupportHandler.php`:
```php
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
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/TechnicalSupportHandlerTest.php`
Expected: PASS (7 tests).

- [ ] **Step 5: Commit**

```bash
git add app/ tests/Unit/Ticketing/TechnicalSupportHandlerTest.php
git commit -m "feat: add TechnicalSupportHandler (L2)"
```

---

## Task 7: EngineeringHandler (L3)

**Files:**
- Create: `app/Support/Ticketing/Handlers/EngineeringHandler.php`
- Test: `tests/Unit/Ticketing/EngineeringHandlerTest.php`

**Interfaces:**
- Produces: `EngineeringHandler`. `canHandle`: `priority==HIGH && category ∈ {BUG,TECHNICAL}` → resolve + audit, `Stop`. Else pass audit, `Pass`.

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/EngineeringHandlerTest.php`:
```php
<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\EngineeringHandler;
use App\Support\Ticketing\Ticket;

it('handles HIGH + BUG/TECHNICAL', function (Category $c) {
    $t = new Ticket('T020', 'C', Priority::HIGH, $c, 'Database crashes hourly');
    (new EngineeringHandler())->handle($t);
    expect($t->status)->toBe(Status::RESOLVED)
        ->and($t->auditLog)->toContain('[Engineering] Handling T020: Database crashes hourly');
})->with([Category::BUG, Category::TECHNICAL]);

it('passes on non-HIGH or unsupported categories', function (Priority $p, Category $c) {
    $t = new Ticket('T021', 'C', $p, $c, 'd');
    (new EngineeringHandler())->handle($t);
    expect($t->status)->toBe(Status::ESCALATED)
        ->and($t->auditLog)->toContain('[Engineering] Cannot handle T021, passing to next...');
})->with([
    [Priority::MEDIUM, Category::BUG],
    [Priority::CRITICAL, Category::TECHNICAL],
    [Priority::HIGH, Category::ACCOUNT],
]);
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/EngineeringHandlerTest.php`
Expected: FAIL — class not found.

- [ ] **Step 3: Write the handler**

`app/Support/Ticketing/Handlers/EngineeringHandler.php`:
```php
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
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/EngineeringHandlerTest.php`
Expected: PASS (5 tests).

- [ ] **Step 5: Commit**

```bash
git add app/ tests/Unit/Ticketing/EngineeringHandlerTest.php
git commit -m "feat: add EngineeringHandler (L3)"
```

---

## Task 8: ManagementHandler (L4, CRITICAL→ESCALATED)

**Files:**
- Create: `app/Support/Ticketing/Handlers/ManagementHandler.php`
- Test: `tests/Unit/Ticketing/ManagementHandlerTest.php`

**Interfaces:**
- Produces: `ManagementHandler`. `canHandle`: `priority==CRITICAL` (any category) → **markEscalated** + audit `"[Management] Handling CRITICAL ticket {id}: {desc}"`, `Stop`. Else pass audit, `Pass`. (Management is NOT a catch-all; the base owns dead-end escalation.)

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/ManagementHandlerTest.php`:
```php
<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\ManagementHandler;
use App\Support\Ticketing\Ticket;

it('escalates CRITICAL tickets of any category', function (Category $c) {
    $t = new Ticket('T030', 'Vip', Priority::CRITICAL, $c, 'VIP client data breach');
    (new ManagementHandler())->handle($t);
    expect($t->status)->toBe(Status::ESCALATED)
        ->and($t->auditLog)->toContain('[Management] Handling CRITICAL ticket T030: VIP client data breach');
})->with([Category::BUSINESS, Category::BUG, Category::TECHNICAL, Category::ACCOUNT]);

it('passes on non-critical tickets', function () {
    $t = new Ticket('T031', 'Vip', Priority::HIGH, Category::BUSINESS, 'd');
    (new ManagementHandler())->handle($t);
    expect($t->status)->toBe(Status::ESCALATED) // fell off the end of a 1-link chain
        ->and($t->auditLog)->toContain('[Management] Cannot handle T031, passing to next...');
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/ManagementHandlerTest.php`
Expected: FAIL — class not found.

- [ ] **Step 3: Write the handler**

`app/Support/Ticketing/Handlers/ManagementHandler.php`:
```php
<?php

namespace App\Support\Ticketing\Handlers;

use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Ticket;

class ManagementHandler extends Handler
{
    protected function process(Ticket $ticket): HandlerResult
    {
        if ($ticket->priority === Priority::CRITICAL) {
            $ticket->addAudit("[{$this->id()}] Handling CRITICAL ticket {$ticket->id}: {$ticket->description}");
            $ticket->markEscalated();
            return HandlerResult::Stop;
        }

        $ticket->addAudit("[{$this->id()}] Cannot handle {$ticket->id}, passing to next...");
        return HandlerResult::Pass;
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/ManagementHandlerTest.php`
Expected: PASS (5 tests).

- [ ] **Step 5: Commit**

```bash
git add app/ tests/Unit/Ticketing/ManagementHandlerTest.php
git commit -m "feat: add ManagementHandler (L4, CRITICAL->ESCALATED)"
```

---

## Task 9: ChainBuilder + dynamic reconfig + the 4 spec examples

**Files:**
- Create: `app/Support/Ticketing/ChainBuilder.php`
- Test: `tests/Unit/Ticketing/ChainBuilderTest.php`

**Interfaces:**
- Consumes: all four handlers.
- Produces: `App\Support\Ticketing\ChainBuilder` with `static make(): self`, `basic()`, `technical(bool $offHours = false)`, `engineering()`, `management()`, plus `withSpam()` / `withDuplicate()` added later (not yet). `build(): ?Handler` links all added handlers via `setNext` and returns the head (or null if empty). `stats(): array` returns `[handlerName => processedCount]` — relies on a `processedCount()` method added in Task 12; until then `stats()` returns names mapped to `0`. For this task, assert on chain routing and dynamic skip only.

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/ChainBuilderTest.php`:
```php
<?php

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Ticket;

function fullChain(): \App\Support\Ticketing\Handlers\Handler
{
    return ChainBuilder::make()->basic()->technical()->engineering()->management()->build();
}

it('routes the four spec examples correctly', function () {
    $chain = fullChain();

    $t1 = new Ticket('T001', 'Alice', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    $t2 = new Ticket('T002', 'Bob', Priority::HIGH, Category::BUG, 'App crashes on login');
    $t3 = new Ticket('T003', 'Carol', Priority::CRITICAL, Category::BUSINESS, 'VIP client data breach');
    $t4 = new Ticket('T004', 'Dave', Priority::MEDIUM, Category::BUSINESS, 'Invoice question');

    foreach ([$t1, $t2, $t3, $t4] as $t) {
        $chain->handle($t);
    }

    expect($t1->status)->toBe(Status::RESOLVED)
        ->and($t1->auditLog)->toContain('[BasicSupport] Handling T001: Forgot password');

    expect($t2->status)->toBe(Status::RESOLVED)
        ->and($t2->auditLog)->toContain('[Engineering] Handling T002: App crashes on login')
        ->and($t2->auditLog)->toContain('[BasicSupport] Cannot handle T002, passing to next...')
        ->and($t2->auditLog)->toContain('[TechnicalSupport] Cannot handle T002, passing to next...');

    expect($t3->status)->toBe(Status::ESCALATED)
        ->and($t3->auditLog)->toContain('[Management] Handling CRITICAL ticket T003: VIP client data breach');

    expect($t4->status)->toBe(Status::ESCALATED)
        ->and($t4->auditLog)->toContain('reached end of chain unhandled');
});

it('dynamically skips L2 when offHours is true', function () {
    // MEDIUM/TECHNICAL would be handled by L2 normally; with L2 skipped it must fall through.
    $chain = ChainBuilder::make()->basic()->technical(offHours: true)->engineering()->management()->build();

    $t = new Ticket('T100', 'Eve', Priority::MEDIUM, Category::TECHNICAL, 'API 404');
    $chain->handle($t);

    expect($t->auditLog)->not->toContain('[TechnicalSupport] Handling T100: API 404')
        ->and($t->auditLog)->not->toContain('[TechnicalSupport] Cannot handle T100, passing to next...');
});

it('returns null when no handlers added', function () {
    expect(ChainBuilder::make()->build())->toBeNull();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/ChainBuilderTest.php`
Expected: FAIL — `ChainBuilder` not found.

- [ ] **Step 3: Write the ChainBuilder**

`app/Support/Ticketing/ChainBuilder.php`:
```php
<?php

namespace App\Support\Ticketing;

use App\Support\Ticketing\Handlers\BasicSupportHandler;
use App\Support\Ticketing\Handlers\EngineeringHandler;
use App\Support\Ticketing\Handlers\Handler;
use App\Support\Ticketing\Handlers\ManagementHandler;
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
            $out[$handler->name()] = method_exists($handler, 'processedCount')
                ? $handler->processedCount()
                : 0;
        }
        return $out;
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/ChainBuilderTest.php`
Expected: PASS (3 tests).

- [ ] **Step 5: Run the full suite**

Run: `php artisan test`
Expected: all tests PASS.

- [ ] **Step 6: Commit**

```bash
git add app/ tests/Unit/Ticketing/ChainBuilderTest.php
git commit -m "feat: add ChainBuilder with dynamic skip and spec example routing"
```

---

## Task 10: Circular-chain guard

**Files:**
- Modify: `app/Support/Ticketing/Handlers/Handler.php` (add guard at top of `handle()`)
- Test: `tests/Unit/Ticketing/CircularGuardTest.php`

**Interfaces:**
- Consumes: `Ticket::wasVisitedBy`, `Ticket::markEscalated`, `Ticket::addAudit`.
- Produces: `handle()` aborts (audit `"[{id}] circular link detected, stopping"` + ESCALATED) when re-entering a handler already in `visitedHandlers`. Prevents infinite loops on a misconfigured circular chain.

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/CircularGuardTest.php`:
```php
<?php

use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\BasicSupportHandler;
use App\Support\Ticketing\Handlers\TechnicalSupportHandler;
use App\Support\Ticketing\Ticket;

it('stops a circular chain and marks the ticket escalated', function () {
    $a = new BasicSupportHandler();
    $b = new TechnicalSupportHandler();
    $a->setNext($b);
    $b->setNext($a); // circular: A -> B -> A

    // MEDIUM/BUSINESS is handled by neither, so it would loop forever without the guard.
    $t = new Ticket('T500', 'Loop', Priority::MEDIUM, Category::BUSINESS, 'd');
    $a->handle($t);

    expect($t->status)->toBe(Status::ESCALATED)
        ->and($t->auditLog)->toContain('[BasicSupport] circular link detected, stopping')
        // must not have run forever; chain terminated after one revisited handler
        ->and(count(array_filter($t->auditLog, fn ($l) => str_contains($l, 'circular link detected'))))->toBe(1);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/CircularGuardTest.php`
Expected: FAIL (likely a fatal "maximum execution nesting level"/timeout, or assertion failure — no guard present). If it errors rather than fails cleanly, that confirms the bug.

- [ ] **Step 3: Add the guard to Handler**

Modify `Handler::handle()` to insert the guard before `markVisited`:

`app/Support/Ticketing/Handlers/Handler.php` — replace the `handle` method body's opening with:
```php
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
        // ... rest unchanged
```

(Full method after edit, for clarity:)
```php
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

        if ($this->next !== null) {
            $this->next->handle($ticket);
        } else {
            $ticket->addAudit("[{$this->id()}] reached end of chain unhandled");
            $ticket->markEscalated();
        }
    }
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/CircularGuardTest.php`
Expected: PASS (1 test).

- [ ] **Step 5: Run full suite**

Run: `php artisan test`
Expected: all PASS.

- [ ] **Step 6: Commit**

```bash
git add app/ tests/Unit/Ticketing/CircularGuardTest.php
git commit -m "feat: add circular-chain guard to Handler"
```

---

## Task 11: Priority boosting (after 3 declines)

**Files:**
- Modify: `app/Support/Ticketing/Handlers/Handler.php` (add boost in the `Pass` branch)
- Test: `tests/Unit/Ticketing/PriorityBoostTest.php`

**Interfaces:**
- Consumes: `Ticket::passedCount`, `Ticket::boosted`, `Ticket::boostPriority()`.
- Produces: in `handle()`, when `process` returns `Pass`: increment `$ticket->passedCount`; if `passedCount >= 3 && !boosted` → record old priority, `boostPriority()`, audit `"[System] priority auto-boosted from {old} to {new} after {passedCount} handlers"`; then forward to next. Only handlers after the 3rd decline see the boosted priority.

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/PriorityBoostTest.php`:
```php
<?php

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Ticket;

it('boosts priority once after three handlers decline', function () {
    // MEDIUM/BUSINESS is declined by L1, L2, L3, then falls off the end.
    // After the 3rd decline the priority is boosted MEDIUM -> HIGH before reaching L4.
    $chain = ChainBuilder::make()->basic()->technical()->engineering()->management()->build();

    $t = new Ticket('T600', 'Boost', Priority::MEDIUM, Category::BUSINESS, 'd');
    $chain->handle($t);

    expect($t->boosted)->toBeTrue()
        ->and($t->priority)->toBe(Priority::HIGH)
        ->and($t->auditLog)->toContain('[System] priority auto-boosted from MEDIUM to HIGH after 3 handlers')
        ->and($t->status)->toBe(Status::ESCALATED); // L4 only handles CRITICAL, so dead-end
});

it('does not boost when a handler resolves the ticket first', function () {
    // HIGH/BUG is resolved by L3; only 2 declines (L1, L2) precede it -> no boost.
    $chain = ChainBuilder::make()->basic()->technical()->engineering()->management()->build();

    $t = new Ticket('T601', 'NoBoost', Priority::HIGH, Category::BUG, 'd');
    $chain->handle($t);

    expect($t->boosted)->toBeFalse()
        ->and($t->priority)->toBe(Priority::HIGH)
        ->and($t->status)->toBe(Status::RESOLVED);
});

it('boosts at most once', function () {
    // 4-handler chain, ticket declined by all four -> boost fires exactly once.
    $chain = ChainBuilder::make()->basic()->technical()->engineering()->management()->build();

    $t = new Ticket('T602', 'Once', Priority::LOW, Category::BUSINESS, 'd'); // declined by all four
    $chain->handle($t);

    $boostLines = array_filter($t->auditLog, fn ($l) => str_contains($l, 'priority auto-boosted'));
    expect(count($boostLines))->toBe(1)
        ->and($t->priority)->toBe(Priority::MEDIUM); // boosted once: LOW -> MEDIUM
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/PriorityBoostTest.php`
Expected: FAIL — `boosted` stays false / no boost audit line.

- [ ] **Step 3: Add the boost to Handler**

Modify the `Pass` branch of `handle()`:

`app/Support/Ticketing/Handlers/Handler.php` — replace the `else` forwarding section with:
```php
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
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/PriorityBoostTest.php`
Expected: PASS (3 tests).

- [ ] **Step 5: Run full suite**

Run: `php artisan test`
Expected: all PASS. (If the Task 9 `routes the four spec examples` test now fails on an assertion that the boost audit line unexpectedly appears, that test intentionally only asserts `toContain('reached end of chain unhandled')` for T004 — the extra boost line is allowed. No change needed.)

- [ ] **Step 6: Commit**

```bash
git add app/ tests/Unit/Ticketing/PriorityBoostTest.php
git commit -m "feat: auto-boost priority after three handler declines"
```

---

## Task 12: Handler statistics

**Files:**
- Modify: `app/Support/Ticketing/Handlers/Handler.php` (add `processedCount` counter + accessor)
- Test: `tests/Unit/Ticketing/HandlerStatsTest.php`

**Interfaces:**
- Produces: each `Handler` tracks how many tickets it *owned* (`Stop`). Add `private int $processedCount = 0;` incremented in the `Stop` branch, and `public function processedCount(): int`. Update `ChainBuilder::stats()` to call `$handler->processedCount()` directly (drop the `method_exists` guard now that the method always exists).

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/HandlerStatsTest.php`:
```php
<?php

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Ticket;

it('counts tickets each handler owned', function () {
    $builder = ChainBuilder::make()->basic()->technical()->engineering()->management();
    $chain = $builder->build();

    // L1 owns LOW/ACCOUNT
    $chain->handle(new Ticket('S1', 'a', Priority::LOW, Category::ACCOUNT, 'pw'));
    // L3 owns HIGH/BUG
    $chain->handle(new Ticket('S2', 'b', Priority::HIGH, Category::BUG, 'crash'));
    // L4 owns CRITICAL/*
    $chain->handle(new Ticket('S3', 'c', Priority::CRITICAL, Category::BUSINESS, 'breach'));

    $stats = $builder->stats();

    expect($stats['BasicSupport'])->toBe(1)
        ->and($stats['TechnicalSupport'])->toBe(0)
        ->and($stats['Engineering'])->toBe(1)
        ->and($stats['Management'])->toBe(1);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/HandlerStatsTest.php`
Expected: FAIL — `processedCount()` undefined or counts all 0.

- [ ] **Step 3: Add the counter and accessor**

In `Handler`, add a property and increment on `Stop`:

`app/Support/Ticketing/Handlers/Handler.php` — add near the `next` property:
```php
    private ?Handler $next = null;
    private int $processedCount = 0;

    public function processedCount(): int
    {
        return $this->processedCount;
    }
```
And in the `Stop` branch of `handle()`:
```php
        if ($result === HandlerResult::Stop) {
            $this->processedCount++;
            return;
        }
```

Then simplify `ChainBuilder::stats()` to:
```php
    public function stats(): array
    {
        $out = [];
        foreach ($this->handlers as $handler) {
            $out[$handler->name()] = $handler->processedCount();
        }
        return $out;
    }
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/HandlerStatsTest.php`
Expected: PASS (1 test).

- [ ] **Step 5: Run full suite**

Run: `php artisan test`
Expected: all PASS.

- [ ] **Step 6: Commit**

```bash
git add app/ tests/Unit/Ticketing/HandlerStatsTest.php
git commit -m "feat: track per-handler processed counts"
```

---

## Task 13: SpamFilterHandler middleware (advisory)

**Files:**
- Create: `app/Support/Ticketing/Handlers/Middleware/SpamFilterHandler.php`
- Modify: `app/Support/Ticketing/ChainBuilder.php` (add `withSpam()`)
- Test: `tests/Unit/Ticketing/SpamFilterHandlerTest.php`

**Interfaces:**
- Produces: `SpamFilterHandler(array $blocklist = ['casino','viagra','lottery']) extends Handler`. `process`: lowercases description; if it contains any blocklist token → push `'SPAM'` to `$ticket->flags`, audit `"[SpamFilter] flagged possible spam ('{token}')"`; always return `Pass`. Middleware never stops the chain.
- `ChainBuilder::withSpam(array $blocklist = [...])` prepends/appends the handler (order = call order; it is added at the point called).

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/SpamFilterHandlerTest.php`:
```php
<?php

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Handlers\Middleware\SpamFilterHandler;
use App\Support\Ticketing\Ticket;

it('flags spam and still lets the ticket through for normal routing', function () {
    $head = ChainBuilder::make()
        ->withSpam()
        ->basic()
        ->engineering()
        ->management()
        ->build();

    $t = new Ticket('T700', 'Spam', Priority::LOW, Category::ACCOUNT, 'Click for casino bonus');
    $head->handle($t);

    expect($t->flags)->toContain('SPAM')
        ->and($t->auditLog)->toContain("[SpamFilter] flagged possible spam ('casino')")
        ->and($t->status)->toBe(Status::RESOLVED); // BasicSupport still handled it
});

it('does not flag clean descriptions', function () {
    $head = ChainBuilder::make()->withSpam()->basic()->build();
    $t = new Ticket('T701', 'Clean', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    $head->handle($t);

    expect($t->flags)->toBe([])
        ->and($t->status)->toBe(Status::RESOLVED);
});
```

(If the anonymous-class snippet causes issues, drop it — the real assertions use `ChainBuilder::make()->withSpam()`.)

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/SpamFilterHandlerTest.php`
Expected: FAIL — `SpamFilterHandler` / `withSpam()` not found.

- [ ] **Step 3: Write the middleware handler**

`app/Support/Ticketing/Handlers/Middleware/SpamFilterHandler.php`:
```php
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
```

- [ ] **Step 4: Add `withSpam()` to ChainBuilder**

In `app/Support/Ticketing/ChainBuilder.php`, add the import and method:
```php
use App\Support\Ticketing\Handlers\Middleware\SpamFilterHandler;
```
```php
    public function withSpam(array $blocklist = ['casino', 'viagra', 'lottery']): self
    {
        $this->handlers[] = new SpamFilterHandler($blocklist);
        return $this;
    }
```

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/SpamFilterHandlerTest.php`
Expected: PASS (2 tests).

- [ ] **Step 6: Commit**

```bash
git add app/ tests/Unit/Ticketing/SpamFilterHandlerTest.php
git commit -m "feat: add SpamFilterHandler advisory middleware"
```

---

## Task 14: DuplicateDetectorHandler middleware (advisory)

**Files:**
- Create: `app/Support/Ticketing/Handlers/Middleware/DuplicateDetectorHandler.php`
- Modify: `app/Support/Ticketing/ChainBuilder.php` (add `withDuplicate()`)
- Test: `tests/Unit/Ticketing/DuplicateDetectorHandlerTest.php`

**Interfaces:**
- Produces: `DuplicateDetectorHandler extends Handler`. Holds a private `array $seen = []`. `process`: if `$ticket->description` is already in `$seen` → push `'DUPLICATE'`, audit `"[DuplicateDetector] duplicate detected"`; else add description to `$seen`. Always return `Pass`.

- [ ] **Step 1: Write the failing test**

`tests/Unit/Ticketing/DuplicateDetectorHandlerTest.php`:
```php
<?php

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Ticket;

it('flags a repeated description and still routes normally', function () {
    $chain = ChainBuilder::make()->withDuplicate()->basic()->engineering()->management()->build();

    $first  = new Ticket('T800', 'A', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    $second = new Ticket('T801', 'B', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    $chain->handle($first);
    $chain->handle($second);

    expect($first->flags)->toBe([])                       // first sighting: not a duplicate
        ->and($second->flags)->toContain('DUPLICATE')
        ->and($second->auditLog)->toContain('[DuplicateDetector] duplicate detected')
        ->and($second->status)->toBe(Status::RESOLVED);   // still routed through to BasicSupport
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Ticketing/DuplicateDetectorHandlerTest.php`
Expected: FAIL — class / `withDuplicate()` not found.

- [ ] **Step 3: Write the middleware handler**

`app/Support/Ticketing/Handlers/Middleware/DuplicateDetectorHandler.php`:
```php
<?php

namespace App\Support\Ticketing\Handlers\Middleware;

use App\Support\Ticketing\HandlerResult;
use App\Support\Ticketing\Handlers\Handler;
use App\Support\Ticketing\Ticket;

class DuplicateDetectorHandler extends Handler
{
    /** @var string[] */
    private array $seen = [];

    protected function process(Ticket $ticket): HandlerResult
    {
        if (in_array($ticket->description, $this->seen, true)) {
            $ticket->flags[] = 'DUPLICATE';
            $ticket->addAudit("[{$this->id()}] duplicate detected");
        } else {
            $this->seen[] = $ticket->description;
        }
        return HandlerResult::Pass;
    }
}
```

- [ ] **Step 4: Add `withDuplicate()` to ChainBuilder**

In `app/Support/Ticketing/ChainBuilder.php`, add the import and method:
```php
use App\Support\Ticketing\Handlers\Middleware\DuplicateDetectorHandler;
```
```php
    public function withDuplicate(): self
    {
        $this->handlers[] = new DuplicateDetectorHandler();
        return $this;
    }
```

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test tests/Unit/Ticketing/DuplicateDetectorHandlerTest.php`
Expected: PASS (1 test).

- [ ] **Step 6: Commit**

```bash
git add app/ tests/Unit/Ticketing/DuplicateDetectorHandlerTest.php
git commit -m "feat: add DuplicateDetectorHandler advisory middleware"
```

---

## Task 15: `tickets:demo` artisan command

**Files:**
- Create: `app/Console/Commands/TicketsDemoCommand.php`
- Test: `tests/Feature/Console/TicketsDemoCommandTest.php`

**Interfaces:**
- Produces: `php artisan tickets:demo` builds the default four-handler chain and runs the four spec tickets, printing each ticket's audit log and final status. Exits 0.

- [ ] **Step 1: Write the failing test**

`tests/Feature/Console/TicketsDemoCommandTest.php`:
```php
<?php

it('runs the demo command and prints the four ticket ids', function () {
    $this->artisan('tickets:demo')
        ->assertSuccessful()
        ->expectsOutputToContain('T001')
        ->expectsOutputToContain('T002')
        ->expectsOutputToContain('T003')
        ->expectsOutputToContain('T004');
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Console/TicketsDemoCommandTest.php`
Expected: FAIL — command not registered.

- [ ] **Step 3: Write the command**

`app/Console/Commands/TicketsDemoCommand.php`:
```php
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
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/Console/TicketsDemoCommandTest.php`
Expected: PASS (1 test).

- [ ] **Step 5: Run the command manually for a visual check**

Run: `php artisan tickets:demo`
Expected: prints audit trails for T001–T004; T001 RESOLVED, T002 RESOLVED, T003 ESCALATED, T004 ESCALATED.

- [ ] **Step 6: Commit**

```bash
git add app/ tests/Feature/Console/TicketsDemoCommandTest.php
git commit -m "feat: add tickets:demo artisan command"
```

---

## Task 16: Full integration test (core + all extensions together)

**Files:**
- Test: `tests/Unit/Ticketing/IntegrationTest.php`

**Interfaces:**
- Consumes: every component. Verifies a chain with middleware + all four handlers + boosting + stats behaves end-to-end.

- [ ] **Step 1: Write the test**

`tests/Unit/Ticketing/IntegrationTest.php`:
```php
<?php

use App\Support\Ticketing\ChainBuilder;
use App\Support\Ticketing\Enums\Category;
use App\Support\Ticketing\Enums\Priority;
use App\Support\Ticketing\Enums\Status;
use App\Support\Ticketing\Ticket;

it('routes a mixed batch through the full chain with middleware', function () {
    $builder = ChainBuilder::make()
        ->withSpam()
        ->withDuplicate()
        ->basic()
        ->technical()
        ->engineering()
        ->management();
    $chain = $builder->build();

    $clean = new Ticket('I1', 'A', Priority::LOW, Category::ACCOUNT, 'Forgot password');
    $spam  = new Ticket('I2', 'B', Priority::LOW, Category::ACCOUNT, 'casino bonus');
    $dupe  = new Ticket('I3', 'C', Priority::LOW, Category::ACCOUNT, 'Forgot password');

    $chain->handle($clean);
    $chain->handle($spam);
    $chain->handle($dupe);

    // Clean ticket resolved by L1, no flags.
    expect($clean->status)->toBe(Status::RESOLVED)->and($clean->flags)->toBe([]);

    // Spam flagged but still routed to L1 and resolved.
    expect($spam->flags)->toContain('SPAM')->and($spam->status)->toBe(Status::RESOLVED);

    // Duplicate flagged (same description as clean) but still resolved.
    expect($dupe->flags)->toContain('DUPLICATE')->and($dupe->status)->toBe(Status::RESOLVED);

    // L1 handled all three.
    $stats = $builder->stats();
    expect($stats['BasicSupport'])->toBe(3);
});

it('boosts and escalates an unresolvable ticket through the full chain', function () {
    $chain = ChainBuilder::make()->basic()->technical()->engineering()->management()->build();
    $t = new Ticket('I4', 'D', Priority::MEDIUM, Category::BUSINESS, 'Invoice question');
    $chain->handle($t);

    expect($t->boosted)->toBeTrue()
        ->and($t->priority)->toBe(Priority::HIGH)
        ->and($t->status)->toBe(Status::ESCALATED);
});
```

- [ ] **Step 2: Run the test**

Run: `php artisan test tests/Unit/Ticketing/IntegrationTest.php`
Expected: PASS (2 tests). This is a verification task — all components already exist; if it fails, debug the specific interaction.

- [ ] **Step 3: Run the entire suite**

Run: `php artisan test`
Expected: all tests PASS.

- [ ] **Step 4: Commit**

```bash
git add tests/Unit/Ticketing/IntegrationTest.php
git commit -m "test: add full integration test for ticket chain"
```

---

## Done

All five extensions implemented (logging via audit trail, spam + duplicate middleware, circular guard, priority boosting, handler statistics), all four spec examples verified, dynamic chain reconfig proven, full Pest suite green.
