<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Test\Unit\Model\Calculator;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use TurkSab\OrderEditor\Model\Calculator\ShippingRecalculator;
use TurkSab\OrderEditor\Model\Calculator\TaxRecalculator;
use TurkSab\OrderEditor\Model\Calculator\TotalRecalculator;

/**
 * Unit tests for TotalRecalculator
 *
 * @covers \TurkSab\OrderEditor\Model\Calculator\TotalRecalculator
 */
class TotalRecalculatorTest extends TestCase
{
    private TotalRecalculator $recalculator;
    private TaxRecalculator&MockObject $taxRecalculator;
    private ShippingRecalculator&MockObject $shippingRecalculator;
    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        $this->taxRecalculator = $this->createMock(TaxRecalculator::class);
        $this->shippingRecalculator = $this->createMock(ShippingRecalculator::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->recalculator = new TotalRecalculator(
            $this->taxRecalculator,
            $this->shippingRecalculator,
            $this->logger
        );
    }

    public function testSubtotalCalculatedFromItems(): void
    {
        $item1 = $this->createOrderItem(10.50, 10.50, 2.0, 0.0, 0.0, 0.0, 0.0);
        $item2 = $this->createOrderItem(25.75, 25.75, 1.0, 0.0, 0.0, 0.0, 0.0);

        $order = $this->createOrderWithItems([$item1, $item2]);

        $order->expects($this->once())
            ->method('setSubtotal')
            ->with(46.75); // 10.50*2 + 25.75*1
        $order->expects($this->once())
            ->method('setBaseSubtotal')
            ->with(46.75);

        $this->recalculator->recalculate($order, false);
    }

    public function testSubtotalWithTaxInclusion(): void
    {
        $item = $this->createOrderItem(100.0, 100.0, 2.0, 18.0, 18.0, 0.0, 0.0);

        $order = $this->createOrderWithItems([$item]);

        $order->expects($this->once())
            ->method('setSubtotalInclTax')
            ->with(218.0); // (100*2) + 18 tax
        $order->expects($this->once())
            ->method('setBaseSubtotalInclTax')
            ->with(218.0);

        $this->recalculator->recalculate($order, false);
    }

    public function testFourDecimalPrecision(): void
    {
        // 33.3333 * 3 = 99.9999 (must maintain 4 decimal precision)
        $item = $this->createOrderItem(33.3333, 33.3333, 3.0, 0.0, 0.0, 0.0, 0.0);

        $order = $this->createOrderWithItems([$item]);

        $order->expects($this->once())
            ->method('setSubtotal')
            ->with(99.9999);

        $this->recalculator->recalculate($order, false);
    }

    public function testPrecisionRounding(): void
    {
        // 10.12345 should round to 10.1235 at 4 decimal precision
        // We test via price * qty: 3.33335 * 3 = 10.00005 -> rounds to 10.0001
        $item = $this->createOrderItem(3.33335, 3.33335, 3.0, 0.0, 0.0, 0.0, 0.0);

        $order = $this->createOrderWithItems([$item]);

        // 3.33335 * 3 = 10.00005, rounded to 4 decimals = 10.0001
        $order->expects($this->once())
            ->method('setSubtotal')
            ->with(10.0001);

        $this->recalculator->recalculate($order, false);
    }

    public function testMultiCurrencyBaseAndStoreTotals(): void
    {
        // Store price differs from base price (e.g., EUR vs USD)
        $item = $this->createOrderItem(100.0, 85.0, 1.0, 0.0, 0.0, 0.0, 0.0);

        $order = $this->createOrderWithItems([$item]);

        $order->expects($this->once())->method('setSubtotal')->with(100.0);
        $order->expects($this->once())->method('setBaseSubtotal')->with(85.0);

        $this->recalculator->recalculate($order, false);
    }

    public function testDiscountRecalculation(): void
    {
        $item = $this->createOrderItem(50.0, 50.0, 2.0, 0.0, 0.0, 10.0, 10.0);

        $order = $this->createOrderWithItems([$item]);

        $order->expects($this->once())
            ->method('setDiscountAmount')
            ->with(-10.0);
        $order->expects($this->once())
            ->method('setBaseDiscountAmount')
            ->with(-10.0);

        $this->recalculator->recalculate($order, false);
    }

