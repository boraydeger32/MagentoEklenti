<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Editor;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderPaymentInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use TurkSab\OrderEditor\Model\Grid\GridSynchronizer;
use Psr\Log\LoggerInterface;

/**
 * Handles payment info editing for offline payment methods.
 *
 * Supports editing payment additional information for offline methods
 * such as checkmo, banktransfer, cashondelivery, and purchaseorder.
 * Online gateway re-authorization is deferred to v1.1.0.
 */
class PaymentEditor
{
    /**
     * Offline payment methods supported for editing in v1.0
     */
    private const OFFLINE_METHODS = [
        'checkmo',
        'banktransfer',
        'cashondelivery',
        'purchaseorder',
        'free',
    ];

    /**
     * Editable additional information fields per method
     */
    private const EDITABLE_FIELDS = [
        'checkmo' => ['payable_to', 'mailing_address'],
        'banktransfer' => ['instructions'],
        'cashondelivery' => ['instructions'],
        'purchaseorder' => ['po_number'],
        'free' => [],
    ];

    /**
     * @param OrderRepositoryInterface $orderRepository
     * @param GridSynchronizer $gridSynchronizer
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly GridSynchronizer $gridSynchronizer,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Edit payment information on the order
     *
     * @param OrderInterface $order
     * @param array<string, mixed> $paymentData
     * @return OrderInterface
     * @throws \InvalidArgumentException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function edit(OrderInterface $order, array $paymentData): OrderInterface
    {
        $payment = $order->getPayment();

        if ($payment === null) {
            throw new \InvalidArgumentException(
                (string) __('Order does not have payment information.')
            );
        }

        $method = $payment->getMethod();
        $this->validateOfflineMethod($method);

        $this->logger->info(__('Editing payment information.'), [
            'order_id' => $order->getEntityId(),
            'method' => $method,
        ]);

        if (isset($paymentData['method']) && $paymentData['method'] !== $method) {
            $newMethod = $paymentData['method'];
            $this->validateOfflineMethod($newMethod);
            $payment->setMethod($newMethod);
            $method = $newMethod;
        }

        $this->applyPaymentData($payment, $paymentData, $method);

        $this->orderRepository->save($order);
        $this->gridSynchronizer->synchronize($order);

        return $order;
    }

    /**
     * Validate that the payment method is an offline method
     *
     * @param string $method
     * @return void
     * @throws \InvalidArgumentException
     */
    private function validateOfflineMethod(string $method): void
    {
        if (!in_array($method, self::OFFLINE_METHODS, true)) {
            throw new \InvalidArgumentException(
                (string) __(
                    'Payment method "%1" is not supported for editing. Only offline methods are supported in v1.0.',
                    $method
                )
            );
        }
    }

    /**
     * Apply payment data to payment entity
     *
     * @param OrderPaymentInterface $payment
     * @param array<string, mixed> $paymentData
     * @param string $method
     * @return void
     */
    private function applyPaymentData(
        OrderPaymentInterface $payment,
        array $paymentData,
        string $method
    ): void {
        $allowedFields = self::EDITABLE_FIELDS[$method] ?? [];
        $additionalInfo = $payment->getAdditionalInformation() ?? [];

        foreach ($paymentData as $field => $value) {
            if ($field === 'method') {
                continue;
            }

            if (!in_array($field, $allowedFields, true)) {
                continue;
            }

            $additionalInfo[$field] = $value;
        }

        $payment->setAdditionalInformation($additionalInfo);

        // Handle PO number specially as it has a dedicated field
        if ($method === 'purchaseorder' && isset($paymentData['po_number'])) {
            $payment->setPoNumber($paymentData['po_number']);
        }
    }
}
