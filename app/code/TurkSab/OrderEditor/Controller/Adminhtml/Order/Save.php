<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;
use TurkSab\OrderEditor\Api\OrderEditorInterface;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;

/**
 * Admin controller for processing and saving order edits.
 */
class Save extends Action
{
    public const ADMIN_RESOURCE = 'TurkSab_OrderEditor::order_edit';

    /**
     * @param Context $context
     * @param OrderEditorInterface $orderEditor
     * @param OrderRepositoryInterface $orderRepository
     * @param ModuleConfig $moduleConfig
     */
    public function __construct(
        Context $context,
        private readonly OrderEditorInterface $orderEditor,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly ModuleConfig $moduleConfig
    ) {
        parent::__construct($context);
    }

    /**
     * Process form data and delegate to OrderEditor service.
     *
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $orderId = (int) $this->getRequest()->getParam('order_id');
        $resultRedirect = $this->resultRedirectFactory->create();

        if (!$orderId) {
            $this->messageManager->addErrorMessage(__('Order ID is required.'));
            return $resultRedirect->setPath('sales/order/index');
        }

        if (!$this->moduleConfig->isEnabled()) {
            $this->messageManager->addErrorMessage(__('Order Editor module is disabled.'));
            return $resultRedirect->setPath('sales/order/view', ['order_id' => $orderId]);
        }

        try {
            $order = $this->orderRepository->get($orderId);
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(__('Order with ID "%1" does not exist.', $orderId));
            return $resultRedirect->setPath('sales/order/index');
        }

        if (!$this->moduleConfig->isStatusAllowed($order->getStatus())) {
            $this->messageManager->addErrorMessage(
                __('Order with status "%1" cannot be edited.', $order->getStatus())
            );
            return $resultRedirect->setPath('sales/order/view', ['order_id' => $orderId]);
        }

        try {
            $this->processEditSections($orderId);
            $this->messageManager->addSuccessMessage(__('Order #%1 has been updated.', $order->getIncrementId()));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $resultRedirect->setPath('turksab_ordereditor/order/edit', ['order_id' => $orderId]);
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(__('An error occurred while saving the order.'));
            return $resultRedirect->setPath('turksab_ordereditor/order/edit', ['order_id' => $orderId]);
        }

        return $resultRedirect->setPath('sales/order/view', ['order_id' => $orderId]);
    }

    /**
     * Process each edit section from form data.
     *
     * @param int $orderId
     * @return void
     * @throws LocalizedException
     */
    private function processEditSections(int $orderId): void
    {
        $request = $this->getRequest();

        $addressData = $request->getParam('address');
        if (!empty($addressData) && is_array($addressData)) {
            foreach ($addressData as $addressType => $data) {
                if (is_array($data)) {
                    $this->orderEditor->editAddress($orderId, (string) $addressType, $data);
                }
            }
        }

        $itemsData = $request->getParam('items');
        if (!empty($itemsData) && is_array($itemsData)) {
            $this->orderEditor->editItems($orderId, $itemsData);
        }

        $shippingMethod = $request->getParam('shipping_method');
        $shippingData = $request->getParam('shipping_data');
        if (!empty($shippingMethod)) {
            $this->orderEditor->editShipping(
                $orderId,
                (string) $shippingMethod,
                is_array($shippingData) ? $shippingData : []
            );
        }

        $paymentData = $request->getParam('payment');
        if (!empty($paymentData) && is_array($paymentData)) {
            $this->orderEditor->editPayment($orderId, $paymentData);
        }

        $customerData = $request->getParam('customer_info');
        if (!empty($customerData) && is_array($customerData)) {
            $this->orderEditor->editCustomerInfo($orderId, $customerData);
        }

        $couponCode = $request->getParam('coupon_code');
        if ($couponCode !== null && $couponCode !== '') {
            $this->orderEditor->editCoupon($orderId, (string) $couponCode);
        }
    }
}
