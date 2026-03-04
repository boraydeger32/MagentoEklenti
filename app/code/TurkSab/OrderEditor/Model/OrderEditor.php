<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Psr\Log\LoggerInterface;
use TurkSab\OrderEditor\Api\OrderEditorInterface;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;
use TurkSab\OrderEditor\Model\Editor\AddressEditor;
use TurkSab\OrderEditor\Model\Editor\ItemEditor;
use TurkSab\OrderEditor\Model\Editor\ShippingEditor;
use TurkSab\OrderEditor\Model\Editor\PaymentEditor;
use TurkSab\OrderEditor\Model\Editor\CustomerInfoEditor;
use TurkSab\OrderEditor\Model\Editor\CouponEditor;

/**
 * Main service implementing order editing operations
 */
class OrderEditor implements OrderEditorInterface
{
    /**
     * @param OrderRepositoryInterface $orderRepository
     * @param EventManagerInterface $eventManager
     * @param ModuleConfig $moduleConfig
     * @param AddressEditor $addressEditor
     * @param ItemEditor $itemEditor
     * @param ShippingEditor $shippingEditor
     * @param PaymentEditor $paymentEditor
     * @param CustomerInfoEditor $customerInfoEditor
     * @param CouponEditor $couponEditor
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly EventManagerInterface $eventManager,
        private readonly ModuleConfig $moduleConfig,
        private readonly AddressEditor $addressEditor,
        private readonly ItemEditor $itemEditor,
        private readonly ShippingEditor $shippingEditor,
        private readonly PaymentEditor $paymentEditor,
        private readonly CustomerInfoEditor $customerInfoEditor,
        private readonly CouponEditor $couponEditor,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function editAddress(int $orderId, string $addressType, array $addressData): bool
    {
        $this->validateOrderEditable($orderId);
        $order = $this->orderRepository->get($orderId);

        $this->eventManager->dispatch('turksab_ordereditor_before_edit', [
            'order' => $order,
            'edit_type' => 'address',
        ]);

        $this->addressEditor->edit($order, $addressData, $addressType);

        $this->eventManager->dispatch('turksab_ordereditor_after_edit', [
            'order' => $order,
            'edit_type' => 'address',
        ]);

        return true;
    }

    /**
     * @inheritdoc
     */
    public function editItems(int $orderId, array $itemsData): bool
    {
        $this->validateOrderEditable($orderId);
        $order = $this->orderRepository->get($orderId);

        $this->eventManager->dispatch('turksab_ordereditor_before_edit', [
            'order' => $order,
            'edit_type' => 'items',
        ]);

        foreach ($itemsData as $itemData) {
            if (isset($itemData['action'])) {
                match ($itemData['action']) {
                    'update_qty' => $this->itemEditor->updateItemQty(
                        $order,
                        (int) $itemData['item_id'],
                        (float) $itemData['qty']
                    ),
                    'update_price' => $this->itemEditor->updateItemPrice(
                        $order,
                        (int) $itemData['item_id'],
                        (float) $itemData['price']
                    ),
                    'add' => $this->itemEditor->addItem(
                        $order,
                        $itemData['sku'],
                        (float) ($itemData['qty'] ?? 1)
                    ),
                    'remove' => $this->itemEditor->removeItem(
                        $order,
                        (int) $itemData['item_id']
                    ),
                    default => throw new LocalizedException(
                        __('Unknown item action "%1".', $itemData['action'])
                    ),
                };
            }
        }

        $this->eventManager->dispatch('turksab_ordereditor_after_edit', [
            'order' => $order,
            'edit_type' => 'items',
        ]);

        return true;
    }

    /**
     * @inheritdoc
     */
    public function editShipping(int $orderId, string $shippingMethod, array $shippingData): bool
    {
        $this->validateOrderEditable($orderId);
        $order = $this->orderRepository->get($orderId);

        $this->eventManager->dispatch('turksab_ordereditor_before_edit', [
            'order' => $order,
            'edit_type' => 'shipping',
        ]);

        $this->shippingEditor->edit($order, $shippingMethod);

        $this->eventManager->dispatch('turksab_ordereditor_after_edit', [
            'order' => $order,
            'edit_type' => 'shipping',
        ]);

        return true;
    }

    /**
     * @inheritdoc
     */
    public function editPayment(int $orderId, array $paymentData): bool
    {
        $this->validateOrderEditable($orderId);
        $order = $this->orderRepository->get($orderId);

        $this->eventManager->dispatch('turksab_ordereditor_before_edit', [
            'order' => $order,
            'edit_type' => 'payment',
        ]);

        $this->paymentEditor->edit($order, $paymentData);

        $this->eventManager->dispatch('turksab_ordereditor_after_edit', [
            'order' => $order,
            'edit_type' => 'payment',
        ]);

        return true;
    }

    /**
     * @inheritdoc
     */
    public function editCustomerInfo(int $orderId, array $customerData): bool
    {
        $this->validateOrderEditable($orderId);
        $order = $this->orderRepository->get($orderId);

        $this->eventManager->dispatch('turksab_ordereditor_before_edit', [
            'order' => $order,
            'edit_type' => 'customer_info',
        ]);

        $this->customerInfoEditor->edit($order, $customerData);

        $this->eventManager->dispatch('turksab_ordereditor_after_edit', [
            'order' => $order,
            'edit_type' => 'customer_info',
        ]);

        return true;
    }

    /**
     * @inheritdoc
     */
    public function editCoupon(int $orderId, string $couponCode): bool
    {
        $this->validateOrderEditable($orderId);
        $order = $this->orderRepository->get($orderId);

        $this->eventManager->dispatch('turksab_ordereditor_before_edit', [
            'order' => $order,
            'edit_type' => 'coupon',
        ]);

        $this->couponEditor->edit($order, $couponCode);

        $this->eventManager->dispatch('turksab_ordereditor_after_edit', [
            'order' => $order,
            'edit_type' => 'coupon',
        ]);

        return true;
    }

    /**
     * Validate that an order exists and is in an editable state
     *
     * @param int $orderId
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function validateOrderEditable(int $orderId): void
    {
        if (!$this->moduleConfig->isEnabled()) {
            throw new LocalizedException(__('Order Editor module is disabled.'));
        }

        $order = $this->orderRepository->get($orderId);
        $allowedStatuses = $this->moduleConfig->getAllowedOrderStatuses();

        if (!in_array($order->getStatus(), $allowedStatuses, true)) {
            throw new LocalizedException(
                __('Order #%1 cannot be edited in status "%2".', $order->getIncrementId(), $order->getStatus())
            );
        }
    }
}
