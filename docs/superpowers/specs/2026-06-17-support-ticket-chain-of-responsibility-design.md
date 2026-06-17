# Support Ticket System — Chain of Responsibility

**Date:** 2026-06-17
**Stack:** Laravel (latest), Pest 3, SQLite (default driver), PHP 8.4
**Status:** Approved design — pending implementation plan

## 1. Purpose

A self-contained demonstration of the **Chain of Responsibility** pattern: a support
ticket flows through an ordered list of handlers; the first handler that can process
it does so, and the chain stops. Decoupling (handlers know nothing of each other) and
runtime reconfigurability (chain can be reordered / skipped / extended without touching
handler code) are the goals being demonstrated.

This is a design-pattern exercise. It is **not** part of the Laravel educational-platform
API and requires **no persistence, controllers, or migrations**.

## 2. Scope

**In scope:**
- Core pattern: enums, Ticket DTO, abstract Handler, four terminal handlers, fluent chain builder.
- All five optional extensions: logging (audit trail), middleware (spam + duplicate), circular-chain guard, priority boosting, handler statistics.
- Pest test suite.
- One artisan command (`tickets:demo`) printing the four spec examples end-to-end.

**Out of scope (YAGNI):**
- Eloquent models / persistence / migrations (tickets are in-memory objects).
- HTTP routes, controllers, API resources.
- Authentication / RBAC.

## 3. Resolved decisions

| # | Decision |
|---|---|
| D1 | **Language/runtime:** PHP 8.4, Laravel latest, Pest 3, SQLite as default DB driver. |
| D2 | **Level 4 semantics:** Management is `CRITICAL`-only. It is **not** a catch-all. The base `Handler` owns end-of-chain ESCALATED when `next` is null. (Example 4, `MEDIUM/BUSINESS`, therefore falls off the chain and is marked ESCALATED by the base.) |
| D3 | **Management handling:** when Management matches a CRITICAL ticket it sets status to **ESCALATED** (escalation is the action), not RESOLVED. All other terminal handlers set **RESOLVED**. |
| D4 | **Priority boosting:** when a ticket is **declined by 3 handlers** (3 `Pass` results, i.e. 3 handlers that ran `process` and chose not to handle it), its priority is bumped one level **in place**, *before being forwarded*, so only subsequent handlers see the new priority. No restart, no re-injection from the head. (Boost fires on declines, not mere visits — otherwise a handler at position 3 would see an altered priority and mishandle tickets like Example 2.) |
| D5 | **Middleware:** advisory. Spam/Duplicate handlers log a flag and **always pass** the ticket along. They never stop the chain. |

## 4. Core types

### Enums (backed, `app/Support/Ticketing/Enums/`)
- `Priority`: `LOW`, `MEDIUM`, `HIGH`, `CRITICAL`.
- `Category`: `ACCOUNT`, `TECHNICAL`, `BUG`, `BUSINESS`.
- `Status`: `PENDING`, `IN_PROGRESS`, `RESOLVED`, `ESCALATED`.

### `HandlerResult` enum
- `Pass` — handler did not (or chose not to) own the ticket; chain continues.
- `Stop` — handler owned the ticket; chain halts.

### `Ticket` DTO (`app/Support/Ticketing/Ticket.php`)
Fields:
- `id` (string), `customerName` (string)
- `priority` (Priority), `category` (Category), `description` (string)
- `status` (Status, default `PENDING`)
- `auditLog` (list of strings) — every handler that touches the ticket appends a line
- `flags` (list of strings) — advisory notes from middleware (e.g. `"SPAM"`, `"DUPLICATE"`)
- `visitedHandlers` (list of handler identifiers) — used by the circular guard
- `handlerCount` (int) — number of handlers that have run `process` (visibility/statistics)
- `passedCount` (int) — number of handlers that declined (`Pass`); **drives the boost**
- `boosted` (bool) — guard so a ticket only boosts once

Methods:
- `addAudit(string $line): void`
- `markVisited(string $handlerId): void`
- `wasVisitedBy(string $handlerId): bool`
- `boostPriority(): void` — one step up the Priority order, capped at `CRITICAL`; sets `boosted = true`
- `markResolved(): void` — sets status `RESOLVED`
- `markEscalated(): void` — sets status `ESCALATED`

## 5. Abstract `Handler` (`app/Support/Ticketing/Handlers/Handler.php`)

Template method `handle(Ticket $t): void`, **final** so cross-cutting logic cannot be bypassed:

1. **Circular guard:** if `$t->wasVisitedBy($this->id())` → append audit `"circular link detected at {id}"`, `markEscalated()`, return.
2. `$t->markVisited($this->id())`; increment `$t->handlerCount`.
3. `$result = $this->process($t)` — subclass logic.
4. If `$result === Stop` → return (this handler owned it).
5. Else (`Pass` — this handler declined): increment `$t->passedCount`. **Priority boost:** if `passedCount >= 3` and `!boosted` → `boostPriority()`, append audit `"priority auto-boosted from {old} to {new} after {passedCount} handlers"`.
6. If `next` exists, `$this->next->handle($t)`; else `$t->markEscalated()` and append audit `"reached end of chain unhandled"`.

