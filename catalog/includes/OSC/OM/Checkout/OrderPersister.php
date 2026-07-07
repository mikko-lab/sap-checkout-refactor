<?php

namespace OSC\OM\Checkout;

/**
 * Extracted from catalog/checkout_process.php (osCommerce, copyright 2016).
 *
 * Owns every write to the orders/orders_total/orders_products/
 * orders_products_attributes/orders_products_download/orders_status_history
 * tables that happen during order finalization. Writes to the `products`
 * table (stock, status, ordered-counter) belong to StockChecker instead --
 * see DECISIONS.md for the table-ownership split rationale.
 *
 * Input arrays are pre-built by the caller (CheckoutOrchestrator), not
 * assembled here from $_SESSION/$order globals -- this keeps the unit
 * testable with plain arrays instead of needing to fake session state.
 */
class OrderPersister
{
    /** @var object Db-like collaborator: prepare($sql), save($table, $data), lastInsertId() -- see OSC\OM\Db */
    private $db;

    /** @var object Language-like collaborator: getId() -- see OSC\OM\Language */
    private $language;

    public function __construct($db, $language)
    {
        $this->db = $db;
        $this->language = $language;
    }

    /**
     * Mirrors checkout_process.php lines 94-135.
     *
     * @param array $orderRow the exact column => value map for the `orders` row
     */
    public function persistOrder(array $orderRow): string
    {
        $this->db->save('orders', $orderRow);

        return (string) $this->db->lastInsertId();
    }

    /**
     * Mirrors checkout_process.php lines 137-146.
     *
     * @param array $orderTotals rows shaped like order_total::process()'s output:
     *                           title, text, value, code, sort_order
     */
    public function persistOrderTotals(string $orderId, array $orderTotals): void
    {
        foreach ($orderTotals as $total) {
            $this->db->save('orders_total', [
                'orders_id' => $orderId,
                'title' => $total['title'],
                'text' => $total['text'],
                'value' => $total['value'],
                'class' => $total['code'],
                'sort_order' => $total['sort_order'],
            ]);
        }
    }

    /**
     * Mirrors checkout_process.php lines 148-155.
     *
     * @param mixed $orderStatusId order->info['order_status']
     * @param mixed $comments      order->info['comments']
     */
    public function persistOrderStatusHistory(string $orderId, $orderStatusId, bool $customerNotified, $comments): void
    {
        $this->db->save('orders_status_history', [
            'orders_id' => $orderId,
            'orders_status_id' => $orderStatusId,
            'date_added' => 'now()',
            'customer_notified' => $customerNotified ? '1' : '0',
            'comments' => $comments,
        ]);
    }

    /**
     * Mirrors checkout_process.php lines 218-227.
     *
     * @param array $product order->products[$i]-shaped
     */
    public function persistOrderProduct(string $orderId, array $product): string
    {
        $this->db->save('orders_products', [
            'orders_id' => $orderId,
            'products_id' => tep_get_prid($product['id']),
            'products_model' => $product['model'],
            'products_name' => $product['name'],
            'products_price' => $product['price'],
            'final_price' => $product['final_price'],
            'products_tax' => $product['tax'],
            'products_quantity' => $product['qty'],
        ]);

        return (string) $this->db->lastInsertId();
    }

    /**
     * Mirrors checkout_process.php lines 230-288. Persists one
     * orders_products_attributes row per ordered attribute (plus an
     * orders_products_download row when the attribute has a download file
     * and DOWNLOAD_ENABLED is on), and returns the plain-text label
     * fragment used later in the confirmation email (line 285/289).
     *
     * NOTE: the attribute lookup query binds the raw $product['id'] for
     * :products_id, NOT tep_get_prid($product['id']) -- this matches
     * checkout_process.php line 260 exactly. See CONTEXT.md 6a.
     *
     * @param array $product order->products[$i]-shaped, optionally with
     *                        'attributes' (list of ['option_id'=>, 'value_id'=>])
     */
    public function persistProductAttributes(string $orderId, string $orderProductsId, array $product, bool $downloadEnabled): string
    {
        $label = '';

        if (!isset($product['attributes'])) {
            return $label;
        }

        foreach ($product['attributes'] as $attribute) {
            if ($downloadEnabled) {
                $sql = 'select popt.products_options_name, poval.products_options_values_name, pa.options_values_price, pa.price_prefix, pad.products_attributes_maxdays, pad.products_attributes_maxcount, pad.products_attributes_filename
                        from :table_products_options popt, :table_products_options_values poval, :table_products_attributes pa
                        left join :table_products_attributes_download pad on pa.products_attributes_id = pad.products_attributes_id
                        where pa.products_id = :products_id
                        and pa.options_id = :options_id
                        and pa.options_id = popt.products_options_id
                        and pa.options_values_id = :options_values_id
                        and pa.options_values_id = poval.products_options_values_id
                        and popt.language_id = :language_id
                        and popt.language_id = poval.language_id';
            } else {
                $sql = 'select popt.products_options_name, poval.products_options_values_name, pa.options_values_price, pa.price_prefix
                        from :table_products_options popt, :table_products_options_values poval, :table_products_attributes pa
                        where pa.products_id = :products_id
                        and pa.options_id = :options_id
                        and pa.options_id = popt.products_options_id
                        and pa.options_values_id = :options_values_id
                        and pa.options_values_id = poval.products_options_values_id
                        and popt.language_id = :language_id
                        and popt.language_id = poval.language_id';
            }

            $stmt = $this->db->prepare($sql);
            $stmt->bindInt(':products_id', $product['id']);
            $stmt->bindInt(':options_id', $attribute['option_id']);
            $stmt->bindInt(':options_values_id', $attribute['value_id']);
            $stmt->bindInt(':language_id', $this->language->getId());
            $stmt->execute();

            $this->db->save('orders_products_attributes', [
                'orders_id' => $orderId,
                'orders_products_id' => $orderProductsId,
                'products_options' => $stmt->value('products_options_name'),
                'products_options_values' => $stmt->value('products_options_values_name'),
                'options_values_price' => $stmt->value('options_values_price'),
                'price_prefix' => $stmt->value('price_prefix'),
            ]);

            if ($downloadEnabled && $stmt->hasValue('products_attributes_filename') && tep_not_null($stmt->value('products_attributes_filename'))) {
                $this->db->save('orders_products_download', [
                    'orders_id' => $orderId,
                    'orders_products_id' => $orderProductsId,
                    'orders_products_filename' => $stmt->value('products_attributes_filename'),
                    'download_maxdays' => $stmt->value('products_attributes_maxdays'),
                    'download_count' => $stmt->value('products_attributes_maxcount'),
                ]);
            }

            $label .= "\n\t" . $stmt->value('products_options_name') . ' ' . $stmt->value('products_options_values_name');
        }

        return $label;
    }
}
