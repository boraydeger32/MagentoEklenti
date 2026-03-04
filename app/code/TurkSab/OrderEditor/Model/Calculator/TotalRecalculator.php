<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Calculator;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use Psr\Log\LoggerInterface;

/**
 * Core recalculation engine for order totals.
 *
 * Recalculates subtotal, tax, shipping, discount, and grand_total
 * with base/store currency support and 4-decimal precision.
 */
class TotalRecalculator
{
    private const PRECISION = 4;

    /**
     * @param TaxRecalculator $taxRecalculator
     * @param ShippingRecalculator $shippingRecalculator
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly TaxRecalculator $taxRecalculator,
        private readonly ShippingRecalculator $shippingRecalculator,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Recalculate all order totals
     *
     * @param OrderInterface $order
     * @param bool $recalculateTax
     * @param bool $recalculateShipping
     * @return OrderInterface
     */
    public function recalculate(
        OrderInterface $order,
        bool $recalculateTax = true,
        bool $recalculateShipping = false
    ): OrderInterface {
        try {
            $this->recalculateSubtotal($order);

            if ($recalculateTax) {
                $this->taxRecalculator->recalculate($order);
            }

            if ($recalculateShipping) {
                $this->shippingRecalculator->recalculate($order);
            }

            $this->recalculateDiscount($order);
            $this->recalculateGrandTotal($order);

            return $order;
        } catch (\Throwable $e) {
            $this->logger->error(__('Failed to recalculate order totals'), [
                'order_id' => $order->getEntityId(),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Recalculate subtotal from order items
     *
     * @param OrderInterface $order
     * @return void
     */
    private function recalculateSubtotal(OrderInterface $order): void
    {
        $subtotal = 0.0;
        $baseSubtotal = 0.0;
        $subtotalInclTax = 0.0;
        $baseSubtotalInclTax = 0.0;
        $totalQtyOrdered = 0.0;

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

            $totalQtyOrdered += $qty;

            $rowTotal = $this->round((float) $item->getPrice() * $qty);
            $baseRowTotal = $this->round((float) $item->getBasePrice() * $qty);

            $item->setRowTotal($rowTotal);
            $item->setBaseRowTotal($baseRowTotal);

            $rowTotalInclTax = $this->round($rowTotal + (float) $item->getTaxAmount());
            $baseRowTotalInclTax = $this->round($baseRowTotal + (float) $item->getBaseTaxAmount());

            $item->setRowTotalInclTax($rowTotalInclTax);
            $item->setBaseRowTotalInclTax($baseRowTotalInclTax);

            $subtotal += $rowTotal;
            $baseSubtotal += $baseRowTotal;
            $subtotalInclTax += $rowTotalInclTax;
            $baseSubtotalInclTax += $baseRowTotalInclTax;
        }

        $order->setSubtotal($this->round($subtotal));
        $order->setBaseSubtotal($this->round($baseSubtotal));
        $order->setSubtotalInclTax($this->round($subtotalInclTax));
        $order->setBaseSubtotalInclTax($this->round($baseSubtotalInclTax));
        $order->setTotalQtyOrdered($totalQtyOrdered);
    }

    /**
     * Recalculate discount totals from order items
     *
     * @param OrderInterface $order
     * @return void
     */
    private function recalculateDiscount(OrderInterface $order): void
    {
        $discountAmount = 0.0;
        $baseDiscountAmount = 0.0;

        /** @var OrderItemInterface $item */
        foreach ($order->getItems() as $item) {
            if ($item->getParentItemId()) {
                continue;
            }

            if ($item->getIsDeleted()) {
                continue;
            }

            $discountAmount += (float) $item->getDiscountAmount();
            $baseDiscountAmount += (float) $item->getBaseDiscountAmount();
        }

        $order->setDiscountAmount($this->round(-abs($discountAmount)));
        $order->setBaseDiscountAmount($this->round(-abs($baseDiscountAmount)));
    }

    /**
     * Recalculate grand total from all components
     *
     * @param OrderInterface $order
     * @return void
     */
    private function recalculateGrandTotal(OrderInterface $order): void
    {
        $grandTotal = $this->round(
            (float) $order->getSubtotal()
            + (float) $order->getTaxAmount()
            + (float) $order->getShippingAmount()
            + (float) $order->getDiscountAmount()
        );

        $baseGrandTotal = $this->round(
            (float) $order->getBaseSubtotal()
            + (float) $order->getBaseTaxAmount()
            + (float) $order->getBaseShippingAmount()
            + (float) $order->getBaseDiscountAmount()
        );

        // Grand total must not be negative
        $grandTotal = max(0.0, $grandTotal);
        $baseGrandTotal = max(0.0, $baseGrandTotal);

        $order->setGrandTotal($this->round($grandTotal));
        $order->setBaseGrandTotal($this->round($baseGrandTotal));

        // Update total due (grand total minus total paid)
        $totalPaid = (float) $order->getTotalPaid();
        $baseTotalPaid = (float) $order->getBaseTotalPaid();

        $order->setTotalDue($this->round($grandTotal - $totalPaid));
        $order->setBaseTotalDue($this->round($baseGrandTotal - $baseTotalPaid));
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
