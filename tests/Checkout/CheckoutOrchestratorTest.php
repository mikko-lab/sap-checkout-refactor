<?php

namespace Tests\Checkout;

use OSC\OM\Checkout\CheckoutOrchestrator;
use OSC\OM\Checkout\OrderConfirmationEmail;
use OSC\OM\Checkout\OrderPersister;
use OSC\OM\Checkout\OutOfStockException;
use OSC\OM\Checkout\StockChecker;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeDb;
use Tests\Support\FakeMailer;

class CheckoutOrchestratorTest extends TestCase
{
    private function fakeLanguage(int $id = 1)
    {
        return new class($id) {
            public function __construct(private int $id) {}
            public function getId() { return $this->id; }
        };
    }

    private function baseInput(FakeMailer $mailer, array $overrides = []): array
    {
        return array_merge([
            'products' => [
                ['id' => 1, 'qty' => 2, 'name' => 'Widget', 'model' => 'W-1', 'price' => 5.0, 'final_price' => 5.0, 'tax' => 0.0],
            ],
            'stockCheckEnabled' => true,
            'stockLimited' => true,
            'stockAllowCheckout' => true,
            'downloadEnabled' => false,
            'orderRow' => ['customers_id' => 42],
            'orderTotals' => [['title' => 'Total:', 'text' => '10.00', 'value' => 10.0, 'code' => 'ot_total', 'sort_order' => 1]],
            'orderStatusId' => 1,
            'customerNotified' => true,
            'comments' => '',
            'formatProductLine' => fn (array $p) => $p['qty'] . ' x ' . $p['name'] . "\n",
            'emailContext' => [
                'separator' => '---',
                'storeName' => 'Test Store',
                'orderNumberLabel' => 'Order:',
                'invoiceUrlLabel' => 'Invoice:',
                'invoiceUrl' => 'https://shop.example/order/1',
                'dateOrderedLabel' => 'Date:',
                'dateOrderedText' => '07/07/2026',
                'comments' => null,
                'productsLabel' => 'Products',
                'isVirtual' => false,
                'deliveryAddressLabel' => 'Delivery',
                'deliveryAddressText' => "Jane Doe\n",
                'billingAddressLabel' => 'Billing',
                'billingAddressText' => "Jane Doe\n",
                'paymentMethodLabel' => 'Payment',
                'paymentMethodText' => null,
                'paymentFooterText' => null,
            ],
            'mailer' => $mailer,
            'customerEmail' => 'jane@example.com',
            'customerName' => 'Jane Doe',
            'extraOrderEmailsTo' => null,
            'emailSubject' => 'Your order confirmation',
        ], $overrides);
    }

    private function makeOrchestrator(FakeDb $db): CheckoutOrchestrator
    {
        return new CheckoutOrchestrator(
            new StockChecker($db, fn ($id, $qty) => ''),
            new OrderPersister($db, $this->fakeLanguage()),
            new OrderConfirmationEmail()
        );
    }

    public function testHappyPathPersistsOrderAndSendsOneEmail(): void
    {
        $db = new FakeDb(firstInsertId: 700);
        $mailer = new FakeMailer();
        $orchestrator = $this->makeOrchestrator($db);

        $result = $orchestrator->finalize($this->baseInput($mailer));

        $this->assertSame('700', $result->orderId);
        $this->assertStringContainsString('2 x Widget', $result->emailBody);
        $this->assertCount(1, $mailer->sent);
        $this->assertSame('jane@example.com', $mailer->sent[0]['to']);
        $this->assertSame($result->emailBody, $mailer->sent[0]['body']);

        $tables = array_column($db->saveCalls, 'table');
        $this->assertContains('orders', $tables);
        $this->assertContains('orders_total', $tables);
        $this->assertContains('orders_status_history', $tables);
        $this->assertContains('orders_products', $tables);
    }

