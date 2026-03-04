<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Test\Unit\Model;

use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;
use TurkSab\OrderEditor\Model\Editor\AddressEditor;
use TurkSab\OrderEditor\Model\Editor\CouponEditor;
use TurkSab\OrderEditor\Model\Editor\CustomerInfoEditor;
use TurkSab\OrderEditor\Model\Editor\ItemEditor;
use TurkSab\OrderEditor\Model\Editor\PaymentEditor;
use TurkSab\OrderEditor\Model\Editor\ShippingEditor;
use TurkSab\OrderEditor\Model\OrderEditor;

/**
 * Unit tests for OrderEditor service
 *
 * @covers \TurkSab\OrderEditor\Model\OrderEditor
 */
class OrderEditorTest extends TestCase
{
    private OrderEditor $orderEditor;
    private OrderRepositoryInterface&MockObject $orderRepository;
    private EventManagerInterface&MockObject $eventManager;
    private ModuleConfig&MockObject $moduleConfig;
    private AddressEditor&MockObject $addressEditor;
    private ItemEditor&MockObject $itemEditor;
    private ShippingEditor&MockObject $shippingEditor;
    private PaymentEditor&MockObject $paymentEditor;
    private CustomerInfoEditor&MockObject $customerInfoEditor;
    private CouponEditor&MockObject $couponEditor;
    private LoggerInterface&MockObject $logger;
    private OrderInterface&MockObject $order;

