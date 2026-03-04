<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Plugin\Sales;

use Magento\Sales\Model\ResourceModel\Order\Grid\Collection as OrderGridCollection;
use Psr\Log\LoggerInterface;

/**
 * Plugin to ensure the order grid reflects edited order data.
 *
 * Adds custom columns and ensures edit-related metadata is available in the grid.
 */
class OrderGridPlugin
{
    private const EDIT_HISTORY_TABLE = 'turksab_order_edit_history';

    /**
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * After loading the grid collection, flag orders that have been edited.
     *
     * @param OrderGridCollection $subject
     * @param OrderGridCollection $result
     * @return OrderGridCollection
     */
    public function afterLoad(
        OrderGridCollection $subject,
        OrderGridCollection $result
    ): OrderGridCollection {
        try {
            if ($result->getSize() === 0) {
                return $result;
            }

            $orderIds = $result->getColumnValues('entity_id');
            if (empty($orderIds)) {
                return $result;
            }

            $connection = $result->getConnection();
            $historyTable = $result->getTable(self::EDIT_HISTORY_TABLE);

            // Get edit counts per order
            $select = $connection->select()
                ->from($historyTable, ['order_id', 'edit_count' => new \Zend_Db_Expr('COUNT(*)')])
                ->where('order_id IN (?)', $orderIds)
                ->group('order_id');

            $editCounts = $connection->fetchPairs($select);

            // Attach edit flag to each grid item
            foreach ($result->getItems() as $item) {
                $orderId = $item->getData('entity_id');
                $item->setData('turksab_edit_count', (int) ($editCounts[$orderId] ?? 0));
                $item->setData('turksab_is_edited', isset($editCounts[$orderId]));
            }
        } catch (\Exception $e) {
            $this->logger->error(
                'TurkSab_OrderEditor: Failed to attach edit data to order grid.',
                ['exception' => $e->getMessage()]
            );
        }

        return $result;
    }
}
