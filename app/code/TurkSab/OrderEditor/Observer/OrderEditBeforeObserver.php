<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;

/**
 * Observer for pre-edit lifecycle events.
 * Dispatches validation and pre-processing logic before an order edit is applied.
 */
class OrderEditBeforeObserver implements ObserverInterface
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

        $this->logger->info('Order edit initiated', [
            'order_id' => $order->getEntityId(),
            'increment_id' => $order->getIncrementId(),
            'edit_type' => $editType ?? 'unknown',
        ]);
    }
}
