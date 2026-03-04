<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Editor;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use Magento\Sales\Api\Data\OrderItemInterfaceFactory;
use Magento\Sales\Api\OrderItemRepositoryInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use TurkSab\OrderEditor\Model\Calculator\TotalRecalculator;
use TurkSab\OrderEditor\Model\Grid\GridSynchronizer;
use TurkSab\OrderEditor\Model\Inventory\ReservationManager;
use TurkSab\OrderEditor\Model\Inventory\StockValidator;
use Psr\Log\LoggerInterface;

/**
 * Handles item qty changes, price overrides, item addition, and removal.
 *
 * Coordinates with MSI reservations, stock validation, and full recalculation
 * after any item modification.
 */
class ItemEditor
{
    /**
     * @param OrderRepositoryInterface $orderRepository
     * @param OrderItemRepositoryInterface $orderItemRepository
     * @param OrderItemInterfaceFactory $orderItemFactory
     * @param ProductRepositoryInterface $productRepository
     * @param TotalRecalculator $totalRecalculator
     * @param ReservationManager $reservationManager
     * @param StockValidator $stockValidator
     * @param GridSynchronizer $gridSynchronizer
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderItemRepositoryInterface $orderItemRepository,
        private readonly OrderItemInterfaceFactory $orderItemFactory,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly TotalRecalculator $totalRecalculator,
        private readonly ReservationManager $reservationManager,
        private readonly StockValidator $stockValidator,
        private readonly GridSynchronizer $gridSynchronizer,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Update quantity for an existing order item.
     *
     * Validates stock availability for increases, adjusts MSI reservations,
     * and recalculates order totals.
     *
     * @param OrderInterface $order
     * @param int $itemId
     * @param float $newQty
     * @return OrderInterface
     * @throws LocalizedException
     * @throws \InvalidArgumentException
     */
    public function updateItemQty(OrderInterface $order, int $itemId, float $newQty): OrderInterface
    {
        if ($newQty <= 0) {
            throw new \InvalidArgumentException(
                (string) __('Quantity must be greater than zero. Use removeItem() to remove items.')
            );
        }

        $item = $this->findOrderItem($order, $itemId);
        $oldQty = (float) $item->getQtyOrdered();
        $qtyDelta = $newQty - $oldQty;

        if (abs($qtyDelta) < 0.0001) {
            return $order;
        }

        $sku = $item->getSku();

        // Validate stock for qty increases
        if ($qtyDelta > 0) {
            $this->validateStock($order, [$sku => $qtyDelta]);
        }

        // Update item quantities
        $item->setQtyOrdered($newQty);
        $this->recalculateItemRowTotals($item);
        $this->orderItemRepository->save($item);

        // Adjust MSI reservations
        $this->reservationManager->adjustReservations($order, [$sku => $qtyDelta]);

        // Recalculate order totals
        $order = $this->totalRecalculator->recalculate($order, true, false);
        $this->orderRepository->save($order);
        $this->gridSynchronizer->synchronize($order);

        $this->logger->info(__('Order item qty updated.'), [
            'order_id' => $order->getEntityId(),
            'item_id' => $itemId,
            'old_qty' => $oldQty,
            'new_qty' => $newQty,
        ]);

        return $order;
    }

    /**
     * Override price for an existing order item.
     *
     * Updates both price and base_price, recalculates row totals and order totals.
     *
     * @param OrderInterface $order
     * @param int $itemId
     * @param float $newPrice
     * @param float|null $newBasePrice If null, uses $newPrice
     * @return OrderInterface
     * @throws LocalizedException
     * @throws \InvalidArgumentException
     */
    public function updateItemPrice(
        OrderInterface $order,
        int $itemId,
        float $newPrice,
        ?float $newBasePrice = null
    ): OrderInterface {
        if ($newPrice < 0) {
            throw new \InvalidArgumentException(
                (string) __('Price cannot be negative.')
            );
        }

        $item = $this->findOrderItem($order, $itemId);
        $newBasePrice = $newBasePrice ?? $newPrice;

        $item->setPrice($newPrice);
        $item->setBasePrice($newBasePrice);
        $item->setOriginalPrice($newPrice);
        $item->setBaseOriginalPrice($newBasePrice);

        $this->recalculateItemRowTotals($item);
        $this->orderItemRepository->save($item);

        // Recalculate order totals (tax may change with price)
        $order = $this->totalRecalculator->recalculate($order, true, false);
        $this->orderRepository->save($order);
        $this->gridSynchronizer->synchronize($order);

        $this->logger->info(__('Order item price updated.'), [
            'order_id' => $order->getEntityId(),
            'item_id' => $itemId,
            'new_price' => $newPrice,
        ]);

        return $order;
    }