    public function testOutOfStockAbortsBeforeAnyPersistence(): void
    {
        $db = new FakeDb();
        $mailer = new FakeMailer();
        $orchestrator = new CheckoutOrchestrator(
            new StockChecker($db, fn ($id, $qty) => '<span>Out of Stock</span>'),
            new OrderPersister($db, $this->fakeLanguage()),
            new OrderConfirmationEmail()
        );

        $this->expectException(OutOfStockException::class);

        try {
            $orchestrator->finalize($this->baseInput($mailer, ['stockAllowCheckout' => false]));
        } finally {
            $this->assertSame([], $db->saveCalls, 'no DB writes must happen once stock check aborts');
            $this->assertSame([], $mailer->sent, 'no email must be sent once stock check aborts');
        }
    }

    public function testOutOfStockButCheckoutAllowedProceedsAnyway(): void
    {
        $db = new FakeDb();
        $mailer = new FakeMailer();
        $orchestrator = new CheckoutOrchestrator(
            new StockChecker($db, fn ($id, $qty) => '<span>Out of Stock</span>'),
            new OrderPersister($db, $this->fakeLanguage()),
            new OrderConfirmationEmail()
        );

        $result = $orchestrator->finalize($this->baseInput($mailer, ['stockAllowCheckout' => true]));

        $this->assertNotEmpty($result->orderId);
        $this->assertCount(1, $mailer->sent);
    }

    public function testStockCheckDisabledSkipsShortageEntirely(): void
    {
        $db = new FakeDb();
        $mailer = new FakeMailer();
        $orchestrator = new CheckoutOrchestrator(
            new StockChecker($db, fn ($id, $qty) => '<span>Out of Stock</span>'),
            new OrderPersister($db, $this->fakeLanguage()),
            new OrderConfirmationEmail()
        );

        $result = $orchestrator->finalize($this->baseInput($mailer, [
            'stockCheckEnabled' => false,
            'stockAllowCheckout' => false,
        ]));

        $this->assertNotEmpty($result->orderId);
    }

    public function testExtraOrderEmailsRecipientGetsIdenticalBody(): void
    {
        $db = new FakeDb();
        $mailer = new FakeMailer();
        $orchestrator = $this->makeOrchestrator($db);

        $result = $orchestrator->finalize($this->baseInput($mailer, [
            'extraOrderEmailsTo' => 'owner@example.com',
        ]));

        $this->assertCount(2, $mailer->sent);
        $this->assertSame('owner@example.com', $mailer->sent[1]['to']);
        $this->assertNull($mailer->sent[1]['toName']);
        $this->assertSame($result->emailBody, $mailer->sent[1]['body']);
    }

    public function testStockNotLimitedSkipsStockUpdateButStillCountsOrder(): void
    {
        $db = new FakeDb();
        $db->registerQuery('select products_quantity from :table_products where', [
            ['products_quantity' => 10],
        ]);
        $mailer = new FakeMailer();
        $orchestrator = $this->makeOrchestrator($db);

        $orchestrator->finalize($this->baseInput($mailer, ['stockLimited' => false]));

        $this->assertSame(
            [],
            array_filter($db->saveCalls, fn ($call) => $call['table'] === 'products' && isset($call['data']['products_quantity'])),
            'stock quantity must not be touched when STOCK_LIMITED is off'
        );
        $this->assertStringContainsString('products_ordered = products_ordered', implode(' ', $db->preparedStatements));
    }

    public function testMultipleProductsAreListedInOrder(): void
    {
        $db = new FakeDb(firstInsertId: 800);
        $mailer = new FakeMailer();
        $orchestrator = $this->makeOrchestrator($db);

        $result = $orchestrator->finalize($this->baseInput($mailer, [
            'products' => [
                ['id' => 1, 'qty' => 1, 'name' => 'Widget', 'model' => 'W-1', 'price' => 5.0, 'final_price' => 5.0, 'tax' => 0.0],
                ['id' => 2, 'qty' => 3, 'name' => 'Gadget', 'model' => 'G-2', 'price' => 8.0, 'final_price' => 8.0, 'tax' => 0.0],
            ],
        ]));

        $widgetPos = strpos($result->emailBody, '1 x Widget');
        $gadgetPos = strpos($result->emailBody, '3 x Gadget');

        $this->assertNotFalse($widgetPos);
        $this->assertNotFalse($gadgetPos);
        $this->assertLessThan($gadgetPos, $widgetPos, 'products must appear in the email in the order they were processed');
    }
}
