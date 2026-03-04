<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Block\Adminhtml\Order\Edit\Tab;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\Registry;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderAddressInterface;

/**
 * Address editing tab block for order editor.
 */
class Address extends Template
{
    /**
     * @var string
     */
    protected $_template = 'TurkSab_OrderEditor::order/edit/tab/address.phtml';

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
     * Get billing address.
     *
     * @return OrderAddressInterface|null
     */
    public function getBillingAddress(): ?OrderAddressInterface
    {
        return $this->getOrder()->getBillingAddress();
    }

    /**
     * Get shipping address.
     *
     * @return OrderAddressInterface|null
     */
    public function getShippingAddress(): ?OrderAddressInterface
    {
        return $this->getOrder()->getShippingAddress();
    }

    /**
     * Get save address URL.
     *
     * @return string
     */
    public function getSaveUrl(): string
    {
        return $this->getUrl('ordereditor/order/saveAddress', [
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }
}
