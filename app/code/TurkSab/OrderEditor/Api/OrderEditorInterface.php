<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Api;

/**
 * Main service contract for order editing operations
 *
 * @api
 */
interface OrderEditorInterface
{
    /**
     * Edit order address
     *
     * @param int $orderId
     * @param string $addressType
     * @param mixed[] $addressData
     * @return bool
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function editAddress(int $orderId, string $addressType, array $addressData): bool;

    /**
     * Edit order items
     *
     * @param int $orderId
     * @param mixed[] $itemsData
     * @return bool
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function editItems(int $orderId, array $itemsData): bool;

    /**
     * Edit order shipping method
     *
     * @param int $orderId
     * @param string $shippingMethod
     * @param mixed[] $shippingData
     * @return bool
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function editShipping(int $orderId, string $shippingMethod, array $shippingData): bool;

    /**
     * Edit order payment information
     *
     * @param int $orderId
     * @param mixed[] $paymentData
     * @return bool
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function editPayment(int $orderId, array $paymentData): bool;

    /**
     * Edit order customer information
     *
     * @param int $orderId
     * @param mixed[] $customerData
     * @return bool
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function editCustomerInfo(int $orderId, array $customerData): bool;

    /**
     * Apply or remove coupon code on order
     *
     * @param int $orderId
     * @param string $couponCode
     * @return bool
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function editCoupon(int $orderId, string $couponCode): bool;

    /**
     * Get edit history for an order
     *
     * @param int $orderId
     * @return \TurkSab\OrderEditor\Api\Data\EditHistorySearchResultsInterface
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function getEditHistory(int $orderId): \TurkSab\OrderEditor\Api\Data\EditHistorySearchResultsInterface;

    /**
     * Preview changes before applying them to the order
     *
     * @param int $orderId
     * @param mixed[] $changes
     * @return mixed[]
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function previewChanges(int $orderId, array $changes): array;

    /**
     * Rollback order to a previous snapshot
     *
     * @param int $orderId
     * @param int $historyId
     * @return bool
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function rollback(int $orderId, int $historyId): bool;
}
