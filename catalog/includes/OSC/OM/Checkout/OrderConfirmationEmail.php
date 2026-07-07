<?php

namespace OSC\OM\Checkout;

/**
 * Extracted from catalog/checkout_process.php (osCommerce, copyright 2016),
 * lines 292-330: the order-confirmation email BODY TEXT, separated from
 * sending it (sending stays with OSC\OM\Mail, invoked by the orchestrator).
 *
 * This is a pure string formatter deliberately: localized labels
 * (OSCOM::getDef()), the delivery/billing address text
 * (tep_address_label(), which reads $_SESSION and queries the DB), and
 * comment escaping (HTML::outputProtected()) are all resolved by the
 * CALLER (CheckoutOrchestrator, which already needs Registry/session
 * access for everything else). That keeps this unit's tests free of any
 * OSC\OM static-call or session/DB stubbing -- see DECISIONS.md.
 *
 * All string concatenation order and conditionals below match
 * checkout_process.php lines 292-330 exactly.
 */
class OrderConfirmationEmail
{
    /**
     * @param array{
     *   separator: string,
     *   storeName: string,
     *   orderNumberLabel: string,
     *   orderId: string,
     *   invoiceUrlLabel: string,
     *   invoiceUrl: string,
     *   dateOrderedLabel: string,
     *   dateOrderedText: string,
     *   comments: ?string,
     *   productsLabel: string,
     *   productsOrderedText: string,
     *   orderTotals: array,
     *   isVirtual: bool,
     *   deliveryAddressLabel: string,
     *   deliveryAddressText: string,
     *   billingAddressLabel: string,
     *   billingAddressText: string,
     *   paymentMethodLabel: string,
     *   paymentMethodText: ?string,
     *   paymentFooterText: ?string,
     * } $context
     */
    public function compose(array $context): string
    {
        $separator = $context['separator'];

        $body = $context['storeName'] . "\n" .
                $separator . "\n" .
                $context['orderNumberLabel'] . ' ' . $context['orderId'] . "\n" .
                $context['invoiceUrlLabel'] . ' ' . $context['invoiceUrl'] . "\n" .
                $context['dateOrderedLabel'] . ' ' . $context['dateOrderedText'] . "\n\n";

        if (!empty($context['comments'])) {
            $body .= $context['comments'] . "\n\n";
        }

        $body .= $context['productsLabel'] . "\n" .
                 $separator . "\n" .
                 $context['productsOrderedText'] .
                 $separator . "\n";

        foreach ($context['orderTotals'] as $total) {
            $body .= strip_tags($total['title']) . ' ' . strip_tags($total['text']) . "\n";
        }

        if (!$context['isVirtual']) {
            $body .= "\n" . $context['deliveryAddressLabel'] . "\n" .
                      $separator . "\n" .
                      $context['deliveryAddressText'] . "\n";
        }

        $body .= "\n" . $context['billingAddressLabel'] . "\n" .
                 $separator . "\n" .
                 $context['billingAddressText'] . "\n\n";

        if ($context['paymentMethodText'] !== null) {
            $body .= $context['paymentMethodLabel'] . "\n" .
                     $separator . "\n";
            $body .= $context['paymentMethodText'] . "\n\n";

            if (!empty($context['paymentFooterText'])) {
                $body .= $context['paymentFooterText'] . "\n\n";
            }
        }

        return $body;
    }
}
