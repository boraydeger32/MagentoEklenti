<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Block\Adminhtml\Order\Edit;

use Magento\Backend\Block\Widget\Form\Container;
use Magento\Framework\Registry;
use Magento\Backend\Block\Widget\Context;

/**
 * Main edit form container block for order editing.
 */
class Form extends Container
{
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
     * @inheritDoc
     */
    protected function _construct(): void
    {
        parent::_construct();

        $this->_objectId = 'order_id';
        $this->_blockGroup = 'TurkSab_OrderEditor';
        $this->_controller = 'adminhtml_order';
        $this->_mode = 'edit';

        $this->buttonList->update('save', 'label', __('Save Changes'));
        $this->buttonList->update('save', 'class', 'save primary');

        $this->buttonList->remove('delete');
        $this->buttonList->remove('reset');

        $this->buttonList->add(
            'preview',
            [
                'label' => __('Preview Changes'),
                'class' => 'scalable preview',
                'onclick' => 'setLocation(\'' . $this->getPreviewUrl() . '\')',
            ],
            -1,
            10
        );

        $this->buttonList->add(
            'back',
            [
                'label' => __('Back to Order'),
                'onclick' => 'setLocation(\'' . $this->getBackUrl() . '\')',
                'class' => 'back',
            ],
            -1,
            0
        );
    }

    /**
     * Get header text for the edit form.
     *
     * @return \Magento\Framework\Phrase
     */
    public function getHeaderText(): \Magento\Framework\Phrase
    {
        $order = $this->coreRegistry->registry('current_order');
        if ($order && $order->getIncrementId()) {
            return __('Edit Order #%1', $order->getIncrementId());
        }
        return __('Edit Order');
    }

    /**
     * Get URL for back button.
     *
     * @return string
     */
    public function getBackUrl(): string
    {
        $order = $this->coreRegistry->registry('current_order');
        if ($order && $order->getId()) {
            return $this->getUrl('sales/order/view', ['order_id' => $order->getId()]);
        }
        return $this->getUrl('sales/order/');
    }

    /**
     * Get URL for preview button.
     *
     * @return string
     */
    public function getPreviewUrl(): string
    {
        $order = $this->coreRegistry->registry('current_order');
        $orderId = $order ? $order->getId() : '';
        return $this->getUrl('turksab_ordereditor/order/preview', ['order_id' => $orderId]);
    }

    /**
     * Get form action URL.
     *
     * @return string
     */
    public function getFormActionUrl(): string
    {
        return $this->getUrl('turksab_ordereditor/order/save');
    }
}
