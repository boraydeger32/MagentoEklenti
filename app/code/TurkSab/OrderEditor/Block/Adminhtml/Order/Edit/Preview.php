<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Block\Adminhtml\Order\Edit;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\Registry;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Sales\Api\Data\OrderInterface;

/**
 * Preview block for displaying changes before committing.
 */
class Preview extends Template
{
    /**
     * @var string
     */
    protected $_template = 'TurkSab_OrderEditor::order/edit/preview.phtml';

    /**
     * @var Registry
     */
    private Registry $coreRegistry;

    /**
     * @var PriceCurrencyInterface
     */
    private PriceCurrencyInterface $priceCurrency;

    /**
     * @param Context $context
     * @param Registry $registry
     * @param PriceCurrencyInterface $priceCurrency
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        PriceCurrencyInterface $priceCurrency,
        array $data = []
    ) {
        $this->coreRegistry = $registry;
        $this->priceCurrency = $priceCurrency;
        parent::__construct($context, $data);
    }

    /**
     * Get current order.
     *
     * @return OrderInterface
     */
    public function getOrder(): OrderInterface
    {
        return $this->coreRegistry->registry('current_order');
    }

    /**
     * Get changes data from request or registry.
     *
     * @return array<string, mixed>
     */
    public function getChanges(): array
    {
        $changes = $this->coreRegistry->registry('order_edit_changes');
        return is_array($changes) ? $changes : [];
    }

    /**
     * Check if there are changes to preview.
     *
     * @return bool
     */
    public function hasChanges(): bool
    {
        return !empty($this->getChanges());
    }

    /**
     * Get old totals from current order.
     *
     * @return array<string, float>
     */
    public function getOldTotals(): array
    {
        $order = $this->getOrder();
        return [
            'subtotal' => (float)$order->getSubtotal(),
            'shipping_amount' => (float)$order->getShippingAmount(),
            'discount_amount' => (float)$order->getDiscountAmount(),
            'tax_amount' => (float)$order->getTaxAmount(),
            'grand_total' => (float)$order->getGrandTotal(),
        ];
    }

    /**
     * Get new totals after changes applied.
     *
     * @return array<string, float>
     */
    public function getNewTotals(): array
    {
        $changes = $this->getChanges();
        return $changes['new_totals'] ?? $this->getOldTotals();
    }

    /**
     * Format price value.
     *
     * @param float $amount
     * @return string
     */
    public function formatPrice(float $amount): string
    {
        return $this->priceCurrency->format($amount, true, 2);
    }

    /**
     * Get confirm URL.
     *
     * @return string
     */
    public function getConfirmUrl(): string
    {
        return $this->getUrl('ordereditor/order/save', [
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }

    /**
     * Get cancel URL (back to edit).
     *
     * @return string
     */
    public function getCancelUrl(): string
    {
        return $this->getUrl('ordereditor/order/edit', [
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }

    /**
     * Get back to order URL.
     *
     * @return string
     */
    public function getBackUrl(): string
    {
        return $this->getUrl('sales/order/view', [
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }
}
