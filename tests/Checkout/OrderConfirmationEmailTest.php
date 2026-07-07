<?php

namespace Tests\Checkout;

use OSC\OM\Checkout\OrderConfirmationEmail;
use PHPUnit\Framework\TestCase;

class OrderConfirmationEmailTest extends TestCase
{
    private function baseContext(array $overrides = []): array
    {
        return array_merge([
            'separator' => '----------------',
            'storeName' => 'Test Store',
            'orderNumberLabel' => 'Order Number:',
            'orderId' => '555',
            'invoiceUrlLabel' => 'Invoice URL:',
            'invoiceUrl' => 'https://shop.example/account_history_info.php?order_id=555',
            'dateOrderedLabel' => 'Date Ordered:',
            'dateOrderedText' => '07/07/2026',
            'comments' => null,
            'productsLabel' => 'Products',
            'productsOrderedText' => "1 x Widget (ABC-1) = 9.99\n",
            'orderTotals' => [
                ['title' => 'Subtotal:', 'text' => '9.99'],
                ['title' => 'Total:', 'text' => '9.99'],
            ],
            'isVirtual' => false,
            'deliveryAddressLabel' => 'Delivery Address',
            'deliveryAddressText' => "John Doe\nMain St 1\n",
            'billingAddressLabel' => 'Billing Address',
            'billingAddressText' => "John Doe\nMain St 1\n",
            'paymentMethodLabel' => 'Payment Method',
            'paymentMethodText' => null,
            'paymentFooterText' => null,
        ], $overrides);
    }

    public function testFullHappyPathMatchesExpectedLayoutExactly(): void
    {
        $composer = new OrderConfirmationEmail();

        $body = $composer->compose($this->baseContext([
            'comments' => 'Please gift wrap.',
            'paymentMethodText' => 'Credit Card',
            'paymentFooterText' => 'Thank you for your order.',
        ]));

        $expected =
            "Test Store\n" .
            "----------------\n" .
            "Order Number: 555\n" .
            "Invoice URL: https://shop.example/account_history_info.php?order_id=555\n" .
            "Date Ordered: 07/07/2026\n\n" .
            "Please gift wrap.\n\n" .
            "Products\n" .
            "----------------\n" .
            "1 x Widget (ABC-1) = 9.99\n" .
            "----------------\n" .
            "Subtotal: 9.99\n" .
            "Total: 9.99\n" .
            "\nDelivery Address\n" .
            "----------------\n" .
            "John Doe\nMain St 1\n" .
            "\n" .
            "\nBilling Address\n" .
            "----------------\n" .
            "John Doe\nMain St 1\n" .
            "\n\n" .
            "Payment Method\n" .
            "----------------\n" .
            "Credit Card\n\n" .
            "Thank you for your order.\n\n";

        $this->assertSame($expected, $body);
    }

    public function testCommentsBlockOmittedWhenEmpty(): void
    {
        $composer = new OrderConfirmationEmail();

        $body = $composer->compose($this->baseContext(['comments' => '']));

        $this->assertStringNotContainsString('Please gift wrap', $body);
        // no blank comment block: date line is followed directly by "Products"
        $this->assertStringContainsString("Date Ordered: 07/07/2026\n\nProducts", $body);
    }

    public function testDeliveryAddressOmittedForVirtualContent(): void
    {
        $composer = new OrderConfirmationEmail();

        $body = $composer->compose($this->baseContext(['isVirtual' => true]));

        $this->assertStringNotContainsString('Delivery Address', $body);
        $this->assertStringContainsString('Billing Address', $body);
    }

    public function testPaymentBlockOmittedWhenNoPaymentModuleResolved(): void
    {
        $composer = new OrderConfirmationEmail();

        $body = $composer->compose($this->baseContext([
            'paymentMethodText' => null,
            'paymentFooterText' => 'Should never appear',
        ]));

        $this->assertStringNotContainsString('Payment Method', $body);
        $this->assertStringNotContainsString('Should never appear', $body);
    }

    public function testPaymentFooterOmittedWhenNotSetEvenWithPaymentMethod(): void
    {
        $composer = new OrderConfirmationEmail();

        $body = $composer->compose($this->baseContext([
            'paymentMethodText' => 'Bank Transfer',
            'paymentFooterText' => null,
        ]));

        $this->assertStringContainsString("Bank Transfer\n\n", $body);
        $this->assertStringNotContainsString('Thank you', $body);
    }

    public function testOrderTotalsAreStrippedOfHtmlTags(): void
    {
        $composer = new OrderConfirmationEmail();

        $body = $composer->compose($this->baseContext([
            'orderTotals' => [
                ['title' => '<b>Total:</b>', 'text' => '<strong>9.99</strong>'],
            ],
        ]));

        $this->assertStringContainsString('Total: 9.99', $body);
        $this->assertStringNotContainsString('<b>', $body);
        $this->assertStringNotContainsString('<strong>', $body);
    }
}
