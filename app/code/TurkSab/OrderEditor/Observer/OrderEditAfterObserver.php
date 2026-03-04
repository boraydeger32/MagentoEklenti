<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;

/**
 * Observer for post-edit lifecycle events.
 * Handles side effects such as notifications and audit logging after an order edit.
 */
class OrderEditAfterObserver implements ObserverInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ModuleConfig $moduleConfig
    ) {
    }

    /**
     * @inheritDoc
     */
    public function execute(Observer $observer): void
    {
        if (!$this->moduleConfig->isEnabled()) {
            return;
        }

        $order = $observer->getEvent()->getData('order');
        $editType = $observer->getEvent()->getData('edit_type');

        if ($order === null) {
            return;
        }

        $this->logger->info('Order edit completed', [
            'order_id' => $order->getEntityId(),
            'increment_id' => $order->getIncrementId(),
            'edit_type' => $editType ?? 'unknown',
        ]);
    }
}
