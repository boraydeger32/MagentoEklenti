<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Plugin\Sales;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\ResourceModel\Order\Grid\Collection as OrderGridCollection;
use Magento\Framework\App\ResourceConnection;
use Psr\Log\LoggerInterface;

/**
 * After-plugin on OrderRepository::save() to trigger order grid sync
 * when an order is saved through the editor.
 */
class OrderRepositoryPlugin
{
    /**
     * @param ResourceConnection $resourceConnection
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * After order save, ensure the sales order grid is updated with latest data.
     *
     * @param OrderRepositoryInterface $subject
     * @param OrderInterface $result
     * @param OrderInterface $entity
     * @return OrderInterface
     */
    public function afterSave(
        OrderRepositoryInterface $subject,
        OrderInterface $result,
        OrderInterface $entity
    ): OrderInterface {
        try {
            $orderId = (int) $result->getEntityId();
            if ($orderId) {
                $connection = $this->resourceConnection->getConnection();
                $gridTable = $this->resourceConnection->getTableName('sales_order_grid');

                // Refresh grid row for this order by triggering async grid update
                $connection->insertOnDuplicate(
                    $gridTable,
                    $this->getGridRowData($result),
                    ['status', 'grand_total', 'base_grand_total', 'total_due', 'base_total_due',
                     'shipping_name', 'billing_name', 'billing_address', 'shipping_address',
                     'customer_name', 'subtotal', 'shipping_and_handling']
                );
            }
        } catch (\Exception $e) {
            $this->logger->error(
                'TurkSab_OrderEditor: Failed to sync order grid after save.',
                ['order_id' => $result->getEntityId(), 'exception' => $e->getMessage()]
            );
        }

        return $result;
    }

    /**
     * Build grid row data from order.
     *
     * @param OrderInterface $order
     * @return array
     */
    private function getGridRowData(OrderInterface $order): array
    {
        $billingAddress = $order->getBillingAddress();
        $billingName = $billingAddress
            ? $billingAddress->getFirstname() . ' ' . $billingAddress->getLastname()
            : '';

        return [
            'entity_id' => $order->getEntityId(),
            'status' => $order->getStatus(),
            'grand_total' => $order->getGrandTotal(),
            'base_grand_total' => $order->getBaseGrandTotal(),
            'total_due' => $order->getTotalDue(),
            'base_total_due' => $order->getBaseTotalDue(),
            'billing_name' => $billingName,
            'customer_name' => $order->getCustomerFirstname() . ' ' . $order->getCustomerLastname(),
            'subtotal' => $order->getSubtotal(),
            'shipping_and_handling' => $order->getShippingAmount(),
        ];
    }
}
