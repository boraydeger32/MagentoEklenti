<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Block\Adminhtml\Order\Edit\Tab;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\Registry;
use Magento\Sales\Api\Data\OrderInterface;

/**
 * Shipping editing tab block for order editor.
 */
class Shipping extends Template
{
    /**
     * @var string
     */
    protected $_template = 'TurkSab_OrderEditor::order/edit/tab/shipping.phtml';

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
     * Get current shipping method.
     *
     * @return string|null
     */
    public function getShippingMethod(): ?string
    {
        return $this->getOrder()->getShippingMethod();
    }

    /**
     * Get current shipping description.
     *
     * @return string|null
     */
    public function getShippingDescription(): ?string
    {
        return $this->getOrder()->getShippingDescription();
    }

    /**
     * Get shipping amount.
     *
     * @return float
     */
    public function getShippingAmount(): float
    {
        return (float) $this->getOrder()->getShippingAmount();
    }

    /**
     * Get save shipping URL.
     *
     * @return string
     */
    public function getSaveUrl(): string
    {
        return $this->getUrl('ordereditor/order/saveShipping', [
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }

    /**
     * Get formatted price.
     *
     * @param float $price
     * @return string
     */
    public function formatPrice(float $price): string
    {
        return $this->getOrder()->formatPrice($price);
    }
}
