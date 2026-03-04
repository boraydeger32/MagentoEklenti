<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;

/**
 * Admin controller for rendering the edit history page for an order.
 */
class History extends Action
{
    public const ADMIN_RESOURCE = 'TurkSab_OrderEditor::view_history';

    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param OrderRepositoryInterface $orderRepository
     * @param ModuleConfig $moduleConfig
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly ModuleConfig $moduleConfig
    ) {
        parent::__construct($context);
    }

    /**
     * Render the edit history page for an order.
     *
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $orderId = (int) $this->getRequest()->getParam('order_id');

        if (!$orderId) {
            $this->messageManager->addErrorMessage(__('Order ID is required.'));
            return $this->resultRedirectFactory->create()->setPath('sales/order/index');
        }

        if (!$this->moduleConfig->isEnabled()) {
            $this->messageManager->addErrorMessage(__('Order Editor module is disabled.'));
            return $this->resultRedirectFactory->create()->setPath('sales/order/view', ['order_id' => $orderId]);
        }

        try {
            $order = $this->orderRepository->get($orderId);
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(__('Order with ID "%1" does not exist.', $orderId));
            return $this->resultRedirectFactory->create()->setPath('sales/order/index');
        }

        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Magento_Sales::sales_order');
        $resultPage->getConfig()->getTitle()->prepend(
            __('Edit History — Order #%1', $order->getIncrementId())
        );

        return $resultPage;
    }
}
