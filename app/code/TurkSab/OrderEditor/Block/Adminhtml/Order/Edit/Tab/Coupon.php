<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Block\Adminhtml\Order\Edit\Tab;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\Registry;
use Magento\Sales\Api\Data\OrderInterface;

/**
 * Coupon editing tab block for order editor.
 */
class Coupon extends Template
{
    /**
     * @var string
     */
    protected $_template = 'TurkSab_OrderEditor::order/edit/tab/coupon.phtml';

    /**
     * @var Registry
     */
    private Registry $coreRegistry;

    /**
     * @param Context $context
     * @param Registry $registry
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        array $data = []
    ) {
        $this->coreRegistry = $registry;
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
     * Get current coupon code.
     *
     * @return string
     */
    public function getCouponCode(): string
    {
        return (string) $this->getOrder()->getCouponCode();
    }

    /**
     * Check if order has a coupon applied.
     *
     * @return bool
     */
    public function hasCoupon(): bool
    {
        return !empty($this->getOrder()->getCouponCode());
    }

    /**
     * Get discount amount.
     *
     * @return float
     */
    public function getDiscountAmount(): float
    {
        return (float) $this->getOrder()->getDiscountAmount();
    }

    /**
     * Get formatted discount amount.
     *
     * @return string
     */
    public function getFormattedDiscountAmount(): string
    {
        return $this->getOrder()->formatPrice(abs($this->getDiscountAmount()));
    }

    /**
     * Get discount description.
     *
     * @return string
     */
    public function getDiscountDescription(): string
    {
        return (string) $this->getOrder()->getDiscountDescription();
    }

    /**
     * Get save coupon URL.
     *
     * @return string
     */
    public function getSaveUrl(): string
    {
        return $this->getUrl('ordereditor/order/saveCoupon', [
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }

    /**
     * Get remove coupon URL.
     *
     * @return string
     */
    public function getRemoveCouponUrl(): string
    {
        return $this->getUrl('ordereditor/order/removeCoupon', [
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }
}
