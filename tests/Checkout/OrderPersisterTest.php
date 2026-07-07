<?php

namespace Tests\Checkout;

use OSC\OM\Checkout\OrderPersister;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeDb;

class OrderPersisterTest extends TestCase
{
    private function fakeLanguage(int $id = 1)
    {
        return new class($id) {
            public function __construct(private int $id) {}
            public function getId() { return $this->id; }
        };
    }

    // --- persistOrder(): checkout_process.php lines 94-135 ---

    public function testPersistOrderSavesRowAndReturnsInsertId(): void
    {
        $db = new FakeDb(firstInsertId: 555);
        $persister = new OrderPersister($db, $this->fakeLanguage());

        $orderId = $persister->persistOrder(['customers_id' => 42, 'currency' => 'EUR']);

        $this->assertSame('555', $orderId);
        $this->assertSame('orders', $db->saveCalls[0]['table']);
        $this->assertSame(['customers_id' => 42, 'currency' => 'EUR'], $db->saveCalls[0]['data']);
    }

    // --- persistOrderTotals(): checkout_process.php lines 137-146 ---

    public function testPersistOrderTotalsInsertsOneRowPerTotalWithFieldMapping(): void
    {
        $db = new FakeDb();
        $persister = new OrderPersister($db, $this->fakeLanguage());

        $persister->persistOrderTotals('555', [
            ['title' => 'Subtotal:', 'text' => '10.00', 'value' => 10.0, 'code' => 'ot_subtotal', 'sort_order' => 1],
            ['title' => 'Total:', 'text' => '10.00', 'value' => 10.0, 'code' => 'ot_total', 'sort_order' => 2],
        ]);

        $this->assertCount(2, $db->saveCalls);
        $this->assertSame('orders_total', $db->saveCalls[0]['table']);
        $this->assertSame([
            'orders_id' => '555',
            'title' => 'Subtotal:',
            'text' => '10.00',
            'value' => 10.0,
            'class' => 'ot_subtotal', // note: order_total's 'code' becomes column 'class'
            'sort_order' => 1,
        ], $db->saveCalls[0]['data']);
    }

    // --- persistOrderStatusHistory(): checkout_process.php lines 148-155 ---

    public function testPersistOrderStatusHistoryMapsCustomerNotifiedToStringFlag(): void
    {
        $db = new FakeDb();
        $persister = new OrderPersister($db, $this->fakeLanguage());

        $persister->persistOrderStatusHistory('555', 1, true, 'Please gift wrap');

        $this->assertSame([
            'orders_id' => '555',
            'orders_status_id' => 1,
            'date_added' => 'now()',
            'customer_notified' => '1',
            'comments' => 'Please gift wrap',
        ], $db->saveCalls[0]['data']);
    }

    public function testPersistOrderStatusHistoryWithNotificationsOff(): void
    {
        $db = new FakeDb();
        $persister = new OrderPersister($db, $this->fakeLanguage());

        $persister->persistOrderStatusHistory('555', 1, false, '');

        $this->assertSame('0', $db->saveCalls[0]['data']['customer_notified']);
    }

    // --- persistOrderProduct(): checkout_process.php lines 218-227 ---

    public function testPersistOrderProductUsesPridAndReturnsInsertId(): void
    {
        $db = new FakeDb(firstInsertId: 9001);
        $persister = new OrderPersister($db, $this->fakeLanguage());

        $orderProductsId = $persister->persistOrderProduct('555', [
            'id' => '12{3}',
            'model' => 'ABC-1',
            'name' => 'Widget',
            'price' => 9.99,
            'final_price' => 9.99,
            'tax' => 20.0,
            'qty' => 2,
        ]);

        $this->assertSame('9001', $orderProductsId);
        $this->assertSame(12, $db->saveCalls[0]['data']['products_id'], 'must use tep_get_prid(), not the raw uprid');
    }

    // --- persistProductAttributes(): checkout_process.php lines 230-288 ---

    public function testNoAttributesProducesNoWritesAndEmptyLabel(): void
    {
        $db = new FakeDb();
        $persister = new OrderPersister($db, $this->fakeLanguage());

        $label = $persister->persistProductAttributes('555', '9001', ['id' => 5], false);

        $this->assertSame('', $label);
        $this->assertSame([], $db->saveCalls);
    }

    public function testAttributeWithoutDownloadInsertsAttributeRowOnly(): void
    {
        $db = new FakeDb();
        $db->registerQuery('products_options_name', [
            ['products_options_name' => 'Color', 'products_options_values_name' => 'Red', 'options_values_price' => 0, 'price_prefix' => '+'],
        ]);
        $persister = new OrderPersister($db, $this->fakeLanguage());

        $label = $persister->persistProductAttributes('555', '9001', [
            'id' => 5,
            'attributes' => [['option_id' => 1, 'value_id' => 2]],
        ], false);

        $this->assertCount(1, $db->saveCalls);
        $this->assertSame('orders_products_attributes', $db->saveCalls[0]['table']);
        $this->assertSame("\n\tColor Red", $label);
    }

    public function testAttributeWithDownloadFileAlsoInsertsDownloadRow(): void
    {
        $db = new FakeDb();
        $db->registerQuery('products_options_name', [
            [
                'products_options_name' => 'Format',
                'products_options_values_name' => 'PDF',
                'options_values_price' => 0,
                'price_prefix' => '+',
                'products_attributes_maxdays' => 7,
                'products_attributes_maxcount' => 3,
                'products_attributes_filename' => 'manual.pdf',
            ],
        ]);
        $persister = new OrderPersister($db, $this->fakeLanguage());

        $persister->persistProductAttributes('555', '9001', [
            'id' => 5,
            'attributes' => [['option_id' => 1, 'value_id' => 2]],
        ], true);

        $this->assertCount(2, $db->saveCalls);
        $this->assertSame('orders_products_download', $db->saveCalls[1]['table']);
        $this->assertSame('manual.pdf', $db->saveCalls[1]['data']['orders_products_filename']);
    }

    public function testAttributeWithDownloadEnabledButNoFileSkipsDownloadRow(): void
    {
        $db = new FakeDb();
        $db->registerQuery('products_options_name', [
            [
                'products_options_name' => 'Color',
                'products_options_values_name' => 'Red',
                'options_values_price' => 0,
                'price_prefix' => '+',
                'products_attributes_filename' => '',
            ],
        ]);
        $persister = new OrderPersister($db, $this->fakeLanguage());

        $persister->persistProductAttributes('555', '9001', [
            'id' => 5,
            'attributes' => [['option_id' => 1, 'value_id' => 2]],
        ], true);

        $this->assertCount(1, $db->saveCalls, 'no download row when the filename column is empty');
    }

    public function testMultipleAttributesConcatenateLabelInOrder(): void
    {
        $db = new FakeDb();
        $db->registerQuery('products_options_name', [
            ['products_options_name' => 'Color', 'products_options_values_name' => 'Red', 'options_values_price' => 0, 'price_prefix' => '+'],
            ['products_options_name' => 'Size', 'products_options_values_name' => 'L', 'options_values_price' => 0, 'price_prefix' => '+'],
        ]);
        $persister = new OrderPersister($db, $this->fakeLanguage());

        $label = $persister->persistProductAttributes('555', '9001', [
            'id' => 5,
            'attributes' => [
                ['option_id' => 1, 'value_id' => 2],
                ['option_id' => 3, 'value_id' => 4],
            ],
        ], false);

        $this->assertSame("\n\tColor Red\n\tSize L", $label);
    }
}
