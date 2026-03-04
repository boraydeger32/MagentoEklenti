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
 * Admin controller for displaying the order edit form.
 */
class Edit extends Action
{
    public const ADMIN_RESOURCE = 'TurkSab_OrderEditor::order_edit';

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
     * Load order and render the edit form.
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

        if (!$this->moduleConfig->isStatusAllowed($order->getStatus())) {
            $this->messageManager->addErrorMessage(
                __('Order with status "%1" cannot be edited.', $order->getStatus())
            );
            return $this->resultRedirectFactory->create()->setPath('sales/order/view', ['order_id' => $orderId]);
        }

        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Magento_Sales::sales_order');
        $resultPage->getConfig()->getTitle()->prepend(
            __('Edit Order #%1', $order->getIncrementId())
        );

        return $resultPage;
    }
}
