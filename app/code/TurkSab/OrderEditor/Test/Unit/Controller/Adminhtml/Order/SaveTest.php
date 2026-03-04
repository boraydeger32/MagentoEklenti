<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Test\Unit\Controller\Adminhtml\Order;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TurkSab\OrderEditor\Api\OrderEditorInterface;
use TurkSab\OrderEditor\Controller\Adminhtml\Order\Save;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;

/**
 * Unit tests for Save controller — ACL, validation, and delegation.
 */
class SaveTest extends TestCase
{
    private Save $controller;

    private RequestInterface|MockObject $requestMock;
    private OrderEditorInterface|MockObject $orderEditorMock;
    private OrderRepositoryInterface|MockObject $orderRepositoryMock;
    private ModuleConfig|MockObject $moduleConfigMock;
    private MessageManagerInterface|MockObject $messageManagerMock;
    private Redirect|MockObject $resultRedirectMock;
    private RedirectFactory|MockObject $resultRedirectFactoryMock;

    protected function setUp(): void
    {
        $this->requestMock = $this->getMockBuilder(RequestInterface::class)
            ->addMethods(['getParam'])
            ->getMockForAbstractClass();

        $this->messageManagerMock = $this->createMock(MessageManagerInterface::class);
        $this->resultRedirectMock = $this->createMock(Redirect::class);
        $this->resultRedirectMock->method('setPath')->willReturnSelf();

        $this->resultRedirectFactoryMock = $this->createMock(RedirectFactory::class);
        $this->resultRedirectFactoryMock->method('create')->willReturn($this->resultRedirectMock);

        $contextMock = $this->createMock(Context::class);
        $contextMock->method('getRequest')->willReturn($this->requestMock);
        $contextMock->method('getMessageManager')->willReturn($this->messageManagerMock);
        $contextMock->method('getResultRedirectFactory')->willReturn($this->resultRedirectFactoryMock);

        $this->orderEditorMock = $this->createMock(OrderEditorInterface::class);
        $this->orderRepositoryMock = $this->createMock(OrderRepositoryInterface::class);
        $this->moduleConfigMock = $this->createMock(ModuleConfig::class);

        $this->controller = new Save(
            $contextMock,
            $this->orderEditorMock,
            $this->orderRepositoryMock,
            $this->moduleConfigMock
        );
    }

    public function testAclResourceConstant(): void
    {
        $this->assertEquals('TurkSab_OrderEditor::order_edit', Save::ADMIN_RESOURCE);
    }

    public function testMissingOrderIdRedirectsToIndex(): void
    {
        $this->requestMock->method('getParam')->willReturnMap([['order_id', null, 0]]);

        $this->messageManagerMock->expects($this->once())
            ->method('addErrorMessage');

        $this->resultRedirectMock->expects($this->once())
            ->method('setPath')
            ->with('sales/order/index');

        $this->controller->execute();
    }

    public function testModuleDisabledShowsError(): void
    {
        $this->requestMock->method('getParam')->willReturnMap([['order_id', null, 42]]);
        $this->moduleConfigMock->method('isEnabled')->willReturn(false);

        $this->messageManagerMock->expects($this->once())
            ->method('addErrorMessage');

        $this->resultRedirectMock->expects($this->once())
            ->method('setPath')
            ->with('sales/order/view', ['order_id' => 42]);

        $this->controller->execute();
    }

    public function testOrderNotFoundRedirectsToIndex(): void
    {
        $this->requestMock->method('getParam')->willReturnMap([['order_id', null, 999]]);
        $this->moduleConfigMock->method('isEnabled')->willReturn(true);
        $this->orderRepositoryMock->method('get')
            ->willThrowException(new \Exception('Not found'));

        $this->messageManagerMock->expects($this->once())
            ->method('addErrorMessage');

        $this->resultRedirectMock->expects($this->once())
            ->method('setPath')
            ->with('sales/order/index');

        $this->controller->execute();
    }

