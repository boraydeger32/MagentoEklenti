<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Editor;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderAddressInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\OrderAddressRepositoryInterface;
use TurkSab\OrderEditor\Model\Calculator\TaxRecalculator;
use TurkSab\OrderEditor\Model\Calculator\ShippingRecalculator;
use TurkSab\OrderEditor\Model\Grid\GridSynchronizer;
use Psr\Log\LoggerInterface;

/**
 * Handles both shipping and billing address editing.
 *
 * Triggers tax recalculation on shipping address change
 * and grid sync after save.
 */
class AddressEditor
{
    /**
     * Editable address fields
     */
    private const EDITABLE_FIELDS = [
        'firstname',
        'lastname',
        'middlename',
        'prefix',
        'suffix',
        'company',
        'street',
        'city',
        'region',
        'region_id',
        'postcode',
        'country_id',
        'telephone',
        'fax',
        'vat_id',
    ];

    /**
     * Fields that affect tax jurisdiction
     */
    private const TAX_RELEVANT_FIELDS = [
        'country_id',
        'region_id',
        'postcode',
    ];

    /**
     * @param OrderRepositoryInterface $orderRepository
     * @param OrderAddressRepositoryInterface $addressRepository
     * @param TaxRecalculator $taxRecalculator
     * @param ShippingRecalculator $shippingRecalculator
     * @param GridSynchronizer $gridSynchronizer
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderAddressRepositoryInterface $addressRepository,
        private readonly TaxRecalculator $taxRecalculator,
        private readonly ShippingRecalculator $shippingRecalculator,
        private readonly GridSynchronizer $gridSynchronizer,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Edit order address (shipping or billing)
     *
     * @param OrderInterface $order
     * @param array<string, mixed> $addressData
     * @param string $addressType 'shipping' or 'billing'
     * @return OrderInterface
     * @throws \InvalidArgumentException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function edit(
        OrderInterface $order,
        array $addressData,
        string $addressType = 'shipping'
    ): OrderInterface {
        $this->validateAddressType($addressType);

        $address = $this->getAddress($order, $addressType);
        if ($address === null) {
            throw new \InvalidArgumentException(
                (string) __('Order does not have a %1 address.', $addressType)
            );
        }

        $taxRelevantChanged = $this->hasTaxRelevantChanges($address, $addressData);

        $this->applyAddressData($address, $addressData);
        $this->addressRepository->save($address);

        if ($addressType === 'shipping' && $taxRelevantChanged) {
            $this->logger->info(__('Shipping address tax-relevant fields changed, recalculating.'), [
                'order_id' => $order->getEntityId(),
            ]);

            $order = $this->taxRecalculator->recalculate($order);
            $order = $this->shippingRecalculator->recalculate($order);
        }

        $this->orderRepository->save($order);
        $this->gridSynchronizer->synchronize($order);

        return $order;
    }

    /**
     * Validate address type parameter
     *
     * @param string $addressType
     * @return void
     * @throws \InvalidArgumentException
     */
    private function validateAddressType(string $addressType): void
    {
        if (!in_array($addressType, ['shipping', 'billing'], true)) {
            throw new \InvalidArgumentException(
                (string) __('Invalid address type "%1". Must be "shipping" or "billing".', $addressType)
            );
        }
    }

    /**
     * Get address from order by type
     *
     * @param OrderInterface $order
     * @param string $addressType
     * @return OrderAddressInterface|null
     */
    private function getAddress(OrderInterface $order, string $addressType): ?OrderAddressInterface
    {
        return $addressType === 'shipping'
            ? $order->getShippingAddress()
            : $order->getBillingAddress();
    }

    /**
     * Check if tax-relevant address fields have changed
     *
     * @param OrderAddressInterface $address
     * @param array<string, mixed> $newData
     * @return bool
     */
    private function hasTaxRelevantChanges(OrderAddressInterface $address, array $newData): bool
    {
        foreach (self::TAX_RELEVANT_FIELDS as $field) {
            if (!array_key_exists($field, $newData)) {
                continue;
            }

            $currentValue = $address->getData($field);
            $newValue = $newData[$field];

            if ((string) $currentValue !== (string) $newValue) {
                return true;
            }
        }

        return false;
    }

    /**
     * Apply address data to address entity
     *
     * @param OrderAddressInterface $address
     * @param array<string, mixed> $addressData
     * @return void
     */
    private function applyAddressData(OrderAddressInterface $address, array $addressData): void
    {
        foreach ($addressData as $field => $value) {
            if (!in_array($field, self::EDITABLE_FIELDS, true)) {
                continue;
            }

            $address->setData($field, $value);
        }
    }
}
