<?php

namespace OSC\OM\Checkout;

/**
 * Extracted from catalog/checkout_process.php (osCommerce, copyright 2016).
 *
 * Preserves two distinct, deliberately-not-merged stock operations from the
 * original procedural code -- see CONTEXT.md section 4 for the full
 * business-rule rationale:
 *
 *  - anyOutOfStock(): the pre-order STOCK_CHECK loop (checkout_process.php
 *    lines 57-68). The original calls tep_check_stock(), which returns ''
 *    or an HTML "out of stock" <span> -- the caller only ever used the
 *    emptiness of that string as a boolean, discarding the markup. This
 *    method preserves exactly that boolean contract without leaking HTML
 *    concerns into a unit that has no business rendering markup.
 *
 *  - updateStockForProduct(): the post-order STOCK_LIMITED decrement +
 *    deactivation loop (checkout_process.php lines 162-210), run once per
 *    ordered product AFTER the order itself has already been persisted.
 *    Downloadable products with a file attached to the ordered attribute
 *    combination are deliberately never decremented (see CONTEXT.md 4B).
 */
class StockChecker
{
    /** @var object Db-like collaborator: prepare($sql), save($table, $data, $where) -- see OSC\OM\Db */
    private $db;

    /** @var callable(int|string $productId, int $qty): string */
    private $checkStock;

    /**
     * @param object        $db        Db-like collaborator (OSC\OM\Db in production)
     * @param callable|null $checkStock defaults to the global tep_check_stock()
     */
    public function __construct($db, ?callable $checkStock = null)
    {
        $this->db = $db;
        $this->checkStock = $checkStock ?? '\tep_check_stock';
    }

    /**
     * Mirrors checkout_process.php lines 57-68.
     *
     * @param array $products order->products-shaped list, each with 'id' and 'qty'
     */
    public function anyOutOfStock(array $products): bool
    {
        foreach ($products as $product) {
            if (($this->checkStock)($product['id'], $product['qty']) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Mirrors checkout_process.php lines 162-210 for a single ordered product.
     *
     * @param array $product order->products[$i]-shaped: 'id', 'qty', optionally
     *                        'attributes' (list of ['option_id' => .., 'value_id' => ..])
     */
    public function updateStockForProduct(array $product, bool $downloadEnabled, bool $stockAllowCheckout): void
    {
        $productId = tep_get_prid($product['id']);
        $attributes = $product['attributes'] ?? null;

        if ($downloadEnabled) {
            $sql = 'select p.products_quantity, pad.products_attributes_filename
                    from :table_products p
                    left join :table_products_attributes pa
                    on p.products_id = pa.products_id
                    left join :table_products_attributes_download pad
                    on pa.products_attributes_id = pad.products_attributes_id
                    where p.products_id = :products_id';

            if (is_array($attributes)) {
                $sql .= ' and pa.options_id = :options_id and pa.options_values_id = :options_values_id';
            }

            $stmt = $this->db->prepare($sql);
            $stmt->bindInt(':products_id', $productId);

            if (is_array($attributes)) {
                $stmt->bindInt(':options_id', $attributes[0]['option_id']);
                $stmt->bindInt(':options_values_id', $attributes[0]['value_id']);
            }

            $stmt->execute();
        } else {
            $stmt = $this->db->prepare('select products_quantity from :table_products where products_id = :products_id');
            $stmt->bindInt(':products_id', $productId);
            $stmt->execute();
        }

        if ($stmt->fetch() === false) {
            return;
        }

        // NOTE: this condition faithfully reproduces a confirmed upstream bug
        // (osCommerce commit 619b10002, "db class usage", 2015-04-16) which
        // inverted the pre-2015 `!$stock_values['products_attributes_filename']`
        // check into `tep_not_null(...)`, its logical opposite. The 2006
        // comment on this block ("do not decrement quantities if
        // products_attributes_filename exists") describes the ORIGINAL,
        // correct intent -- the code has decremented the opposite way for
        // 10+ years. See DECISIONS.md and CONTEXT.md section 4B. Preserved
        // here unchanged: this refactor moves behaviour, it does not fix it.
        if (!$downloadEnabled || tep_not_null($stmt->value('products_attributes_filename'))) {
            $stockLeft = $stmt->valueInt('products_quantity') - $product['qty'];
        } else {
            $stockLeft = $stmt->valueInt('products_quantity');
        }

        if ($stockLeft != $stmt->valueInt('products_quantity')) {
            $this->db->save('products', ['products_quantity' => (int) $stockLeft], ['products_id' => $productId]);
        }

        if ($stockLeft < 1 && !$stockAllowCheckout) {
            $this->db->save('products', ['products_status' => '0'], ['products_id' => $productId]);
        }
    }

    /**
     * Mirrors checkout_process.php lines 212-216: the bestseller-list
     * counter, incremented for every ordered product UNCONDITIONALLY --
     * unlike updateStockForProduct(), this does not check STOCK_LIMITED.
     * Kept in this class (not OrderPersister) because it writes to the same
     * `products` table as the rest of this unit's methods; see DECISIONS.md
     * for the table-ownership split rationale.
     *
     * @param array $product order->products[$i]-shaped: 'id', 'qty'
     */
    public function incrementOrderedCount(array $product): void
    {
        $stmt = $this->db->prepare('update :table_products set products_ordered = products_ordered + :products_ordered where products_id = :products_id');
        $stmt->bindInt(':products_ordered', $product['qty']);
        $stmt->bindInt(':products_id', tep_get_prid($product['id']));
        $stmt->execute();
    }
}