    public function testDisallowedStatusShowsError(): void
    {
        $orderMock = $this->createMock(Order::class);
        $orderMock->method('getStatus')->willReturn('complete');

        $this->requestMock->method('getParam')->willReturnMap([['order_id', null, 42]]);
        $this->moduleConfigMock->method('isEnabled')->willReturn(true);
        $this->orderRepositoryMock->method('get')->willReturn($orderMock);
        $this->moduleConfigMock->method('isStatusAllowed')->with('complete')->willReturn(false);

        $this->messageManagerMock->expects($this->once())
            ->method('addErrorMessage');

        $this->resultRedirectMock->expects($this->once())
            ->method('setPath')
            ->with('sales/order/view', ['order_id' => 42]);

        $this->controller->execute();
    }

    public function testSuccessfulEditRedirectsToOrderView(): void
    {
        $orderMock = $this->createMock(Order::class);
        $orderMock->method('getStatus')->willReturn('pending');
        $orderMock->method('getIncrementId')->willReturn('100000042');

        $this->requestMock->method('getParam')->willReturnMap([
            ['order_id', null, 42],
            ['address', null, null],
            ['items', null, null],
            ['shipping_method', null, null],
            ['shipping_data', null, null],
            ['payment', null, null],
            ['customer_info', null, null],
            ['coupon_code', null, null],
        ]);
        $this->moduleConfigMock->method('isEnabled')->willReturn(true);
        $this->orderRepositoryMock->method('get')->willReturn($orderMock);
        $this->moduleConfigMock->method('isStatusAllowed')->with('pending')->willReturn(true);

        $this->messageManagerMock->expects($this->once())
            ->method('addSuccessMessage');

        $this->resultRedirectMock->expects($this->once())
            ->method('setPath')
            ->with('sales/order/view', ['order_id' => 42]);

        $this->controller->execute();
    }

    public function testAddressEditDelegatedToOrderEditor(): void
    {
        $orderMock = $this->createMock(Order::class);
        $orderMock->method('getStatus')->willReturn('pending');
        $orderMock->method('getIncrementId')->willReturn('100000042');

        $addressData = ['billing' => ['city' => 'Ankara']];
        $this->requestMock->method('getParam')->willReturnMap([
            ['order_id', null, 42],
            ['address', null, $addressData],
            ['items', null, null],
            ['shipping_method', null, null],
            ['shipping_data', null, null],
            ['payment', null, null],
            ['customer_info', null, null],
            ['coupon_code', null, null],
        ]);
        $this->moduleConfigMock->method('isEnabled')->willReturn(true);
        $this->orderRepositoryMock->method('get')->willReturn($orderMock);
        $this->moduleConfigMock->method('isStatusAllowed')->willReturn(true);

        $this->orderEditorMock->expects($this->once())
            ->method('editAddress')
            ->with(42, 'billing', ['city' => 'Ankara']);

        $this->controller->execute();
    }

    public function testItemsEditDelegatedToOrderEditor(): void
    {
        $orderMock = $this->createMock(Order::class);
        $orderMock->method('getStatus')->willReturn('processing');
        $orderMock->method('getIncrementId')->willReturn('100000042');

        $itemsData = [['item_id' => 1, 'qty_ordered' => 5]];
        $this->requestMock->method('getParam')->willReturnMap([
            ['order_id', null, 42],
            ['address', null, null],
            ['items', null, $itemsData],
            ['shipping_method', null, null],
            ['shipping_data', null, null],
            ['payment', null, null],
            ['customer_info', null, null],
            ['coupon_code', null, null],
        ]);
        $this->moduleConfigMock->method('isEnabled')->willReturn(true);
        $this->orderRepositoryMock->method('get')->willReturn($orderMock);
        $this->moduleConfigMock->method('isStatusAllowed')->willReturn(true);

        $this->orderEditorMock->expects($this->once())
            ->method('editItems')
            ->with(42, $itemsData);

        $this->controller->execute();
    }

