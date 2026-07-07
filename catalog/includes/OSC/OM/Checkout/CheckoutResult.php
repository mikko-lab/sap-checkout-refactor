<?php

namespace OSC\OM\Checkout;

/**
 * Return value of CheckoutOrchestrator::finalize(): the persisted order id
 * and the composed confirmation email body (already sent by the time this
 * is returned -- see CheckoutOrchestrator). The shell uses these to log /
 * display success and then proceeds with payment_modules->after_process(),
 * cart reset, and session cleanup, none of which the orchestrator does
 * itself (page-level session/HTTP concerns -- see CONTEXT.md scope).
 */
class CheckoutResult
{
    public function __construct(
        public readonly string $orderId,
        public readonly string $emailBody
    ) {
    }
}