    public function testGrandTotalCalculation(): void
    {
        $item = $this->createOrderItem(100.0, 100.0, 1.0, 0.0, 0.0, 0.0, 0.0);
        $order = $this->createOrderWithItems([$item]);

        // Configure order tax and shipping for grand total
        $order->method('getTaxAmount')->willReturn(18.0);
        $order->method('getBaseTaxAmount')->willReturn(18.0);
        $order->method('getShippingAmount')->willReturn(10.0);
        $order->method('getBaseShippingAmount')->willReturn(10.0);
        $order->method('getDiscountAmount')->willReturn(-5.0);
        $order->method('getBaseDiscountAmount')->willReturn(-5.0);
        $order->method('getTotalPaid')->willReturn(0.0);
        $order->method('getBaseTotalPaid')->willReturn(0.0);

        // Grand = 100 + 18 + 10 - 5 = 123
        $order->expects($this->once())->method('setGrandTotal')->with(123.0);
        $order->expects($this->once())->method('setBaseGrandTotal')->with(123.0);
        $order->expects($this->once())->method('setTotalDue')->with(123.0);

        $this->recalculator->recalculate($order, false);
    }

    public function testGrandTotalNeverNegative(): void
    {
        $item = $this->createOrderItem(10.0, 10.0, 1.0, 0.0, 0.0, 0.0, 0.0);
        $order = $this->createOrderWithItems([$item]);

        $order->method('getTaxAmount')->willReturn(0.0);
        $order->method('getBaseTaxAmount')->willReturn(0.0);
        $order->method('getShippingAmount')->willReturn(0.0);
        $order->method('getBaseShippingAmount')->willReturn(0.0);
        $order->method('getDiscountAmount')->willReturn(-100.0);
        $order->method('getBaseDiscountAmount')->willReturn(-100.0);
        $order->method('getTotalPaid')->willReturn(0.0);
        $order->method('getBaseTotalPaid')->willReturn(0.0);

        $order->expects($this->once())->method('setGrandTotal')->with(0.0);
        $order->expects($this->once())->method('setBaseGrandTotal')->with(0.0);

        $this->recalculator->recalculate($order, false);
    }

    public function testParentItemsAreSkipped(): void
    {
        $parentItem = $this->createOrderItem(50.0, 50.0, 1.0, 0.0, 0.0, 0.0, 0.0);
        $childItem = $this->createOrderItem(50.0, 50.0, 1.0, 0.0, 0.0, 0.0, 0.0);
        $childItem->method('getParentItemId')->willReturn(1);

        $order = $this->createOrderWithItems([$parentItem, $childItem], false);

        // Only parent item counted: subtotal = 50
        $order->expects($this->once())->method('setSubtotal')->with(50.0);

        $this->recalculator->recalculate($order, false);
    }

    public function testDeletedItemsAreSkipped(): void
    {
        $activeItem = $this->createOrderItem(30.0, 30.0, 1.0, 0.0, 0.0, 0.0, 0.0);
        $deletedItem = $this->createOrderItem(70.0, 70.0, 1.0, 0.0, 0.0, 0.0, 0.0);
        $deletedItem->method('getIsDeleted')->willReturn(true);

        $order = $this->createOrderWithItems([$activeItem, $deletedItem], false);

        $order->expects($this->once())->method('setSubtotal')->with(30.0);

        $this->recalculator->recalculate($order, false);
    }

    public function testZeroQtyItemsAreSkipped(): void
    {
        $item = $this->createOrderItem(50.0, 50.0, 0.0, 0.0, 0.0, 0.0, 0.0);

        $order = $this->createOrderWithItems([$item]);

        $order->expects($this->once())->method('setSubtotal')->with(0.0);
        $order->expects($this->once())->method('setTotalQtyOrdered')->with(0.0);

        $this->recalculator->recalculate($order, false);
    }

    public function testTaxRecalculationDelegated(): void
    {
        $item = $this->createOrderItem(10.0, 10.0, 1.0, 0.0, 0.0, 0.0, 0.0);
        $order = $this->createOrderWithItems([$item]);
        $this->configureOrderTotals($order);

        $this->taxRecalculator->expects($this->once())
            ->method('recalculate')
            ->with($order);

        $this->recalculator->recalculate($order, true);
    }