    public function testLocalizedExceptionRedirectsToEditPage(): void
    {
        $orderMock = $this->createMock(Order::class);
        $orderMock->method('getStatus')->willReturn('pending');

        $this->requestMock->method('getParam')->willReturnMap([
            ['order_id', null, 42],
            ['address', null, ['billing' => ['city' => 'X']]],
        ]);
        $this->moduleConfigMock->method('isEnabled')->willReturn(true);
        $this->orderRepositoryMock->method('get')->willReturn($orderMock);
        $this->moduleConfigMock->method('isStatusAllowed')->willReturn(true);

        $this->orderEditorMock->method('editAddress')
            ->willThrowException(new LocalizedException(__('Validation failed')));

        $this->resultRedirectMock->expects($this->once())
            ->method('setPath')
            ->with('turksab_ordereditor/order/edit', ['order_id' => 42]);

        $this->controller->execute();
    }

    public function testGenericExceptionRedirectsToEditPage(): void
    {
        $orderMock = $this->createMock(Order::class);
        $orderMock->method('getStatus')->willReturn('pending');

        $this->requestMock->method('getParam')->willReturnMap([
            ['order_id', null, 42],
            ['address', null, ['billing' => ['city' => 'X']]],
        ]);
        $this->moduleConfigMock->method('isEnabled')->willReturn(true);
        $this->orderRepositoryMock->method('get')->willReturn($orderMock);
        $this->moduleConfigMock->method('isStatusAllowed')->willReturn(true);

        $this->orderEditorMock->method('editAddress')
            ->willThrowException(new \RuntimeException('DB error'));

        $this->messageManagerMock->expects($this->once())
            ->method('addErrorMessage');

        $this->resultRedirectMock->expects($this->once())
            ->method('setPath')
            ->with('turksab_ordereditor/order/edit', ['order_id' => 42]);

        $this->controller->execute();
    }

    public function testShippingEditDelegatedToOrderEditor(): void
    {
        $orderMock = $this->createMock(Order::class);
        $orderMock->method('getStatus')->willReturn('pending');
        $orderMock->method('getIncrementId')->willReturn('100000042');

        $this->requestMock->method('getParam')->willReturnMap([
            ['order_id', null, 42],
            ['address', null, null],
            ['items', null, null],
            ['shipping_method', null, 'flatrate_flatrate'],
            ['shipping_data', null, ['amount' => '10.00']],
            ['payment', null, null],
            ['customer_info', null, null],
            ['coupon_code', null, null],
        ]);
        $this->moduleConfigMock->method('isEnabled')->willReturn(true);
        $this->orderRepositoryMock->method('get')->willReturn($orderMock);
        $this->moduleConfigMock->method('isStatusAllowed')->willReturn(true);

        $this->orderEditorMock->expects($this->once())
            ->method('editShipping')
            ->with(42, 'flatrate_flatrate', ['amount' => '10.00']);

        $this->controller->execute();
    }

    public function testCouponEditDelegatedToOrderEditor(): void
    {
        $orderMock = $this->createMock(Order::class);
        $orderMock->method('getStatus')->willReturn('pending');
        $orderMock->method('getIncrementId')->willReturn('100000042');

        $this->requestMock->method('getParam')->willReturnMap([
            ['order_id', null, 42],
            ['address', null, null],
            ['items', null, null],
            ['shipping_method', null, null],
            ['shipping_data', null, null],
            ['payment', null, null],
            ['customer_info', null, null],
            ['coupon_code', null, 'SAVE20'],
        ]);
        $this->moduleConfigMock->method('isEnabled')->willReturn(true);
        $this->orderRepositoryMock->method('get')->willReturn($orderMock);
        $this->moduleConfigMock->method('isStatusAllowed')->willReturn(true);

        $this->orderEditorMock->expects($this->once())
            ->method('editCoupon')
            ->with(42, 'SAVE20');

        $this->controller->execute();
    }
}
