# DECISIONS.md

Architecture decision log for the `checkout_process.php` modernization PoC.
Same format as [qubit-harness/DECISIONS.md](https://github.com/mikko-lab/qubit-harness/blob/main/DECISIONS.md):
append-only, dated entries, prose over ceremony. No formal Context/
Alternatives/Consequences template — just what was decided and why.

---

### 2026-07-07 — Mirror osCommerce's real git history instead of starting from a fresh commit

Cloned `osCommerce/oscommerce2` directly (`git clone` + repoint `origin` to
the private mirror) rather than copying the five target files into an empty
repo. The git history — including the exact commit that introduced the
stock-decrement bug documented below — is itself part of the evidence this
PoC produces. Starting fresh would have thrown that away.

### 2026-07-07 — composer.json scoped ONLY to the new `OSC\OM\Checkout` namespace

PSR-4 autoload maps `OSC\OM\Checkout\` to `catalog/includes/OSC/OM/Checkout/`
and nothing else. The rest of osCommerce keeps loading through its existing
`require()` chain, completely unmodified. This is a deliberate "Clean Core"
boundary (the term SAP itself uses for S/4HANA extensibility): new,
testable code lives in a clearly separated namespace instead of the whole
application being migrated onto Composer autoloading in one step. Explicit
user instruction, not an inference — see WORKFLOW.md.

### 2026-07-07 — New units live in `OSC\OM\Checkout`, not `catalog/includes/classes/` or a top-level `src/`

Asked before writing any extraction code (per the kickoff prompt's explicit
"pause before big structural decisions" rule). Three options were on the
table: a namespaced folder under the existing `OSC\OM` root (chosen), a
namespace-free folder matching the `order.php`/`payment.php` convention, or
a fully separate top-level `src/`. `OSC\OM\Checkout` won because it sits
next to `Registry`/`Db`/`Mail` — the exact infrastructure these units
depend on — and because the repo has zero autoloading today, so *some*
composer.json was unavoidable regardless of which folder was picked. A
top-level `src/` would have been the bigger departure from "realistic
incremental step" that the kickoff prompt explicitly warned against.

### 2026-07-07 — Constructor-injected `Db`/`Language`, not `Registry::get()` calls inside the new units

Every extracted class (`StockChecker`, `OrderPersister`) takes its `Db`-like
and `Language`-like collaborators through the constructor instead of
reaching into `Registry::get('Db')` internally, the way `order.php` and
`order_total.php` do. `Registry` is a service locator; calling it from
inside a unit makes that unit untestable without a real (or globally
mocked) registry. The composition root — `CheckoutOrchestrator`'s caller in
the checkout_process.php shell — still calls `Registry::get('Db')` exactly
once and threads it down. This is the one place this PoC intentionally
diverges from the existing pattern, and it's the change that makes
PHPUnit testing possible at all without booting the full application.

### 2026-07-07 — `StockChecker` owns every write to the `products` table; `OrderPersister` owns every write to `orders*` tables

The bestseller counter (`products_ordered`, checkout_process.php lines
212-216) isn't stock-availability logic, but it writes to the same
`products` table as the quantity decrement and status deactivation. Rather
than splitting `products`-table writes across two classes by "business
meaning," the split is by target table: `StockChecker` = `products`,
`OrderPersister` = everything `orders_*`. One table, one owner.

### 2026-07-07 — Preserved a confirmed upstream bug in the stock-decrement condition rather than fixing it

`checkout_process.php` line 195 comments "do not decrement quantities if
products_attributes_filename exists"; the condition on line 196
(`(DOWNLOAD_ENABLED != 'true') || tep_not_null($Qstock->value('products_attributes_filename'))`)
does the opposite — it decrements exactly when a download file *is*
attached, and leaves stock untouched when it isn't. Confirmed via
`git blame`: the pre-2015 code read `(!$stock_values['products_attributes_filename'])`,
matching the comment; commit `619b10002` ("db class usage", Harald Ponce de
Leon, 2015-04-16) rewrote it to `tep_not_null(...)` while migrating off the
old `tep_db_*()` API — `tep_not_null($x)` is the logical opposite of `!$x`,
not a syntax-only substitute. Everything else in that commit is a
mechanical 1:1 port (`tep_db_perform` → `$OSCOM_Db->save`, raw SQL →
prepared statements), so this reads as an accidental sign inversion in an
otherwise-routine refactor, not an intentional behavior change. It has
shipped this way for 10+ years and is still present in upstream `master`.
`StockChecker::updateStockForProduct()` reproduces the current (buggy)
condition exactly, with an inline comment pointing here. Per the kickoff
instructions: found, documented, **not** silently fixed as part of a
structural move — that would conflate two different kinds of change.
This is also the finding that caught itself: `StockCheckerTest` was
originally written to match the 2006 *comment's* stated intent, and it
failed against the (correct, faithful) implementation — see WORKFLOW.md.

### 2026-07-07 — `OrderConfirmationEmail` is a pure string formatter; it does not call `OSCOM::getDef()`, `tep_address_label()`, or `HTML::outputProtected()` itself

All three are legitimate parts of the existing `OSC\OM` infrastructure the
kickoff prompt asked to keep leaning on — but `OSCOM::getDef()` reads
static language-registry state, `tep_address_label()` reads `$_SESSION`
and queries the DB directly, and `HTML::outputProtected()` is a one-line
escape call. Wrapping all three in fakes just to unit-test string
concatenation would have added more test-harness code than production
code. `CheckoutOrchestrator`'s caller (which already needs `Registry`
and `$_SESSION` access for everything else in the page shell) resolves
these to plain strings before calling `compose()`. The tradeoff: this
unit's tests prove the *template logic* (which blocks appear when, in
what order) is correct, not that the labels/addresses themselves are
correctly resolved — that responsibility stays with the untouched,
already-battle-tested `tep_address_label()` and `OSCOM::getDef()`.

### 2026-07-07 — `STOCK_CHECK` abort is an `OutOfStockException`, not a direct `OSCOM::redirect()` call

checkout_process.php line 66 redirects straight to `shopping_cart.php`
when stock is short and checkout isn't allowed. `OSCOM::redirect()` is a
static call with a real HTTP header side effect — calling it from inside
`CheckoutOrchestrator` would make the abort path untestable without
mocking a static method. Throwing `OutOfStockException` instead lets
`CheckoutOrchestratorTest::testOutOfStockAbortsBeforeAnyPersistence()`
assert the more important invariant directly: when this exception fires,
*zero* database writes and *zero* emails have happened. The
checkout_process.php shell catches the exception and performs the actual
redirect — that one line is the only place this behavior touches
`OSCOM::redirect()` at all.

### 2026-07-07 — Raw `$order->products[$i]['id']` preserved (not `tep_get_prid()`) in the attribute-lookup query binding

Every other `:products_id` binding in this flow uses `tep_get_prid($product['id'])`
to strip a possible `{option}{value}` suffix from the cart's composite
product ID. The attribute lookup (checkout_process.php line 260) is the
one exception — it binds the raw `id`. `bindInt()` casts to `(int)`
either way, and PHP's numeric-string parsing means the practical result
is very likely identical in every real case, but this was not verified
against `DbStatement::bindInt()`'s exact PDO parameter-binding behavior
under every input shape. `OrderPersister::persistProductAttributes()`
reproduces the raw-`id` binding exactly rather than "fixing" it to be
consistent with the rest of the file. See CONTEXT.md section 6a.

### 2026-07-07 — Test doubles load the real `general.php` for `tep_get_prid()`/`tep_not_null()` instead of reimplementing them as stubs

Both functions are pure (no DB/session access along the code paths the new
units exercise). `tests/bootstrap.php` requires the actual
`catalog/includes/functions/general.php` rather than hand-writing
lookalike stubs, so the tests exercise the genuine legacy implementation —
including its exact `{`-splitting behavior in `tep_get_prid()` — rather
than this PoC's guess at what that implementation does.

### 2026-07-07 — `FakeDbStatement` auto-fetches on first `value()`/`valueInt()`/`hasValue()` access, matching `OSC\OM\DbStatement::valueMixed()`

Found by a failing test, not designed up front: `OrderPersisterTest`'s
attribute-persistence tests came back with empty values because the fake
statement required an explicit `->fetch()` call before `->value()` would
return anything. The real `DbStatement::valueMixed()` does
`if (!isset($this->result)) { $this->fetch(); }` before reading a column —
it fetches lazily on first access. That's *why* checkout_process.php's
attribute-lookup block (lines 259-271) never calls `->fetch()` explicitly;
it doesn't need to. `FakeDbStatement` now reproduces that auto-fetch, and
`FakeDb::registerQuery()` was extended to serve a *sequence* of single rows
across repeated `prepare()` calls to the same query text, since a product
with two attributes triggers two separate `prepare()`/`execute()` calls
that each need their own canned row.
