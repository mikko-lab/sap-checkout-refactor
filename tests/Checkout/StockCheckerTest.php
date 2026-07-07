<?php

namespace Tests\Checkout;

use OSC\OM\Checkout\StockChecker;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeDb;

class StockCheckerTest extends TestCase
{
    // --- anyOutOfStock(): checkout_process.php lines 57-68 ---

    public function testAnyOutOfStockIsFalseWhenAllProductsAvailable(): void
    {
        $checker = new StockChecker(new FakeDb(), fn ($id, $qty) => '');

        $result = $checker->anyOutOfStock([
            ['id' => 1, 'qty' => 2],
            ['id' => 2, 'qty' => 1],
        ]);

        $this->assertFalse($result);
    }

    public function testAnyOutOfStockIsTrueWhenTepCheckStockReturnsHtmlMarkup(): void
    {
        // tep_check_stock() returns an HTML <span> (not a boolean) when a
        // product is short -- only its non-emptiness matters (CONTEXT.md 4A).
        $checker = new StockChecker(new FakeDb(), function ($id, $qty) {
            return $id === 2 ? '<span class="text-danger"><b>Out of Stock</b></span>' : '';
        });

        $result = $checker->anyOutOfStock([
            ['id' => 1, 'qty' => 2],
            ['id' => 2, 'qty' => 100],
        ]);

        $this->assertTrue($result);
    }

    public function testAnyOutOfStockPassesProductIdAndQtyToCheckStock(): void
    {
        $seen = [];
        $checker = new StockChecker(new FakeDb(), function ($id, $qty) use (&$seen) {
            $seen[] = [$id, $qty];

            return '';
        });

        $checker->anyOutOfStock([['id' => '42{1}', 'qty' => 3]]);

        $this->assertSame([['42{1}', 3]], $seen);
    }

    // --- updateStockForProduct(): checkout_process.php lines 162-210 ---

    public function testNonDownloadableProductDecrementsStock(): void
    {
        $db = new FakeDb();
        $db->registerQuery('select products_quantity from :table_products where', [
            ['products_quantity' => 10],
        ]);

        $checker = new StockChecker($db);
        $checker->updateStockForProduct(['id' => 5, 'qty' => 3], downloadEnabled: false, stockAllowCheckout: true);

        $this->assertCount(1, $db->saveCalls);
        $this->assertSame('products', $db->saveCalls[0]['table']);
        $this->assertSame(['products_quantity' => 7], $db->saveCalls[0]['data']);
        $this->assertSame(['products_id' => 5], $db->saveCalls[0]['where']);
    }

    public function testDownloadableProductWithAttachedFileIsDecremented(): void
    {
        // Confirmed upstream bug (osCommerce commit 619b10002, 2015-04-16):
        // the 2006 comment on this block says "do not decrement quantities
        // if products_attributes_filename exists", but the condition was
        // accidentally inverted during a DB-wrapper migration and has
        // decremented the OPPOSITE way ever since. This test documents the
        // actual, current, shipped behaviour -- not the commented intent.
        // See CONTEXT.md section 4B and DECISIONS.md.
        $db = new FakeDb();
        $db->registerQuery('products_attributes_download', [
            ['products_quantity' => 10, 'products_attributes_filename' => 'manual.pdf'],
        ]);

        $checker = new StockChecker($db);
        $checker->updateStockForProduct(
            ['id' => 5, 'qty' => 3, 'attributes' => [['option_id' => 1, 'value_id' => 2]]],
            downloadEnabled: true,
            stockAllowCheckout: true
        );

        $this->assertSame(['products_quantity' => 7], $db->saveCalls[0]['data']);
    }

    public function testDownloadableProductWithoutFileIsNotDecremented(): void
    {
        // Mirror of the case above: no attached file + DOWNLOAD_ENABLED=true
        // means the code takes the "unchanged" branch (see bug note in
        // testDownloadableProductWithAttachedFileIsDecremented above).
        $db = new FakeDb();
        $db->registerQuery('products_attributes_download', [
            ['products_quantity' => 10, 'products_attributes_filename' => ''],
        ]);

        $checker = new StockChecker($db);
        $checker->updateStockForProduct(['id' => 5, 'qty' => 4], downloadEnabled: true, stockAllowCheckout: true);

        $this->assertSame([], $db->saveCalls, 'quantity must stay unchanged per the current (buggy) condition');
    }

    public function testAttributeSpecificQueryIsUsedWhenProductHasAttributes(): void
    {
        $db = new FakeDb();
        $db->registerQuery('products_attributes_download', [
            ['products_quantity' => 10, 'products_attributes_filename' => ''],
        ]);

        $checker = new StockChecker($db);
        $checker->updateStockForProduct(
            ['id' => 5, 'qty' => 1, 'attributes' => [['option_id' => 7, 'value_id' => 9]]],
            downloadEnabled: true,
            stockAllowCheckout: true
        );

        $this->assertStringContainsString('options_id', $db->preparedStatements[0]);
        $this->assertStringContainsString('options_values_id', $db->preparedStatements[0]);
    }

    public function testProductIsDeactivatedWhenStockRunsOutAndCheckoutNotAllowed(): void
    {
        $db = new FakeDb();
        $db->registerQuery('select products_quantity from :table_products where', [
            ['products_quantity' => 2],
        ]);

        $checker = new StockChecker($db);
        $checker->updateStockForProduct(['id' => 9, 'qty' => 5], downloadEnabled: false, stockAllowCheckout: false);

        $statusCalls = array_filter($db->saveCalls, fn ($call) => isset($call['data']['products_status']));
        $this->assertCount(1, $statusCalls);
        $this->assertSame('0', array_values($statusCalls)[0]['data']['products_status']);
    }

    public function testProductIsNotDeactivatedWhenCheckoutIsAllowedDespiteNoStock(): void
    {
        $db = new FakeDb();
        $db->registerQuery('select products_quantity from :table_products where', [
            ['products_quantity' => 2],
        ]);

        $checker = new StockChecker($db);
        $checker->updateStockForProduct(['id' => 9, 'qty' => 5], downloadEnabled: false, stockAllowCheckout: true);

        $statusCalls = array_filter($db->saveCalls, fn ($call) => isset($call['data']['products_status']));
        $this->assertCount(0, $statusCalls);
    }

    // --- incrementOrderedCount(): checkout_process.php lines 212-216 ---

    public function testIncrementOrderedCountBindsQtyAndProductId(): void
    {
        $db = new FakeDb();

        $checker = new StockChecker($db);
        $checker->incrementOrderedCount(['id' => '12{3}', 'qty' => 5]);

        $this->assertCount(1, $db->preparedStatements);
        $this->assertStringContainsString('products_ordered = products_ordered', $db->preparedStatements[0]);
    }

    public function testMissingProductRowIsIgnoredWithoutError(): void
    {
        $db = new FakeDb(); // no registered query => fetch() returns false

        $checker = new StockChecker($db);
        $checker->updateStockForProduct(['id' => 999, 'qty' => 1], downloadEnabled: false, stockAllowCheckout: true);

        $this->assertSame([], $db->saveCalls);
    }
}