    public function testShippingRecalculationDelegated(): void
    {
        $item = $this->createOrderItem(10.0, 10.0, 1.0, 0.0, 0.0, 0.0, 0.0);
        $order = $this->createOrderWithItems([$item]);
        $this->configureOrderTotals($order);

        $this->shippingRecalculator->expects($this->once())
            ->method('recalculate')
            ->with($order);

        $this->recalculator->recalculate($order, true, true);
    }

    public function testTotalDueAccountsForPaidAmount(): void
    {
        $item = $this->createOrderItem(100.0, 100.0, 1.0, 0.0, 0.0, 0.0, 0.0);
        $order = $this->createOrderWithItems([$item]);

        $order->method('getTaxAmount')->willReturn(0.0);
        $order->method('getBaseTaxAmount')->willReturn(0.0);
        $order->method('getShippingAmount')->willReturn(0.0);
        $order->method('getBaseShippingAmount')->willReturn(0.0);
        $order->method('getDiscountAmount')->willReturn(0.0);
        $order->method('getBaseDiscountAmount')->willReturn(0.0);
        $order->method('getTotalPaid')->willReturn(50.0);
        $order->method('getBaseTotalPaid')->willReturn(50.0);

        $order->expects($this->once())->method('setTotalDue')->with(50.0);
        $order->expects($this->once())->method('setBaseTotalDue')->with(50.0);

        $this->recalculator->recalculate($order, false);
    }

    public function testExceptionIsLoggedAndRethrown(): void
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('getEntityId')->willReturn(1);
        $order->method('getItems')->willThrowException(new \RuntimeException('DB error'));

        $this->logger->expects($this->once())->method('error');

        $this->expectException(\RuntimeException::class);
        $this->recalculator->recalculate($order, false);
    }

    public function testTotalQtyOrderedSum(): void
    {
        $item1 = $this->createOrderItem(10.0, 10.0, 3.0, 0.0, 0.0, 0.0, 0.0);
        $item2 = $this->createOrderItem(20.0, 20.0, 2.0, 0.0, 0.0, 0.0, 0.0);

        $order = $this->createOrderWithItems([$item1, $item2]);

        $order->expects($this->once())->method('setTotalQtyOrdered')->with(5.0);

        $this->recalculator->recalculate($order, false);
    }

    /**
     * Create a mock order item
     */
    private function createOrderItem(
        float $price,
        float $basePrice,
        float $qty,
        float $taxAmount,
        float $baseTaxAmount,
        float $discountAmount,
        float $baseDiscountAmount
    ): OrderItemInterface&MockObject {
        $item = $this->createMock(OrderItemInterface::class);
        $item->method('getParentItemId')->willReturn(null);
        $item->method('getIsDeleted')->willReturn(false);
        $item->method('getPrice')->willReturn($price);
        $item->method('getBasePrice')->willReturn($basePrice);
        $item->method('getQtyOrdered')->willReturn($qty);
        $item->method('getTaxAmount')->willReturn($taxAmount);
        $item->method('getBaseTaxAmount')->willReturn($baseTaxAmount);
        $item->method('getDiscountAmount')->willReturn($discountAmount);
        $item->method('getBaseDiscountAmount')->willReturn($baseDiscountAmount);
        return $item;
    }

    /**
     * Create a mock order with items
     *
     * @param array<OrderItemInterface&MockObject> $items
     */
    private function createOrderWithItems(array $items, bool $configureDefaults = true): OrderInterface&MockObject
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('getItems')->willReturn($items);
        $order->method('getEntityId')->willReturn(1);

        if ($configureDefaults) {
            $this->configureOrderTotals($order);
        }

        return $order;
    }

    /**
     * Configure default return values for order total getters
     */
    private function configureOrderTotals(OrderInterface&MockObject $order): void
    {
        $order->method('getTaxAmount')->willReturn(0.0);
        $order->method('getBaseTaxAmount')->willReturn(0.0);
        $order->method('getShippingAmount')->willReturn(0.0);
        $order->method('getBaseShippingAmount')->willReturn(0.0);
        $order->method('getDiscountAmount')->willReturn(0.0);
        $order->method('getBaseDiscountAmount')->willReturn(0.0);
        $order->method('getTotalPaid')->willReturn(0.0);
        $order->method('getBaseTotalPaid')->willReturn(0.0);
    }
}
