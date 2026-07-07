<?php

namespace OSC\OM\Checkout;

/**
 * Extracted from catalog/checkout_process.php (osCommerce, copyright 2016).
 *
 * Orchestrates the rajattu (scoped) end-to-end order-finalization flow this
 * PoC targets: stock check -> order persistence -> totals -> per-product
 * writes -> confirmation email compose & send.
 *
 * Deliberately OUT of scope (stays in the checkout_process.php page shell,
 * per CONTEXT.md sections 3 and 8):
 *  - the guard/redirect clauses at the top of the page (login, empty cart,
 *    missing shipping/payment selection, cartID hack check)
 *  - payment/shipping module construction and selection validation
 *  - order_total_modules->process() (the caller still runs this and passes
 *    the result in, since it depends on the live module registry)
 *  - payment_modules->before_process()/after_process()
 *  - cart reset and $_SESSION key cleanup, and the final redirect
 *
 * @see OutOfStockException for how the STOCK_CHECK abort (line 66) is
 *      represented without the orchestrator calling OSCOM::redirect() itself.
 */
class CheckoutOrchestrator
{
    public function __construct(
        private StockChecker $stockChecker,
        private OrderPersister $orderPersister,
        private OrderConfirmationEmail $emailComposer
    ) {
    }

    /**
     * @param array{
     *   products: array,
     *   stockCheckEnabled: bool,
     *   stockLimited: bool,
     *   stockAllowCheckout: bool,
     *   downloadEnabled: bool,
     *   orderRow: array,
     *   orderTotals: array,
     *   orderStatusId: mixed,
     *   customerNotified: bool,
     *   comments: mixed,
     *   formatProductLine: callable(array $product): string,
     *   emailContext: array,
     *   mailer: object{send: callable(string $to, ?string $toName, string $subject, string $body): void},
     *   customerEmail: string,
     *   customerName: string,
     *   extraOrderEmailsTo: ?string,
     *   emailSubject: string,
     * } $input
     *
     * @throws OutOfStockException mirrors checkout_process.php line 66
     */
    public function finalize(array $input): CheckoutResult
    {
        $products = $input['products'];

        // Mirrors checkout_process.php lines 57-68 (STOCK_CHECK), run
        // BEFORE any persistence -- the original redirects to the cart
        // without having written anything, and this preserves that.
        if ($input['stockCheckEnabled']
            && !$input['stockAllowCheckout']
            && $this->stockChecker->anyOutOfStock($products)
        ) {
            throw new OutOfStockException();
        }

        // Mirrors lines 94-155.
        $orderId = $this->orderPersister->persistOrder($input['orderRow']);
        $this->orderPersister->persistOrderTotals($orderId, $input['orderTotals']);
        $this->orderPersister->persistOrderStatusHistory(
            $orderId,
            $input['orderStatusId'],
            $input['customerNotified'],
            $input['comments']
        );

        // Mirrors lines 160-290: per-product stock update, bestseller
        // counter, orders_products/-attributes/-download persistence, and
        // accumulation of the plain-text product listing for the email.
        $productsOrderedText = '';

        foreach ($products as $product) {
            if ($input['stockLimited']) {
                $this->stockChecker->updateStockForProduct(
                    $product,
                    $input['downloadEnabled'],
                    $input['stockAllowCheckout']
                );
            }

            $this->stockChecker->incrementOrderedCount($product);

            $orderProductsId = $this->orderPersister->persistOrderProduct($orderId, $product);
            $attributesLabel = $this->orderPersister->persistProductAttributes(
                $orderId,
                $orderProductsId,
                $product,
                $input['downloadEnabled']
            );

            $productsOrderedText .= ($input['formatProductLine'])($product) . $attributesLabel . "\n";
        }

        // Mirrors lines 292-330.
        $emailContext = $input['emailContext'];
        $emailContext['orderId'] = $orderId;
        $emailContext['productsOrderedText'] = $productsOrderedText;
        $emailContext['orderTotals'] = $input['orderTotals'];

        $emailBody = $this->emailComposer->compose($emailContext);

        // Mirrors lines 328-337: send to the customer, then optionally to
        // SEND_EXTRA_ORDER_EMAILS_TO with the identical body.
        ($input['mailer'])->send($input['customerEmail'], $input['customerName'], $input['emailSubject'], $emailBody);

        if (!empty($input['extraOrderEmailsTo'])) {
            ($input['mailer'])->send($input['extraOrderEmailsTo'], null, $input['emailSubject'], $emailBody);
        }

        return new CheckoutResult($orderId, $emailBody);
    }
}
