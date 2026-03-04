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
 * Admin controller for previewing order edit impact on totals.
 */
class Preview extends Action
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
     * Preview changes and return JSON with old/new totals comparison.
     *
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $resultJson = $this->resultJsonFactory->create();
        $orderId = (int) $this->getRequest()->getParam('order_id');

        if (!$orderId) {
            return $resultJson->setData([
                'success' => false,
                'message' => __('Order ID is required.')->render()
            ]);
        }

        if (!$this->moduleConfig->isEnabled()) {
            return $resultJson->setData([
                'success' => false,
                'message' => __('Order Editor module is disabled.')->render()
            ]);
        }

        try {
            $order = $this->orderRepository->get($orderId);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => __('Order with ID "%1" does not exist.', $orderId)->render()
            ]);
        }

        if (!$this->moduleConfig->isStatusAllowed($order->getStatus())) {
            return $resultJson->setData([
                'success' => false,
                'message' => __('Order with status "%1" cannot be edited.', $order->getStatus())->render()
            ]);
        }

        try {
            $oldTotals = $this->extractCurrentTotals($order);
            $newTotals = $this->calculateNewTotals($order);

            return $resultJson->setData([
                'success' => true,
                'old_totals' => $oldTotals,
                'new_totals' => $newTotals
            ]);
        } catch (LocalizedException $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => $e->getMessage()
            ]);
        } catch (\Exception $e) {
            return $resultJson->setData([
                'success' => false,
                'message' => __('An error occurred while generating preview.')->render()
            ]);
        }
    }

    /**
     * Extract current order totals.
     *
     * @param \Magento\Sales\Api\Data\OrderInterface $order
     * @return array<string, float|string|null>
     */
    private function extractCurrentTotals(\Magento\Sales\Api\Data\OrderInterface $order): array
    {
        return [
            'subtotal' => (float) $order->getSubtotal(),
            'base_subtotal' => (float) $order->getBaseSubtotal(),
            'shipping_amount' => (float) $order->getShippingAmount(),
            'base_shipping_amount' => (float) $order->getBaseShippingAmount(),
            'discount_amount' => (float) $order->getDiscountAmount(),
            'base_discount_amount' => (float) $order->getBaseDiscountAmount(),
            'tax_amount' => (float) $order->getTaxAmount(),
            'base_tax_amount' => (float) $order->getBaseTaxAmount(),
            'grand_total' => (float) $order->getGrandTotal(),
            'base_grand_total' => (float) $order->getBaseGrandTotal(),
            'order_currency_code' => $order->getOrderCurrencyCode()
        ];
    }

    /**
     * Calculate new totals based on submitted edit data.
     *
     * @param \Magento\Sales\Api\Data\OrderInterface $order
     * @return array<string, float|string|null>
     */
    private function calculateNewTotals(\Magento\Sales\Api\Data\OrderInterface $order): array
    {
        $newTotals = $this->extractCurrentTotals($order);
        $request = $this->getRequest();

        $itemsData = $request->getParam('items');
        if (!empty($itemsData) && is_array($itemsData)) {
            $newSubtotal = 0.0;
            foreach ($order->getItems() as $orderItem) {
                $itemId = (string) $orderItem->getItemId();
                if (isset($itemsData[$itemId])) {
                    $qty = isset($itemsData[$itemId]['qty'])
                        ? (float) $itemsData[$itemId]['qty']
                        : (float) $orderItem->getQtyOrdered();
                    $price = isset($itemsData[$itemId]['price'])
                        ? (float) $itemsData[$itemId]['price']
                        : (float) $orderItem->getPrice();
                    $newSubtotal += $qty * $price;
                } else {
                    $newSubtotal += (float) $orderItem->getRowTotal();
                }
            }
            $newTotals['subtotal'] = $newSubtotal;
            $newTotals['base_subtotal'] = $newSubtotal;
            $newTotals['grand_total'] = $newSubtotal
                + $newTotals['shipping_amount']
                + $newTotals['discount_amount']
                + $newTotals['tax_amount'];
            $newTotals['base_grand_total'] = $newTotals['grand_total'];
        }

        return $newTotals;
    }
}
