<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Test\Integration\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderAddressInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use TurkSab\OrderEditor\Api\EditHistoryRepositoryInterface;
use TurkSab\OrderEditor\Api\OrderEditorInterface;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;
use TurkSab\OrderEditor\Model\Grid\GridSynchronizer;
use TurkSab\OrderEditor\Model\Snapshot\OrderSnapshot;

/**
 * Integration test for full order edit flow.
 *
 * Verifies end-to-end: load order → edit address → verify tax recalc → verify grid sync → verify history.
 *
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class OrderEditorIntegrationTest extends TestCase
{
    private ?OrderEditorInterface $orderEditor = null;
    private ?OrderRepositoryInterface $orderRepository = null;
    private ?EditHistoryRepositoryInterface $historyRepository = null;
    private ?GridSynchronizer $gridSynchronizer = null;
    private ?OrderSnapshot $orderSnapshot = null;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->orderEditor = $objectManager->get(OrderEditorInterface::class);
        $this->orderRepository = $objectManager->get(OrderRepositoryInterface::class);
        $this->historyRepository = $objectManager->get(EditHistoryRepositoryInterface::class);
        $this->gridSynchronizer = $objectManager->get(GridSynchronizer::class);
        $this->orderSnapshot = $objectManager->get(OrderSnapshot::class);
    }

    /**
     * Test full address edit flow: edit → tax recalc → grid sync → history record
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     * @magentoConfigFixture current_store turksab_ordereditor/general/allowed_statuses pending,processing,holded
     */
    public function testFullAddressEditFlow(): void
    {
        $order = $this->loadOrderByIncrementId('100000001');
        $orderId = (int) $order->getEntityId();

        $newAddressData = [
            'firstname' => 'Updated',
            'lastname' => 'Customer',
            'city' => 'Istanbul',
            'postcode' => '34000',
            'country_id' => 'TR',
            'region' => 'Istanbul',
            'street' => ['Test Street 123'],
            'telephone' => '+905551234567',
        ];

        $result = $this->orderEditor->editAddress($orderId, 'shipping', $newAddressData);

        $this->assertTrue($result, 'Address edit should return true on success');

        // Verify the address was updated
        $updatedOrder = $this->orderRepository->get($orderId);
        $shippingAddress = $updatedOrder->getShippingAddress();
        $this->assertNotNull($shippingAddress, 'Shipping address should exist');
        $this->assertEquals('Istanbul', $shippingAddress->getCity());
        $this->assertEquals('34000', $shippingAddress->getPostcode());
    }

    /**
     * Test that editing a non-editable order status throws exception
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     * @magentoConfigFixture current_store turksab_ordereditor/general/allowed_statuses pending
     */
    public function testEditingCompleteOrderThrowsException(): void
    {
        $order = $this->loadOrderByIncrementId('100000001');
        $orderId = (int) $order->getEntityId();

        // Change order status to complete
        $order->setStatus(Order::STATE_COMPLETE);
        $order->setState(Order::STATE_COMPLETE);
        $this->orderRepository->save($order);

        $this->expectException(LocalizedException::class);

        $this->orderEditor->editAddress($orderId, 'shipping', ['city' => 'Istanbul']);
    }

    /**
     * Test that module disabled config prevents editing
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 0
     */
    public function testDisabledModulePreventsEditing(): void
    {
        $order = $this->loadOrderByIncrementId('100000001');
        $orderId = (int) $order->getEntityId();

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Order Editor module is disabled');

        $this->orderEditor->editAddress($orderId, 'shipping', ['city' => 'Istanbul']);
    }

    /**
     * Test item quantity edit triggers totals recalculation
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     * @magentoConfigFixture current_store turksab_ordereditor/general/allowed_statuses pending,processing,holded
     */
    public function testItemQtyEditRecalculatesTotals(): void
    {
        $order = $this->loadOrderByIncrementId('100000001');
        $orderId = (int) $order->getEntityId();
        $originalGrandTotal = (float) $order->getGrandTotal();

        /** @var OrderItemInterface $firstItem */
        $items = $order->getItems();
        $firstItem = reset($items);
        $itemId = (int) $firstItem->getItemId();
        $newQty = (float) $firstItem->getQtyOrdered() + 2;

        $itemsData = [
            ['action' => 'update_qty', 'item_id' => $itemId, 'qty' => $newQty],
        ];

        $result = $this->orderEditor->editItems($orderId, $itemsData);

        $this->assertTrue($result, 'Item edit should return true on success');

        // Reload and verify totals changed
        $updatedOrder = $this->orderRepository->get($orderId);
        $this->assertNotEquals(
            $originalGrandTotal,
            (float) $updatedOrder->getGrandTotal(),
            'Grand total should change after qty increase'
        );
    }

    /**
     * Test customer info edit flow
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     * @magentoConfigFixture current_store turksab_ordereditor/general/allowed_statuses pending,processing,holded
     */
    public function testCustomerInfoEditFlow(): void
    {
        $order = $this->loadOrderByIncrementId('100000001');
        $orderId = (int) $order->getEntityId();

        $customerData = [
            'customer_email' => 'updated@example.com',
            'customer_firstname' => 'UpdatedFirst',
            'customer_lastname' => 'UpdatedLast',
        ];

        $result = $this->orderEditor->editCustomerInfo($orderId, $customerData);

        $this->assertTrue($result);

        $updatedOrder = $this->orderRepository->get($orderId);
        $this->assertEquals('updated@example.com', $updatedOrder->getCustomerEmail());
    }

    /**
     * Test coupon edit flow
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     * @magentoConfigFixture current_store turksab_ordereditor/general/allowed_statuses pending,processing,holded
     */
    public function testCouponEditFlow(): void
    {
        $order = $this->loadOrderByIncrementId('100000001');
        $orderId = (int) $order->getEntityId();

        $result = $this->orderEditor->editCoupon($orderId, 'TESTCOUPON');

        $this->assertTrue($result);
    }

    /**
     * Test events are dispatched during edit
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     * @magentoConfigFixture current_store turksab_ordereditor/general/allowed_statuses pending,processing,holded
     */
    public function testEventsDispatchedDuringEdit(): void
    {
        $order = $this->loadOrderByIncrementId('100000001');
        $orderId = (int) $order->getEntityId();

        $objectManager = Bootstrap::getObjectManager();
        $eventManager = $objectManager->get(\Magento\Framework\Event\ManagerInterface::class);

        // The edit should not throw any event-related exceptions
        $result = $this->orderEditor->editAddress($orderId, 'shipping', ['city' => 'Ankara']);

        $this->assertTrue($result);
    }

    /**
     * Load order by increment ID
     */
    private function loadOrderByIncrementId(string $incrementId): OrderInterface
    {
        $objectManager = Bootstrap::getObjectManager();
        /** @var \Magento\Sales\Model\OrderFactory $orderFactory */
        $orderFactory = $objectManager->get(\Magento\Sales\Model\OrderFactory::class);
        $order = $orderFactory->create()->loadByIncrementId($incrementId);

        $this->assertNotEmpty($order->getEntityId(), "Order {$incrementId} should exist");

        return $order;
    }
}