    protected function setUp(): void
    {
        $this->orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $this->eventManager = $this->createMock(EventManagerInterface::class);
        $this->moduleConfig = $this->createMock(ModuleConfig::class);
        $this->addressEditor = $this->createMock(AddressEditor::class);
        $this->itemEditor = $this->createMock(ItemEditor::class);
        $this->shippingEditor = $this->createMock(ShippingEditor::class);
        $this->paymentEditor = $this->createMock(PaymentEditor::class);
        $this->customerInfoEditor = $this->createMock(CustomerInfoEditor::class);
        $this->couponEditor = $this->createMock(CouponEditor::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->order = $this->createMock(OrderInterface::class);
        $this->order->method('getIncrementId')->willReturn('100000001');

        $this->orderEditor = new OrderEditor(
            $this->orderRepository,
            $this->eventManager,
            $this->moduleConfig,
            $this->addressEditor,
            $this->itemEditor,
            $this->shippingEditor,
            $this->paymentEditor,
            $this->customerInfoEditor,
            $this->couponEditor,
            $this->logger
        );
    }

    /**
     * @dataProvider editableStatusProvider
     */
    public function testOrderWithEditableStatusCanBeEdited(string $status): void
    {
        $this->configureEditableOrder($status);
        $this->addressEditor->expects($this->once())->method('edit');

        $result = $this->orderEditor->editAddress(1, 'shipping', ['city' => 'Istanbul']);

        $this->assertTrue($result);
    }

    /**
     * @return array<string, array<string>>
     */
    public static function editableStatusProvider(): array
    {
        return [
            'pending' => ['pending'],
            'processing' => ['processing'],
            'holded' => ['holded'],
        ];
    }

    /**
     * @dataProvider nonEditableStatusProvider
     */
    public function testOrderWithNonEditableStatusThrowsException(string $status): void
    {
        $this->moduleConfig->method('isEnabled')->willReturn(true);
        $this->moduleConfig->method('getAllowedOrderStatuses')
            ->willReturn(['pending', 'processing', 'holded']);
        $this->order->method('getStatus')->willReturn($status);
        $this->orderRepository->method('get')->willReturn($this->order);

        $this->expectException(LocalizedException::class);

        $this->orderEditor->editAddress(1, 'shipping', ['city' => 'Istanbul']);
    }

    /**
     * @return array<string, array<string>>
     */
    public static function nonEditableStatusProvider(): array
    {
        return [
            'complete' => ['complete'],
            'closed' => ['closed'],
            'canceled' => ['canceled'],
        ];
    }

    public function testEditAddressDelegatesToAddressEditor(): void
    {
        $this->configureEditableOrder('pending');
        $addressData = ['city' => 'Istanbul', 'postcode' => '34000'];

        $this->addressEditor->expects($this->once())
            ->method('edit')
            ->with($this->order, $addressData, 'billing');

        $result = $this->orderEditor->editAddress(1, 'billing', $addressData);

        $this->assertTrue($result);
    }

    public function testEditItemsDelegatesToItemEditor(): void
    {
        $this->configureEditableOrder('processing');
        $itemsData = [
            ['action' => 'update_qty', 'item_id' => 10, 'qty' => 3],
        ];

        $this->itemEditor->expects($this->once())
            ->method('updateItemQty')
            ->with($this->order, 10, 3.0);

        $result = $this->orderEditor->editItems(1, $itemsData);

        $this->assertTrue($result);
    }

    public function testEditItemsWithMultipleActions(): void
    {
        $this->configureEditableOrder('pending');
        $itemsData = [
            ['action' => 'update_qty', 'item_id' => 10, 'qty' => 5],
            ['action' => 'remove', 'item_id' => 11],
        ];

        $this->itemEditor->expects($this->once())->method('updateItemQty');
        $this->itemEditor->expects($this->once())->method('removeItem');

        $this->orderEditor->editItems(1, $itemsData);
    }

    public function testEditItemsWithUnknownActionThrowsException(): void
    {
        $this->configureEditableOrder('pending');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Unknown item action');

        $this->orderEditor->editItems(1, [['action' => 'invalid_action']]);
    }

    public function testEditShippingDelegatesToShippingEditor(): void
    {
        $this->configureEditableOrder('pending');

        $this->shippingEditor->expects($this->once())
            ->method('edit')
            ->with($this->order, 'flatrate_flatrate');

        $this->orderEditor->editShipping(1, 'flatrate_flatrate', []);
    }

    public function testEditPaymentDelegatesToPaymentEditor(): void
    {
        $this->configureEditableOrder('pending');
        $paymentData = ['method' => 'checkmo'];

        $this->paymentEditor->expects($this->once())
            ->method('edit')
            ->with($this->order, $paymentData);

        $this->orderEditor->editPayment(1, $paymentData);
    }

    public function testEditCustomerInfoDelegatesToCustomerInfoEditor(): void
    {
        $this->configureEditableOrder('pending');
        $customerData = ['email' => 'test@example.com'];

        $this->customerInfoEditor->expects($this->once())
            ->method('edit')
            ->with($this->order, $customerData);

        $this->orderEditor->editCustomerInfo(1, $customerData);
    }

    public function testEditCouponDelegatesToCouponEditor(): void
    {
        $this->configureEditableOrder('pending');

        $this->couponEditor->expects($this->once())
            ->method('edit')
            ->with($this->order, 'SAVE10');

        $this->orderEditor->editCoupon(1, 'SAVE10');
    }

    public function testDisabledModuleThrowsException(): void
    {
        $this->moduleConfig->method('isEnabled')->willReturn(false);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Order Editor module is disabled');

        $this->orderEditor->editAddress(1, 'shipping', []);
    }

    public function testEventsAreDispatchedBeforeAndAfterEdit(): void
    {
        $this->configureEditableOrder('pending');

        $this->eventManager->expects($this->exactly(2))
            ->method('dispatch')
            ->with(
                $this->logicalOr(
                    'turksab_ordereditor_before_edit',
                    'turksab_ordereditor_after_edit'
                ),
                $this->callback(function (array $data): bool {
                    return isset($data['order'], $data['edit_type'])
                        && $data['edit_type'] === 'address';
                })
            );

        $this->orderEditor->editAddress(1, 'shipping', ['city' => 'Ankara']);
    }

    /**
     * Configure mocks for an editable order
     */
    private function configureEditableOrder(string $status): void
    {
        $this->moduleConfig->method('isEnabled')->willReturn(true);
        $this->moduleConfig->method('getAllowedOrderStatuses')
            ->willReturn(['pending', 'processing', 'holded']);
        $this->order->method('getStatus')->willReturn($status);
        $this->orderRepository->method('get')->willReturn($this->order);
    }
}
