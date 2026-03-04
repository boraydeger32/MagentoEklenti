<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Inventory;

use Magento\Framework\Exception\LocalizedException;
use Magento\InventoryReservationsApi\Model\AppendReservationsInterface;
use Magento\InventoryReservationsApi\Model\ReservationBuilderInterface;
use Magento\InventorySalesApi\Api\Data\ItemToSellInterfaceFactory;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterfaceFactory;
use Magento\InventorySalesApi\Api\Data\SalesEventInterface;
use Magento\InventorySalesApi\Api\Data\SalesEventInterfaceFactory;
use Magento\InventorySalesApi\Api\Data\SalesEventExtensionFactory;
use Magento\InventorySalesApi\Api\PlaceReservationsForSalesEventInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * MSI reservation manager for order editing.
 *
 * Creates compensating reservations when item quantities change during order edits.
 * Uses PlaceReservationsForSalesEventInterface for standard qty adjustments and
 * AppendReservationsInterface for direct compensation scenarios (rollback).
 *
 * Reservation sign convention:
 * - Negative = sale/deduction from salable qty
 * - Positive = compensation (return to salable qty)
 */
class ReservationManager
{
    private const SALES_EVENT_TYPE = 'order_edit';
    private const SALES_EVENT_OBJECT_TYPE = 'order';

    /**
     * @param PlaceReservationsForSalesEventInterface $placeReservations
     * @param AppendReservationsInterface $appendReservations
     * @param ReservationBuilderInterface $reservationBuilder
     * @param ItemToSellInterfaceFactory $itemToSellFactory
     * @param SalesEventInterfaceFactory $salesEventFactory
     * @param SalesChannelInterfaceFactory $salesChannelFactory
     * @param SalesEventExtensionFactory $salesEventExtensionFactory
     * @param StoreManagerInterface $storeManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly PlaceReservationsForSalesEventInterface $placeReservations,
        private readonly AppendReservationsInterface $appendReservations,
        private readonly ReservationBuilderInterface $reservationBuilder,
        private readonly ItemToSellInterfaceFactory $itemToSellFactory,
        private readonly SalesEventInterfaceFactory $salesEventFactory,
        private readonly SalesChannelInterfaceFactory $salesChannelFactory,
        private readonly SalesEventExtensionFactory $salesEventExtensionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Adjust reservations for quantity changes on order items.
     *
     * When qty increases, additional stock is reserved (negative reservation).
     * When qty decreases, stock is returned to salable (positive compensation).
     *
     * @param OrderInterface $order
     * @param array<string, float> $qtyChanges SKU => qty delta (positive = increase, negative = decrease)
     * @return void
     * @throws LocalizedException
     */
    public function adjustReservations(OrderInterface $order, array $qtyChanges): void
    {
        if (empty($qtyChanges)) {
            return;
        }

        $itemsToSell = [];
        foreach ($qtyChanges as $sku => $qtyDelta) {
            if (abs($qtyDelta) < 0.0001) {
                continue;
            }

            // For PlaceReservationsForSalesEvent, qty sign matches delta:
            // positive delta (qty increase) = more items sold = negative reservation internally
            // negative delta (qty decrease) = items returned = positive compensation internally
            // The API handles sign conversion internally, so we pass the raw delta as negative
            // because ItemToSell qty represents "items to sell" (positive = deduct from salable)
            $itemsToSell[] = $this->itemToSellFactory->create([
                'sku' => (string)$sku,
                'qty' => (float)$qtyDelta
            ]);
        }

        if (empty($itemsToSell)) {
            return;
        }

        try {
            $salesChannel = $this->getSalesChannel($order);
            $salesEvent = $this->createSalesEvent($order);

            $this->placeReservations->execute($itemsToSell, $salesChannel, $salesEvent);

            $this->logger->info(
                __('Order edit reservations placed for order #%1', $order->getIncrementId()),
                ['qty_changes' => $qtyChanges]
            );
        } catch (\Exception $e) {
            $this->logger->error(
                __('Failed to place reservations for order #%1: %2', $order->getIncrementId(), $e->getMessage())
            );
            throw new LocalizedException(
                __('Unable to adjust inventory reservations: %1', $e->getMessage()),
                $e
            );
        }
    }

