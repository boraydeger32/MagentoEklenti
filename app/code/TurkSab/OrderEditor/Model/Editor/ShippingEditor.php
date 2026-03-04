<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Editor;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use TurkSab\OrderEditor\Model\Calculator\ShippingRecalculator;
use TurkSab\OrderEditor\Model\Calculator\TotalRecalculator;
use TurkSab\OrderEditor\Model\Grid\GridSynchronizer;
use Psr\Log\LoggerInterface;

/**
 * Handles shipping method switching with rate recalculation.
 *
 * Allows changing the shipping method on an existing order,
 * recalculates shipping rates and order totals automatically.
 */
class ShippingEditor
{
    /**
     * @param OrderRepositoryInterface $orderRepository
     * @param ShippingRecalculator $shippingRecalculator
     * @param TotalRecalculator $totalRecalculator
     * @param GridSynchronizer $gridSynchronizer
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly ShippingRecalculator $shippingRecalculator,
        private readonly TotalRecalculator $totalRecalculator,
        private readonly GridSynchronizer $gridSynchronizer,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Edit shipping method on the order
     *
     * @param OrderInterface $order
     * @param string $shippingMethod New shipping method code (e.g., 'flatrate_flatrate')
     * @return OrderInterface
     * @throws \InvalidArgumentException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function edit(OrderInterface $order, string $shippingMethod): OrderInterface
    {
        $this->validateShippingMethod($shippingMethod);
        $this->validateOrderHasShipping($order);

        $oldMethod = $order->getShippingMethod();

        if ($oldMethod === $shippingMethod) {
            $this->logger->info(__('Shipping method unchanged, skipping recalculation.'), [
                'order_id' => $order->getEntityId(),
                'method' => $shippingMethod,
            ]);
            return $order;
        }

        $this->logger->info(__('Changing shipping method.'), [
            'order_id' => $order->getEntityId(),
            'old_method' => $oldMethod,
            'new_method' => $shippingMethod,
        ]);

        $order = $this->shippingRecalculator->recalculate($order, $shippingMethod);
        $order = $this->totalRecalculator->recalculate($order);

        $this->orderRepository->save($order);
        $this->gridSynchronizer->synchronize($order);

        return $order;
    }

    /**
     * Validate shipping method format
     *
     * @param string $shippingMethod
     * @return void
     * @throws \InvalidArgumentException
     */
    private function validateShippingMethod(string $shippingMethod): void
    {
        if (empty($shippingMethod)) {
            throw new \InvalidArgumentException(
                (string) __('Shipping method cannot be empty.')
            );
        }

        if (!str_contains($shippingMethod, '_')) {
            throw new \InvalidArgumentException(
                (string) __('Invalid shipping method format "%1". Expected format: "carrier_method".', $shippingMethod)
            );
        }
    }

    /**
     * Validate that the order is not virtual (has shipping)
     *
     * @param OrderInterface $order
     * @return void
     * @throws \InvalidArgumentException
     */
    private function validateOrderHasShipping(OrderInterface $order): void
    {
        if ($order->getIsVirtual()) {
            throw new \InvalidArgumentException(
                (string) __('Cannot change shipping method on a virtual order.')
            );
        }
    }
}
