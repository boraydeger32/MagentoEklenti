<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Block\Adminhtml\Order\Edit\Tab;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\Registry;
use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Sales\Api\Data\OrderInterface;

/**
 * Payment editing tab block for order editor.
 */
class Payment extends Template
{
    /**
     * @var string
     */
    protected $_template = 'TurkSab_OrderEditor::order/edit/tab/payment.phtml';

    /**
     * @var Registry
     */
    private Registry $coreRegistry;

    /**
     * @var PaymentHelper
     */
    private PaymentHelper $paymentHelper;

    /**
     * @param Context $context
     * @param Registry $registry
     * @param PaymentHelper $paymentHelper
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        PaymentHelper $paymentHelper,
        array $data = []
    ) {
        $this->coreRegistry = $registry;
        $this->paymentHelper = $paymentHelper;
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
     * Get current payment method code.
     *
     * @return string
     */
    public function getCurrentPaymentMethod(): string
    {
        $payment = $this->getOrder()->getPayment();
        return $payment ? (string) $payment->getMethod() : '';
    }

    /**
     * Get current payment method title.
     *
     * @return string
     */
    public function getCurrentPaymentMethodTitle(): string
    {
        $payment = $this->getOrder()->getPayment();
        if ($payment && $payment->getMethodInstance()) {
            return (string) $payment->getMethodInstance()->getTitle();
        }
        return '';
    }

    /**
     * Get available payment methods.
     *
     * @return array<string, string>
     */
    public function getAvailablePaymentMethods(): array
    {
        $methods = [];
        foreach ($this->paymentHelper->getPaymentMethods() as $code => $data) {
            if (isset($data['active']) && $data['active']) {
                $methods[$code] = $data['title'] ?? $code;
            }
        }
        return $methods;
    }

    /**
     * Get save payment URL.
     *
     * @return string
     */
    public function getSaveUrl(): string
    {
        return $this->getUrl('ordereditor/order/savePayment', [
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }
}
