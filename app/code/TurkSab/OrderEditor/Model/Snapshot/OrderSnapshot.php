<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Snapshot;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderAddressInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use Magento\Sales\Api\Data\OrderPaymentInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;

/**
 * Captures full order state as a JSON-serializable snapshot
 */
class OrderSnapshot
{
    /**
     * @param Json $json
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Json $json,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Capture full order state as an associative array
     *
     * @param OrderInterface $order
     * @return array<string, mixed>
     */
    public function capture(OrderInterface $order): array
    {
        try {
            return [
                'order' => $this->captureOrderData($order),
                'items' => $this->captureItems($order),
                'billing_address' => $this->captureAddress($order->getBillingAddress()),
                'shipping_address' => $this->captureAddress($order->getShippingAddress()),
                'payment' => $this->capturePayment($order->getPayment()),
                'totals' => $this->captureTotals($order),
            ];
        } catch (\Throwable $e) {
            $this->logger->error('Failed to capture order snapshot', [
                'order_id' => $order->getEntityId(),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Serialize snapshot to JSON string
     *
     * @param array<string, mixed> $snapshot
     * @return string
     */
    public function toJson(array $snapshot): string
    {
        return $this->json->serialize($snapshot);
    }

    /**
     * Deserialize JSON string to snapshot array
     *
     * @param string $jsonString
     * @return array<string, mixed>
     */
    public function fromJson(string $jsonString): array
    {
        return $this->json->unserialize($jsonString);
    }

    /**
     * Capture core order data fields
     *
     * @param OrderInterface $order
     * @return array<string, mixed>
     */
    private function captureOrderData(OrderInterface $order): array
    {
        return [
            'entity_id' => $order->getEntityId(),
            'increment_id' => $order->getIncrementId(),
            'state' => $order->getState(),
            'status' => $order->getStatus(),
            'store_id' => $order->getStoreId(),
            'customer_id' => $order->getCustomerId(),
            'customer_email' => $order->getCustomerEmail(),
            'customer_firstname' => $order->getCustomerFirstname(),
            'customer_lastname' => $order->getCustomerLastname(),
            'customer_group_id' => $order->getCustomerGroupId(),
            'coupon_code' => $order->getCouponCode(),
            'shipping_method' => $order->getShippingMethod(),
            'shipping_description' => $order->getShippingDescription(),
            'order_currency_code' => $order->getOrderCurrencyCode(),
            'base_currency_code' => $order->getBaseCurrencyCode(),
            'weight' => $order->getWeight(),
            'total_qty_ordered' => $order->getTotalQtyOrdered(),
        ];
    }

    /**
     * Capture all order items
     *
     * @param OrderInterface $order
     * @return array<int, array<string, mixed>>
     */
    private function captureItems(OrderInterface $order): array
    {
        $items = [];
        foreach ($order->getItems() as $item) {
            /** @var OrderItemInterface $item */
            if ($item->getParentItemId()) {
                continue; // Skip child items of configurables/bundles
            }
            $items[] = [
                'item_id' => $item->getItemId(),
                'product_id' => $item->getProductId(),
                'sku' => $item->getSku(),
                'name' => $item->getName(),
                'qty_ordered' => $item->getQtyOrdered(),
                'price' => $item->getPrice(),
                'base_price' => $item->getBasePrice(),
                'original_price' => $item->getOriginalPrice(),
                'discount_amount' => $item->getDiscountAmount(),
                'base_discount_amount' => $item->getBaseDiscountAmount(),
                'tax_amount' => $item->getTaxAmount(),
                'base_tax_amount' => $item->getBaseTaxAmount(),
                'tax_percent' => $item->getTaxPercent(),
                'row_total' => $item->getRowTotal(),
                'base_row_total' => $item->getBaseRowTotal(),
                'row_total_incl_tax' => $item->getRowTotalInclTax(),
                'weight' => $item->getWeight(),
                'product_type' => $item->getProductType(),
            ];
        }
        return $items;
    }

    /**
     * Capture address data
     *
     * @param OrderAddressInterface|null $address
     * @return array<string, mixed>|null
     */
    private function captureAddress(?OrderAddressInterface $address): ?array
    {
        if ($address === null) {
            return null;
        }
        return [
            'entity_id' => $address->getEntityId(),
            'address_type' => $address->getAddressType(),
            'firstname' => $address->getFirstname(),
            'lastname' => $address->getLastname(),
            'company' => $address->getCompany(),
            'street' => $address->getStreet(),
            'city' => $address->getCity(),
            'region' => $address->getRegion(),
            'region_id' => $address->getRegionId(),
            'postcode' => $address->getPostcode(),
            'country_id' => $address->getCountryId(),
            'telephone' => $address->getTelephone(),
            'email' => $address->getEmail(),
        ];
    }

    /**
     * Capture payment data
     *
     * @param OrderPaymentInterface|null $payment
     * @return array<string, mixed>|null
     */
    private function capturePayment(?OrderPaymentInterface $payment): ?array
    {
        if ($payment === null) {
            return null;
        }
        return [
            'entity_id' => $payment->getEntityId(),
            'method' => $payment->getMethod(),
            'additional_information' => $payment->getAdditionalInformation(),
            'cc_last4' => $payment->getCcLast4(),
            'cc_type' => $payment->getCcType(),
            'po_number' => $payment->getPoNumber(),
        ];
    }

    /**
     * Capture order totals
     *
     * @param OrderInterface $order
     * @return array<string, mixed>
     */
    private function captureTotals(OrderInterface $order): array
    {
        return [
            'subtotal' => $order->getSubtotal(),
            'base_subtotal' => $order->getBaseSubtotal(),
            'subtotal_incl_tax' => $order->getSubtotalInclTax(),
            'tax_amount' => $order->getTaxAmount(),
            'base_tax_amount' => $order->getBaseTaxAmount(),
            'shipping_amount' => $order->getShippingAmount(),
            'base_shipping_amount' => $order->getBaseShippingAmount(),
            'shipping_incl_tax' => $order->getShippingInclTax(),
            'shipping_tax_amount' => $order->getShippingTaxAmount(),
            'discount_amount' => $order->getDiscountAmount(),
            'base_discount_amount' => $order->getBaseDiscountAmount(),
            'grand_total' => $order->getGrandTotal(),
            'base_grand_total' => $order->getBaseGrandTotal(),
        ];
    }
}
