<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Editor;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use TurkSab\OrderEditor\Model\Grid\GridSynchronizer;
use Psr\Log\LoggerInterface;

/**
 * Handles customer information editing on orders.
 *
 * Supports editing customer name, email, and customer group
 * directly on the order entity.
 */
class CustomerInfoEditor
{
    /**
     * Fields that can be edited on the order's customer info
     */
    private const EDITABLE_FIELDS = [
        'customer_firstname',
        'customer_lastname',
        'customer_middlename',
        'customer_prefix',
        'customer_suffix',
        'customer_email',
        'customer_group_id',
        'customer_taxvat',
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
     * Edit customer information on the order
     *
     * @param OrderInterface $order
     * @param array<string, mixed> $customerData
     * @return OrderInterface
     * @throws \InvalidArgumentException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function edit(OrderInterface $order, array $customerData): OrderInterface
    {
        if (empty($customerData)) {
            throw new \InvalidArgumentException(
                (string) __('Customer data cannot be empty.')
            );
        }

        $this->logger->info(__('Editing customer information.'), [
            'order_id' => $order->getEntityId(),
            'fields' => array_keys($customerData),
        ]);

        $updatedFields = [];

        foreach ($customerData as $field => $value) {
            if (!in_array($field, self::EDITABLE_FIELDS, true)) {
                continue;
            }

            $this->validateField($field, $value);
            $order->setData($field, $value);
            $updatedFields[] = $field;
        }

        if (empty($updatedFields)) {
            $this->logger->info(__('No valid customer fields to update.'), [
                'order_id' => $order->getEntityId(),
            ]);
            return $order;
        }

        $this->orderRepository->save($order);
        $this->gridSynchronizer->synchronize($order);

        $this->logger->info(__('Customer information updated successfully.'), [
            'order_id' => $order->getEntityId(),
            'updated_fields' => $updatedFields,
        ]);

        return $order;
    }

    /**
     * Validate individual field value
     *
     * @param string $field
     * @param mixed $value
     * @return void
     * @throws \InvalidArgumentException
     */
    private function validateField(string $field, mixed $value): void
    {
        if ($field === 'customer_email' && !empty($value)) {
            if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                throw new \InvalidArgumentException(
                    (string) __('Invalid email address "%1".', $value)
                );
            }
        }

        if ($field === 'customer_group_id' && $value !== null) {
            if (!is_numeric($value) || (int) $value < 0) {
                throw new \InvalidArgumentException(
                    (string) __('Invalid customer group ID "%1".', $value)
                );
            }
        }
    }
}
