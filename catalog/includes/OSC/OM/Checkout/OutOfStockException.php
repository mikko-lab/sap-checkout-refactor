<?php

namespace OSC\OM\Checkout;

/**
 * Mirrors the redirect at checkout_process.php line 66
 * (OSCOM::redirect('shopping_cart.php')) when STOCK_CHECK finds a
 * shortage and STOCK_ALLOW_CHECKOUT is off. CheckoutOrchestrator throws
 * this instead of calling OSCOM::redirect() itself -- the page-level
 * checkout_process.php shell catches it and performs the actual redirect.
 * This keeps the orchestrator free of static HTTP-layer calls, and is a
 * deliberate structural decision -- see DECISIONS.md.
 */
class OutOfStockException extends \RuntimeException
{
}
