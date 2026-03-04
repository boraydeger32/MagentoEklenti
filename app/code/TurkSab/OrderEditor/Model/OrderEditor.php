<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Psr\Log\LoggerInterface;
use TurkSab\OrderEditor\Api\OrderEditorInterface;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;

/**
 * Main service implementing order editing operations
 */
class OrderEditor implements OrderEditorInterface
{
    /**
     * @param OrderRepositoryInterface $orderRepository
     * @param EventManagerInterface $eventManager
     * @param ModuleConfig $moduleConfig
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly EventManagerInterface $eventManager,
        private readonly ModuleConfig $moduleConfig,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function editAddress(int $orderId, string $addressType, array $addressData): bool
    {
        $this->validateOrderEditable($orderId);

        // TODO: Delegate to AddressEditor in Phase 3
        throw new LocalizedException(__('Address editing is not yet implemented.'));
    }

    /**
     * @inheritdoc
     */
    public function editItems(int $orderId, array $itemsData): bool
    {
        $this->validateOrderEditable($orderId);

        // TODO: Delegate to ItemEditor in Phase 3
        throw new LocalizedException(__('Item editing is not yet implemented.'));
    }

    /**
     * @inheritdoc
     */
    public function editShipping(int $orderId, string $shippingMethod, array $shippingData): bool
    {
        $this->validateOrderEditable($orderId);

        // TODO: Delegate to ShippingEditor in Phase 3
        throw new LocalizedException(__('Shipping editing is not yet implemented.'));
    }

    /**
     * @inheritdoc
     */
    public function editPayment(int $orderId, array $paymentData): bool
    {
        $this->validateOrderEditable($orderId);

        // TODO: Delegate to PaymentEditor in Phase 3
        throw new LocalizedException(__('Payment editing is not yet implemented.'));
    }

    /**
     * @inheritdoc
     */
    public function editCustomerInfo(int $orderId, array $customerData): bool
    {
        $this->validateOrderEditable($orderId);

        // TODO: Delegate to CustomerInfoEditor in Phase 3
        throw new LocalizedException(__('Customer info editing is not yet implemented.'));
    }

    /**
     * @inheritdoc
     */
    public function editCoupon(int $orderId, string $couponCode): bool
    {
        $this->validateOrderEditable($orderId);

        // TODO: Delegate to CouponEditor in Phase 3
        throw new LocalizedException(__('Coupon editing is not yet implemented.'));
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
