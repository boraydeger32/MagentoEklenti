<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Grid;

use Magento\Sales\Model\ResourceModel\GridInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Psr\Log\LoggerInterface;

/**
 * Synchronizes the denormalized sales_order_grid table after order edits
 */
class GridSynchronizer
{
    /**
     * @param GridInterface $orderGrid
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly GridInterface $orderGrid,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Synchronize grid data for a specific order
     *
     * @param OrderInterface $order
     * @return void
     */
    public function synchronize(OrderInterface $order): void
    {
        $orderId = (int) $order->getEntityId();
        if ($orderId <= 0) {
            return;
        }

        try {
            $this->orderGrid->refresh($orderId);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to synchronize order grid', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Synchronize grid data by order ID
     *
     * @param int $orderId
     * @return void
     */
    public function synchronizeById(int $orderId): void
    {
        if ($orderId <= 0) {
            return;
        }

        try {
            $this->orderGrid->refresh($orderId);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to synchronize order grid by ID', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