Members:
- `setNext(Handler $h): Handler` — stores and **returns** `$h` for fluent chaining (`a->setNext(b)->setNext(c)`).
- `protected id(): string` — handler identifier for the audit/visit log (e.g. `"BasicSupport"`).
- `abstract protected process(Ticket $t): HandlerResult`.

## 6. Terminal handlers (`app/Support/Ticketing/Handlers/`)

Each implements `process`. `canHandle(Ticket): bool` is a private helper.

| Handler | `canHandle` | On match | On miss |
|---|---|---|---|
| `BasicSupportHandler` | `priority == LOW && category == ACCOUNT` | status RESOLVED, audit `"[BasicSupport] Handling {id}: {desc}"`, Stop | audit `"[BasicSupport] Cannot handle {id}, passing to next..."`, Pass |
| `TechnicalSupportHandler` | `priority ∈ {LOW, MEDIUM} && category ∈ {TECHNICAL, BUG}` | RESOLVED + audit, Stop | pass audit, Pass |
| `EngineeringHandler` | `priority == HIGH && category ∈ {BUG, TECHNICAL}` | RESOLVED + audit, Stop | pass audit, Pass |
| `ManagementHandler` | `priority == CRITICAL` (any category) | **ESCALATED** + audit `"[Management] Handling CRITICAL ticket {id}: {desc}"`, Stop | pass audit, Pass |

## 7. Middleware handlers (advisory — always `Pass`)

`app/Support/Ticketing/Handlers/Middleware/`

- **`SpamFilterHandler`** — `matches()` = description contains a configured blocklist token (default `['casino', 'viagra', 'lottery']`). On match: push flag `"SPAM"`, append audit `"[SpamFilter] flagged possible spam"`. Always returns `Pass`.
- **`DuplicateDetectorHandler`** — holds an in-memory set of seen descriptions. On each ticket: if description already in set → push flag `"DUPLICATE"`, append audit `"[DuplicateDetector] duplicate detected"`; else add description to set. Always returns `Pass`.

## 8. Chain builder (`app/Support/Ticketing/ChainBuilder.php`)

Fluent client-facing builder. Pushing/skipping is done here so handlers stay decoupled.

```
$head = ChainBuilder::make()
    ->withSpam()              // optional; omit to skip
    ->withDuplicate()         // optional; omit to skip
    ->basic()
    ->technical(offHours: false)   // offHours: true OMITS L2 (dynamic reconfig)
    ->engineering()
    ->management()
    ->build();                // returns the head Handler, or null if empty
```

- Each `->xxx()` appends one handler to an internal list and links `setNext` at `build()` time.
- `->technical(offHours: true)` simply does not append — proves the chain is runtime-configurable.
- `->stats(): array` returns per-handler processed counts after tickets have run.

## 9. Demo command (`app/Console/Commands/TicketsDemoCommand.php`)

`php artisan tickets:demo` — builds the default chain (no middleware), submits the four
spec tickets, and prints each ticket's audit log and final status, reproducing the
expected example outputs.

## 10. Routing verification (spec examples)

| Ticket | Priority | Category | Path | Final status |
|---|---|---|---|---|
| T001 | LOW | ACCOUNT | L1 | RESOLVED |
| T002 | HIGH | BUG | L1 → L2 → L3 | RESOLVED |
| T003 | CRITICAL | BUSINESS | L1 → L2 → L3 → L4 | ESCALATED |
| T004 | MEDIUM | BUSINESS | L1 → L2 → L3 → dead end | ESCALATED (base) |

## 11. Test plan (Pest)

Location: `tests/Unit/Ticketing/` (and/or `tests/Feature/` for the command).

- `TicketTest`: DTO construction, default status, boost caps at CRITICAL, boost is once-only.
- `HandlerMatrixTest`: for each terminal handler, a truth table of `canHandle` across all priority×category combos.
- `ChainExamplesTest`: the four spec examples — exact audit output and final status.
- `DynamicChainTest`: same ticket routed through full chain vs. chain with L2 skipped, asserting different landing handler.
- `CircularGuardTest`: wire `A->setNext(B); B->setNext(A)`; assert ticket is ESCALATED and not infinitely looped.
- `PriorityBoostTest`: craft a ticket that passes ≥3 handlers before matching; assert priority was bumped once and audit records it.
- `MiddlewareTest`: spam ticket is flagged + still routed normally (RESOLVED/ESCALATED per its priority/category); duplicate ticket is flagged + still routed.
- `HandlerStatsTest`: after submitting several tickets, assert each handler's processed count.
- `TicketsDemoCommandTest`: invoke command, assert it exits 0 and prints the T001–T004 markers.

## 12. Non-goals / risks

- **No persistence.** If requirements later need stored tickets, introduce an Eloquent model + migration then; the DTO is the seam.
- **In-memory duplicate store** is per-`DuplicateDetectorHandler` instance and not shared across requests — acceptable for a demo; flagged if real dedup is needed.
