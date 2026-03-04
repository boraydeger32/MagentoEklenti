<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\OrderRepositoryInterface;
use TurkSab\OrderEditor\Api\EditHistoryRepositoryInterface;
use TurkSab\OrderEditor\Api\OrderEditorInterface;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;

/**
 * Admin controller for rolling back an order to a previous edit snapshot.
 */
class Rollback extends Action
{
    public const ADMIN_RESOURCE = 'TurkSab_OrderEditor::rollback';

    /**
     * @param Context $context
     * @param OrderRepositoryInterface $orderRepository
     * @param EditHistoryRepositoryInterface $editHistoryRepository
     * @param OrderEditorInterface $orderEditor
     * @param ModuleConfig $moduleConfig
     */
    public function __construct(
        Context $context,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly EditHistoryRepositoryInterface $editHistoryRepository,
        private readonly OrderEditorInterface $orderEditor,
        private readonly ModuleConfig $moduleConfig
    ) {
        parent::__construct($context);
    }

    /**
     * Process rollback request by restoring order from edit history snapshot.
     *
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        $orderId = (int) $this->getRequest()->getParam('order_id');
        $historyId = (int) $this->getRequest()->getParam('history_id');

        if (!$orderId || !$historyId) {
            $this->messageManager->addErrorMessage(__('Order ID and History ID are required.'));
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
            $editHistory = $this->editHistoryRepository->getById($historyId);

            if ((int) $editHistory->getOrderId() !== $orderId) {
                throw new LocalizedException(
                    __('History entry does not belong to order #%1.', $orderId)
                );
            }

            $beforeSnapshot = $editHistory->getBeforeSnapshot();
            if (empty($beforeSnapshot)) {
                throw new LocalizedException(__('No snapshot data available for rollback.'));
            }

            $snapshotData = json_decode($beforeSnapshot, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($snapshotData)) {
                throw new LocalizedException(__('Invalid snapshot data.'));
            }

            $this->applySnapshot($order, $snapshotData);
            $this->orderRepository->save($order);

            $this->messageManager->addSuccessMessage(
                __('Order #%1 has been rolled back successfully.', $order->getIncrementId())
            );
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage(__('Edit history entry not found.'));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(__('An error occurred during rollback.'));
        }

        return $resultRedirect->setPath('sales/order/view', ['order_id' => $orderId]);
    }

    /**
     * Apply snapshot data to restore order state.
     *
     * @param \Magento\Sales\Api\Data\OrderInterface $order
     * @param array<string, mixed> $snapshotData
     * @return void
     */
    private function applySnapshot(\Magento\Sales\Api\Data\OrderInterface $order, array $snapshotData): void
    {
        $allowedFields = [
            'subtotal', 'base_subtotal', 'grand_total', 'base_grand_total',
            'shipping_amount', 'base_shipping_amount', 'discount_amount', 'base_discount_amount',
            'tax_amount', 'base_tax_amount', 'shipping_description', 'shipping_method',
            'coupon_code', 'customer_email', 'customer_firstname', 'customer_lastname'
        ];

        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $snapshotData)) {
                $order->setData($field, $snapshotData[$field]);
            }
        }
    }
}