    /**
     * Create compensating reservations for rollback scenarios.
     *
     * Uses low-level AppendReservationsInterface to directly append compensation
     * reservations without going through the sales event pipeline.
     *
     * @param OrderInterface $order
     * @param array<string, float> $qtyCompensations SKU => compensating qty (positive = return to salable)
     * @return void
     * @throws LocalizedException
     */
    public function compensateReservations(OrderInterface $order, array $qtyCompensations): void
    {
        if (empty($qtyCompensations)) {
            return;
        }

        $reservations = [];
        foreach ($qtyCompensations as $sku => $compensatingQty) {
            if (abs($compensatingQty) < 0.0001) {
                continue;
            }

            $reservations[] = $this->reservationBuilder
                ->setSku((string)$sku)
                ->setQuantity((float)$compensatingQty)
                ->setStockId($this->getStockIdForOrder($order))
                ->setMetadata(
                    json_encode([
                        'event_type' => 'order_edit_compensation',
                        'object_type' => self::SALES_EVENT_OBJECT_TYPE,
                        'object_id' => (string)$order->getEntityId(),
                        'object_increment_id' => $order->getIncrementId()
                    ]) ?: ''
                )
                ->build();
        }

        if (empty($reservations)) {
            return;
        }

        try {
            $this->appendReservations->execute($reservations);

            $this->logger->info(
                __('Compensating reservations appended for order #%1', $order->getIncrementId()),
                ['compensations' => $qtyCompensations]
            );
        } catch (\Exception $e) {
            $this->logger->error(
                __('Failed to append compensating reservations for order #%1: %2', $order->getIncrementId(), $e->getMessage())
            );
            throw new LocalizedException(
                __('Unable to create compensating reservations: %1', $e->getMessage()),
                $e
            );
        }
    }

    /**
     * Calculate qty changes between original and updated order items.
     *
     * @param OrderItemInterface[] $originalItems
     * @param OrderItemInterface[] $updatedItems
     * @return array<string, float> SKU => qty delta
     */
    public function calculateQtyChanges(array $originalItems, array $updatedItems): array
    {
        $originalQtys = [];
        foreach ($originalItems as $item) {
            if ($item->getParentItemId() || $item->getIsVirtual()) {
                continue;
            }
            $sku = $item->getSku();
            $originalQtys[$sku] = ($originalQtys[$sku] ?? 0) + (float)$item->getQtyOrdered();
        }

        $updatedQtys = [];
        foreach ($updatedItems as $item) {
            if ($item->getParentItemId() || $item->getIsVirtual()) {
                continue;
            }
            $sku = $item->getSku();
            $updatedQtys[$sku] = ($updatedQtys[$sku] ?? 0) + (float)$item->getQtyOrdered();
        }

        $changes = [];
        $allSkus = array_unique(array_merge(array_keys($originalQtys), array_keys($updatedQtys)));

        foreach ($allSkus as $sku) {
            $original = $originalQtys[$sku] ?? 0.0;
            $updated = $updatedQtys[$sku] ?? 0.0;
            $delta = $updated - $original;

            if (abs($delta) >= 0.0001) {
                $changes[$sku] = $delta;
            }
        }

        return $changes;
    }

    /**
     * Get sales channel for the order's website.
     *
     * @param OrderInterface $order
     * @return SalesChannelInterface
     */
    private function getSalesChannel(OrderInterface $order): SalesChannelInterface
    {
        $websiteCode = $this->storeManager->getWebsite(
            $this->storeManager->getStore($order->getStoreId())->getWebsiteId()
        )->getCode();

        return $this->salesChannelFactory->create([
            'data' => [
                'type' => SalesChannelInterface::TYPE_WEBSITE,
                'code' => $websiteCode
            ]
        ]);
    }

    /**
     * Create a sales event for the order edit.
     *
     * @param OrderInterface $order
     * @return SalesEventInterface
     */
    private function createSalesEvent(OrderInterface $order): SalesEventInterface
    {
        $salesEventExtension = $this->salesEventExtensionFactory->create([
            'data' => [
                'objectIncrementId' => $order->getIncrementId()
            ]
        ]);

        return $this->salesEventFactory->create([
            'type' => self::SALES_EVENT_TYPE,
            'objectType' => self::SALES_EVENT_OBJECT_TYPE,
            'objectId' => (string)$order->getEntityId()
        ])->setExtensionAttributes($salesEventExtension);
    }

    /**
     * Get stock ID for the order's sales channel.
     *
     * For simplicity, returns default stock ID. In multi-stock setups,
     * this should resolve via StockResolverInterface.
     *
     * @param OrderInterface $order
     * @return int
     */
    private function getStockIdForOrder(OrderInterface $order): int
    {
        // Default stock ID; in production multi-source setups, resolve via
        // \Magento\InventorySalesApi\Api\StockResolverInterface
        return 1;
    }
}
