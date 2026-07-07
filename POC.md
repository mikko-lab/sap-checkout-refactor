# POC.md

**This is a portfolio proof-of-concept demonstrating an AI-native legacy
modernization workflow — it is not a contribution to osCommerce and is not
affiliated with the osCommerce project.**

All PoC work lives on the [`poc/checkout-modernization`](../../tree/poc/checkout-modernization)
branch; `master` is kept identical to upstream `osCommerce/oscommerce2`.
See the [branch comparison](../../compare/master...poc/checkout-modernization)
for the full, reviewable diff — including the git history back to the
2015 commit the PoC's key finding is built on.

Read these in order:

- [`CONTEXT.md`](../../blob/poc/checkout-modernization/CONTEXT.md) — what the
  target code (`catalog/checkout_process.php` + 4 dependencies) does,
  written before any extraction code was touched
- [`WORKFLOW.md`](../../blob/poc/checkout-modernization/WORKFLOW.md) — an
  honest process record, including what went wrong on the first attempt
- [`DECISIONS.md`](../../blob/poc/checkout-modernization/DECISIONS.md) —
  every structural decision and its rationale, dated

The original osCommerce codebase is MIT-licensed; `LICENSE.md` is preserved
unmodified from upstream.
