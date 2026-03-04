<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Block\Adminhtml\Order\Edit;

use Magento\Backend\Block\Widget\Tabs as WidgetTabs;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\Json\EncoderInterface;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Registry;

/**
 * Tab navigation block for order edit sections.
 */
class Tabs extends WidgetTabs
{
    /**
     * @var Registry
     */
    private Registry $coreRegistry;

    /**
     * @param Context $context
     * @param EncoderInterface $jsonEncoder
     * @param Session $authSession
     * @param Registry $registry
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        EncoderInterface $jsonEncoder,
        Session $authSession,
        Registry $registry,
        array $data = []
    ) {
        $this->coreRegistry = $registry;
        parent::__construct($context, $jsonEncoder, $authSession, $data);
    }

    /**
     * @inheritDoc
     */
    protected function _construct(): void
    {
        parent::_construct();
        $this->setId('turksab_ordereditor_edit_tabs');
        $this->setDestElementId('edit_form');
        $this->setTitle(__('Order Edit'));
    }

    /**
     * @inheritDoc
     */
    protected function _beforeToHtml(): self
    {
        $this->addTab(
            'address',
            [
                'label' => __('Addresses'),
                'title' => __('Addresses'),
                'content' => $this->getChildHtml('address_tab'),
                'active' => true,
            ]
        );

        $this->addTab(
            'items',
            [
                'label' => __('Items'),
                'title' => __('Items'),
                'content' => $this->getChildHtml('items_tab'),
            ]
        );

        $this->addTab(
            'shipping',
            [
                'label' => __('Shipping'),
                'title' => __('Shipping'),
                'content' => $this->getChildHtml('shipping_tab'),
            ]
        );

        $this->addTab(
            'payment',
            [
                'label' => __('Payment'),
                'title' => __('Payment'),
                'content' => $this->getChildHtml('payment_tab'),
            ]
        );

        $this->addTab(
            'customer_info',
            [
                'label' => __('Customer Info'),
                'title' => __('Customer Info'),
                'content' => $this->getChildHtml('customer_info_tab'),
            ]
        );

        $this->addTab(
            'coupon',
            [
                'label' => __('Coupon'),
                'title' => __('Coupon'),
                'content' => $this->getChildHtml('coupon_tab'),
            ]
        );

        return parent::_beforeToHtml();
    }
}