    /**
     * Add a new item to the order by SKU.
     *
     * Loads product data, validates stock, creates order item,
     * adjusts reservations, and recalculates totals.
     *
     * @param OrderInterface $order
     * @param string $sku
     * @param float $qty
     * @param float|null $priceOverride Optional custom price; uses product price if null
     * @return OrderInterface
     * @throws LocalizedException
     * @throws NoSuchEntityException
     */
    public function addItem(
        OrderInterface $order,
        string $sku,
        float $qty,
        ?float $priceOverride = null
    ): OrderInterface {
        if ($qty <= 0) {
            throw new \InvalidArgumentException(
                (string) __('Quantity must be greater than zero.')
            );
        }

        // Validate stock availability
        $this->validateStock($order, [$sku => $qty]);

        // Load product
        $product = $this->productRepository->get($sku);

        $price = $priceOverride ?? (float) $product->getPrice();

        /** @var OrderItemInterface $orderItem */
        $orderItem = $this->orderItemFactory->create();
        $orderItem->setOrderId($order->getEntityId());
        $orderItem->setStoreId($order->getStoreId());
        $orderItem->setProductId($product->getId());
        $orderItem->setSku($sku);
        $orderItem->setName($product->getName());
        $orderItem->setProductType($product->getTypeId());
        $orderItem->setQtyOrdered($qty);
        $orderItem->setPrice($price);
        $orderItem->setBasePrice($price);
        $orderItem->setOriginalPrice($price);
        $orderItem->setBaseOriginalPrice($price);
        $orderItem->setWeight((float) $product->getWeight());
        $orderItem->setIsVirtual($product->getTypeId() === 'virtual');

        $this->recalculateItemRowTotals($orderItem);
        $this->orderItemRepository->save($orderItem);

        // Adjust MSI reservations (qty is positive = deduct from salable)
        $this->reservationManager->adjustReservations($order, [$sku => $qty]);

        // Reload order to include new item, then recalculate
        $order = $this->orderRepository->get($order->getEntityId());
        $order = $this->totalRecalculator->recalculate($order, true, true);
        $this->orderRepository->save($order);
        $this->gridSynchronizer->synchronize($order);

        $this->logger->info(__('New item added to order.'), [
            'order_id' => $order->getEntityId(),
            'sku' => $sku,
            'qty' => $qty,
            'price' => $price,
        ]);

        return $order;
    }

    /**
     * Remove an item from the order.
     *
     * Marks item as deleted (qty 0), creates compensating reservations,
     * and recalculates totals.
     *
     * @param OrderInterface $order
     * @param int $itemId
     * @return OrderInterface
     * @throws LocalizedException
     */
    public function removeItem(OrderInterface $order, int $itemId): OrderInterface
    {
        $item = $this->findOrderItem($order, $itemId);
        $sku = $item->getSku();
        $oldQty = (float) $item->getQtyOrdered();

        // Mark item as deleted with zero qty
        $item->setQtyOrdered(0);
        $item->setQtyCanceled($oldQty);
        $item->setRowTotal(0);
        $item->setBaseRowTotal(0);
        $item->setRowTotalInclTax(0);
        $item->setBaseRowTotalInclTax(0);
        $item->setTaxAmount(0);
        $item->setBaseTaxAmount(0);
        $item->setDiscountAmount(0);
        $item->setBaseDiscountAmount(0);
        $this->orderItemRepository->save($item);

        // Return stock to salable (negative delta = decrease)
        $this->reservationManager->adjustReservations($order, [$sku => -$oldQty]);

        // Recalculate order totals
        $order = $this->totalRecalculator->recalculate($order, true, true);
        $this->orderRepository->save($order);
        $this->gridSynchronizer->synchronize($order);

        $this->logger->info(__('Order item removed.'), [
            'order_id' => $order->getEntityId(),
            'item_id' => $itemId,
            'sku' => $sku,
            'qty_removed' => $oldQty,
        ]);

        return $order;
    }

    /**
     * Find an order item by ID within the order.
     *
     * @param OrderInterface $order
     * @param int $itemId
     * @return OrderItemInterface
     * @throws \InvalidArgumentException
     */
    private function findOrderItem(OrderInterface $order, int $itemId): OrderItemInterface
    {
        foreach ($order->getItems() as $item) {
            if ((int) $item->getItemId() === $itemId) {
                return $item;
            }
        }

        throw new \InvalidArgumentException(
            (string) __('Order item #%1 not found in order #%2.', $itemId, $order->getIncrementId())
        );
    }

    /**
     * Recalculate row totals for an item based on price and qty.
     *
     * @param OrderItemInterface $item
     * @return void
     */
    private function recalculateItemRowTotals(OrderItemInterface $item): void
    {
        $qty = (float) $item->getQtyOrdered();
        $price = (float) $item->getPrice();
        $basePrice = (float) $item->getBasePrice();

        $rowTotal = round($price * $qty, 4);
        $baseRowTotal = round($basePrice * $qty, 4);

        $item->setRowTotal($rowTotal);
        $item->setBaseRowTotal($baseRowTotal);

        $taxAmount = (float) $item->getTaxAmount();
        $baseTaxAmount = (float) $item->getBaseTaxAmount();

        $item->setRowTotalInclTax(round($rowTotal + $taxAmount, 4));
        $item->setBaseRowTotalInclTax(round($baseRowTotal + $baseTaxAmount, 4));
    }

    /**
     * Validate stock availability for qty changes.
     *
     * @param OrderInterface $order
     * @param array<string, float> $qtyChanges
     * @return void
     * @throws LocalizedException
     */
    private function validateStock(OrderInterface $order, array $qtyChanges): void
    {
        $errors = $this->stockValidator->validate($order, $qtyChanges);

        if (!empty($errors)) {
            $errorMessages = implode('; ', $errors);
            throw new LocalizedException(
                __('Stock validation failed: %1', $errorMessages)
            );
        }
    }
}
