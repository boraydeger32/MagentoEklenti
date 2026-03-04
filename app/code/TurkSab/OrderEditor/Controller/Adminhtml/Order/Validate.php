<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;

/**
 * Admin controller for AJAX validation of order edit data before save.
 */
class Validate extends Action
{
    public const ADMIN_RESOURCE = 'TurkSab_OrderEditor::order_edit';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param OrderRepositoryInterface $orderRepository
     * @param ModuleConfig $moduleConfig
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly ModuleConfig $moduleConfig
    ) {
        parent::__construct($context);
    }

    /**
     * Validate order edit data and return JSON validation results.
     *
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $resultJson = $this->resultJsonFactory->create();
        $orderId = (int) $this->getRequest()->getParam('order_id');

        if (!$orderId) {
            return $resultJson->setData([
                'valid' => false,
                'errors' => [__('Order ID is required.')->render()]
            ]);
        }

        if (!$this->moduleConfig->isEnabled()) {
            return $resultJson->setData([
                'valid' => false,
                'errors' => [__('Order Editor module is disabled.')->render()]
            ]);
        }

        try {
            $order = $this->orderRepository->get($orderId);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'valid' => false,
                'errors' => [__('Order with ID "%1" does not exist.', $orderId)->render()]
            ]);
        }

        if (!$this->moduleConfig->isStatusAllowed($order->getStatus())) {
            return $resultJson->setData([
                'valid' => false,
                'errors' => [__('Order with status "%1" cannot be edited.', $order->getStatus())->render()]
            ]);
        }

        $errors = $this->validateEditData($order);

        return $resultJson->setData([
            'valid' => empty($errors),
            'errors' => $errors
        ]);
    }

    /**
     * Validate edit data from request against order constraints.
     *
     * @param \Magento\Sales\Api\Data\OrderInterface $order
     * @return string[]
     */
    private function validateEditData(\Magento\Sales\Api\Data\OrderInterface $order): array
    {
        $errors = [];
        $request = $this->getRequest();

        $itemsData = $request->getParam('items');
        if (!empty($itemsData) && is_array($itemsData)) {
            foreach ($itemsData as $itemId => $itemData) {
                if (isset($itemData['qty'])) {
                    $qty = (float) $itemData['qty'];
                    if ($qty < 0) {
                        $errors[] = __('Quantity for item #%1 cannot be negative.', $itemId)->render();
                    }

                    foreach ($order->getItems() as $orderItem) {
                        if ((int) $orderItem->getItemId() === (int) $itemId) {
                            $qtyShipped = (float) $orderItem->getQtyShipped();
                            if ($qty < $qtyShipped && $qtyShipped > 0) {
                                $errors[] = __(
                                    'Quantity for item #%1 cannot be less than shipped quantity (%2).',
                                    $itemId,
                                    $qtyShipped
                                )->render();
                            }
                            break;
                        }
                    }
                }

                if (isset($itemData['price']) && (float) $itemData['price'] < 0) {
                    $errors[] = __('Price for item #%1 cannot be negative.', $itemId)->render();
                }
            }
        }

        return $errors;
    }
}
