<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Inventory;

use Magento\Framework\Exception\LocalizedException;
use Magento\InventorySalesApi\Api\GetProductSalableQtyInterface;
use Magento\InventorySalesApi\Api\IsProductSalableInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pre-edit stock availability validator.
 *
 * Validates that requested quantity changes are feasible before allowing
 * order edits, respecting backorder configuration and MSI salable quantities.
 */
class StockValidator
{
    /**
     * @param GetProductSalableQtyInterface $getProductSalableQty
     * @param IsProductSalableInterface $isProductSalable
     * @param StockResolverInterface $stockResolver
     * @param StockConfigurationInterface $stockConfiguration
     * @param StoreManagerInterface $storeManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly GetProductSalableQtyInterface $getProductSalableQty,
        private readonly IsProductSalableInterface $isProductSalable,
        private readonly StockResolverInterface $stockResolver,
        private readonly StockConfigurationInterface $stockConfiguration,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Validate stock availability for quantity changes.
     *
     * Only validates increases (additional stock needed). Decreases always pass
     * since they return stock to salable pool.
     *
     * @param OrderInterface $order
     * @param array<string, float> $qtyChanges SKU => qty delta (positive = increase)
     * @return array<string, string> Validation errors keyed by SKU (empty = all valid)
     */
    public function validate(OrderInterface $order, array $qtyChanges): array
    {
        $errors = [];

        if (empty($qtyChanges)) {
            return $errors;
        }

        try {
            $stockId = $this->getStockIdForOrder($order);
        } catch (\Exception $e) {
            $this->logger->error(
                __('Failed to resolve stock for order #%1: %2', $order->getIncrementId(), $e->getMessage())
            );
            return ['_general' => (string)__('Unable to validate stock availability.')];
        }

        foreach ($qtyChanges as $sku => $qtyDelta) {
            // Only validate qty increases (need additional stock)
            if ($qtyDelta <= 0.0001) {
                continue;
            }

            try {
                $validationError = $this->validateSku($sku, $qtyDelta, $stockId);
                if ($validationError !== null) {
                    $errors[$sku] = $validationError;
                }
            } catch (\Exception $e) {
                $this->logger->warning(
                    __('Stock validation failed for SKU %1: %2', $sku, $e->getMessage())
                );
                $errors[$sku] = (string)__('Unable to verify stock for SKU "%1".', $sku);
            }
        }

        return $errors;
    }

    /**
     * Validate a single SKU for the requested quantity increase.
     *
     * @param string $sku
     * @param float $qtyNeeded Additional quantity needed
     * @param int $stockId
     * @return string|null Error message or null if valid
     */
    private function validateSku(string $sku, float $qtyNeeded, int $stockId): ?string
    {
        // Check if product is salable at all
        if (!$this->isProductSalable->execute($sku, $stockId)) {
            return (string)__('SKU "%1" is not available for sale.', $sku);
        }

        // If backorders are allowed globally, skip qty check
        if ($this->isBackorderAllowed()) {
            return null;
        }

        $salableQty = $this->getProductSalableQty->execute($sku, $stockId);

        if ($salableQty < $qtyNeeded) {
            return (string)__(
                'Insufficient stock for SKU "%1". Requested: %2, Available: %3.',
                $sku,
                $qtyNeeded,
                $salableQty
            );
        }

        return null;
    }

    /**
     * Check if backorders are allowed globally.
     *
     * @return bool
     */
    private function isBackorderAllowed(): bool
    {
        return (int)$this->stockConfiguration->getBackorders() > 0;
    }

    /**
     * Resolve MSI stock ID for the order's website sales channel.
     *
     * @param OrderInterface $order
     * @return int
     * @throws LocalizedException
     */
    private function getStockIdForOrder(OrderInterface $order): int
    {
        $websiteCode = $this->storeManager->getWebsite(
            $this->storeManager->getStore($order->getStoreId())->getWebsiteId()
        )->getCode();

        $stock = $this->stockResolver->execute(
            SalesChannelInterface::TYPE_WEBSITE,
            $websiteCode
        );

        return (int)$stock->getStockId();
    }

    /**
     * Check if a single SKU has sufficient stock for the requested quantity.
     *
     * @param string $sku
     * @param float $qtyNeeded
     * @param OrderInterface $order
     * @return bool
     */
    public function isAvailable(string $sku, float $qtyNeeded, OrderInterface $order): bool
    {
        try {
            $stockId = $this->getStockIdForOrder($order);
            return $this->validateSku($sku, $qtyNeeded, $stockId) === null;
        } catch (\Exception $e) {
            $this->logger->warning(
                __('Stock availability check failed for SKU %1: %2', $sku, $e->getMessage())
            );
            return false;
        }
    }
}
