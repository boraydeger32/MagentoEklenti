<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Calculator;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use Magento\Tax\Api\TaxCalculationInterface;
use Magento\Tax\Model\Config as TaxConfig;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Framework\DataObject;
use Psr\Log\LoggerInterface;

/**
 * Recalculates taxes based on address jurisdiction.
 *
 * Supports both tax-inclusive and tax-exclusive pricing modes
 * using Magento native TaxCalculationInterface.
 */
class TaxRecalculator
{
    private const PRECISION = 4;

    /**
     * @param TaxCalculationInterface $taxCalculation
     * @param TaxConfig $taxConfig
     * @param GroupRepositoryInterface $groupRepository
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly TaxCalculationInterface $taxCalculation,
        private readonly TaxConfig $taxConfig,
        private readonly GroupRepositoryInterface $groupRepository,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Recalculate taxes for the order based on current address
     *
     * @param OrderInterface $order
     * @return OrderInterface
     */
    public function recalculate(OrderInterface $order): OrderInterface
    {
        try {
            $taxAddress = $this->getTaxAddress($order);
            $customerTaxClassId = $this->getCustomerTaxClassId($order);
            $storeId = (int) $order->getStoreId();
            $priceIncludesTax = $this->taxConfig->priceIncludesTax($storeId);

            $totalTax = 0.0;
            $baseTotalTax = 0.0;

            /** @var OrderItemInterface $item */
            foreach ($order->getItems() as $item) {
                if ($item->getParentItemId()) {
                    continue;
                }

                if ($item->getIsDeleted()) {
                    continue;
                }

                $qty = (float) $item->getQtyOrdered();
                if ($qty <= 0) {
                    continue;
                }

                $this->recalculateItemTax(
                    $item,
                    $taxAddress,
                    $customerTaxClassId,
                    $storeId,
                    $priceIncludesTax
                );

                $totalTax += (float) $item->getTaxAmount();
                $baseTotalTax += (float) $item->getBaseTaxAmount();
            }

            // Recalculate shipping tax
            $shippingTax = $this->recalculateShippingTax(
                $order,
                $taxAddress,
                $customerTaxClassId,
                $storeId,
                $priceIncludesTax
            );

            $totalTax += $shippingTax['tax'];
            $baseTotalTax += $shippingTax['base_tax'];

            $order->setTaxAmount($this->round($totalTax));
            $order->setBaseTaxAmount($this->round($baseTotalTax));

            return $order;
        } catch (\Throwable $e) {
            $this->logger->error(__('Failed to recalculate order taxes'), [
                'order_id' => $order->getEntityId(),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Recalculate tax for a single order item
     *
     * @param OrderItemInterface $item
     * @param DataObject $taxAddress
     * @param int $customerTaxClassId
     * @param int $storeId
     * @param bool $priceIncludesTax
     * @return void
     */
    private function recalculateItemTax(
        OrderItemInterface $item,
        DataObject $taxAddress,
        int $customerTaxClassId,
        int $storeId,
        bool $priceIncludesTax
    ): void {
        $productTaxClassId = (int) $item->getProduct()?->getTaxClassId();
        if (!$productTaxClassId) {
            $productTaxClassId = (int) $item->getData('tax_class_id');
        }

        $taxRate = $this->getTaxRate(
            $productTaxClassId,
            $customerTaxClassId,
            $taxAddress,
            $storeId
        );

        $qty = (float) $item->getQtyOrdered();
        $price = (float) $item->getPrice();
        $basePrice = (float) $item->getBasePrice();

        if ($priceIncludesTax && $taxRate > 0) {
            // Price includes tax — extract tax from price
            $priceExclTax = $this->round($price / (1 + $taxRate / 100));
            $basePriceExclTax = $this->round($basePrice / (1 + $taxRate / 100));

            $taxAmount = $this->round(($price - $priceExclTax) * $qty);
            $baseTaxAmount = $this->round(($basePrice - $basePriceExclTax) * $qty);

            $item->setTaxPercent($taxRate);
            $item->setTaxAmount($taxAmount);
            $item->setBaseTaxAmount($baseTaxAmount);

            $item->setRowTotal($this->round($priceExclTax * $qty));
            $item->setBaseRowTotal($this->round($basePriceExclTax * $qty));
            $item->setRowTotalInclTax($this->round($price * $qty));
            $item->setBaseRowTotalInclTax($this->round($basePrice * $qty));
        } else {
            // Price excludes tax — calculate tax on top
            $taxAmount = $this->round($price * $qty * $taxRate / 100);
            $baseTaxAmount = $this->round($basePrice * $qty * $taxRate / 100);

            $item->setTaxPercent($taxRate);
            $item->setTaxAmount($taxAmount);
            $item->setBaseTaxAmount($baseTaxAmount);

            $rowTotal = $this->round($price * $qty);
            $baseRowTotal = $this->round($basePrice * $qty);

            $item->setRowTotal($rowTotal);
            $item->setBaseRowTotal($baseRowTotal);
            $item->setRowTotalInclTax($this->round($rowTotal + $taxAmount));
            $item->setBaseRowTotalInclTax($this->round($baseRowTotal + $baseTaxAmount));
        }
    }

    /**
     * Recalculate shipping tax
     *
     * @param OrderInterface $order
     * @param DataObject $taxAddress
     * @param int $customerTaxClassId
     * @param int $storeId
     * @param bool $priceIncludesTax
     * @return array{tax: float, base_tax: float}
     */
    private function recalculateShippingTax(
        OrderInterface $order,
        DataObject $taxAddress,
        int $customerTaxClassId,
        int $storeId,
        bool $priceIncludesTax
    ): array {
        $shippingTaxClassId = (int) $this->taxConfig->getShippingTaxClass($storeId);

        if (!$shippingTaxClassId) {
            $order->setShippingTaxAmount(0.0);
            $order->setBaseShippingTaxAmount(0.0);
            return ['tax' => 0.0, 'base_tax' => 0.0];
        }

        $taxRate = $this->getTaxRate(
            $shippingTaxClassId,
            $customerTaxClassId,
            $taxAddress,
            $storeId
        );

        $shippingAmount = (float) $order->getShippingAmount();
        $baseShippingAmount = (float) $order->getBaseShippingAmount();

        if ($priceIncludesTax && $taxRate > 0) {
            $shippingExclTax = $this->round($shippingAmount / (1 + $taxRate / 100));
            $baseShippingExclTax = $this->round($baseShippingAmount / (1 + $taxRate / 100));

            $shippingTax = $this->round($shippingAmount - $shippingExclTax);
            $baseShippingTax = $this->round($baseShippingAmount - $baseShippingExclTax);

            $order->setShippingAmount($shippingExclTax);
            $order->setBaseShippingAmount($baseShippingExclTax);
            $order->setShippingInclTax($shippingAmount);
            $order->setBaseShippingInclTax($baseShippingAmount);
        } else {
            $shippingTax = $this->round($shippingAmount * $taxRate / 100);
            $baseShippingTax = $this->round($baseShippingAmount * $taxRate / 100);

            $order->setShippingInclTax($this->round($shippingAmount + $shippingTax));
            $order->setBaseShippingInclTax($this->round($baseShippingAmount + $baseShippingTax));
        }

        $order->setShippingTaxAmount($shippingTax);
        $order->setBaseShippingTaxAmount($baseShippingTax);

        return ['tax' => $shippingTax, 'base_tax' => $baseShippingTax];
    }

    /**
     * Get tax rate for given product/customer class and address
     *
     * @param int $productTaxClassId
     * @param int $customerTaxClassId
     * @param DataObject $taxAddress
     * @param int $storeId
     * @return float
     */
    private function getTaxRate(
        int $productTaxClassId,
        int $customerTaxClassId,
        DataObject $taxAddress,
        int $storeId
    ): float {
        if (!$productTaxClassId) {
            return 0.0;
        }

        $rateRequest = new DataObject([
            'country_id' => $taxAddress->getData('country_id'),
            'region_id' => $taxAddress->getData('region_id'),
            'postcode' => $taxAddress->getData('postcode'),
            'customer_class_id' => $customerTaxClassId,
            'product_class_id' => $productTaxClassId,
            'store' => $storeId,
        ]);

        $rate = $this->taxCalculation->getCalculatedRate(
            $productTaxClassId,
            $customerTaxClassId,
            $storeId
        );

        return (float) $rate;
    }

    /**
     * Get address used for tax calculation (shipping or billing based on config)
     *
     * @param OrderInterface $order
     * @return DataObject
     */
    private function getTaxAddress(OrderInterface $order): DataObject
    {
        $taxBasedOn = $this->taxConfig->getTaxBasedOn();
        $address = null;

        if ($taxBasedOn === 'shipping') {
            $address = $order->getShippingAddress();
        }

        if (!$address || $taxBasedOn === 'billing') {
            $address = $order->getBillingAddress();
        }

        if (!$address) {
            return new DataObject();
        }

        return new DataObject([
            'country_id' => $address->getCountryId(),
            'region_id' => $address->getRegionId(),
            'postcode' => $address->getPostcode(),
        ]);
    }

    /**
     * Get customer tax class ID from customer group
     *
     * @param OrderInterface $order
     * @return int
     */
    private function getCustomerTaxClassId(OrderInterface $order): int
    {
        try {
            $groupId = (int) $order->getCustomerGroupId();
            $group = $this->groupRepository->getById($groupId);
            return (int) $group->getTaxClassId();
        } catch (\Exception $e) {
            $this->logger->warning(__('Could not resolve customer tax class'), [
                'order_id' => $order->getEntityId(),
                'customer_group_id' => $order->getCustomerGroupId(),
                'error' => $e->getMessage(),
            ]);
            return 0;
        }
    }

    /**
     * Round value to configured precision
     *
     * @param float $value
     * @return float
     */
    private function round(float $value): float
    {
        return round($value, self::PRECISION);
    }
}
