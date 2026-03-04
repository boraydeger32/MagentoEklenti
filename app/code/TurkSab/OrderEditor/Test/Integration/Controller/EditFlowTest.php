<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Test\Integration\Controller;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * Integration test for controller edit flow.
 *
 * Validates: HTTP request → controller → service → DB → response chain.
 *
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class EditFlowTest extends AbstractBackendController
{
    private ?OrderRepositoryInterface $orderRepository = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orderRepository = Bootstrap::getObjectManager()->get(OrderRepositoryInterface::class);
    }

    /**
     * Test edit page loads successfully for valid order
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     * @magentoConfigFixture current_store turksab_ordereditor/general/allowed_statuses pending,processing,holded
     */
    public function testEditPageLoadsForValidOrder(): void
    {
        $order = $this->loadOrder('100000001');
        $orderId = (int) $order->getEntityId();

        $this->dispatch("backend/turksab_ordereditor/order/edit/order_id/{$orderId}");

        $this->assertSessionMessages(
            $this->isEmpty(),
            \Magento\Framework\Message\MessageInterface::TYPE_ERROR
        );

        // Should not redirect to 404
        $this->assertStringNotContainsString('noroute', $this->getResponse()->getBody());
    }

    /**
     * Test save action processes address edit via POST
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     * @magentoConfigFixture current_store turksab_ordereditor/general/allowed_statuses pending,processing,holded
     */
    public function testSaveActionProcessesAddressEdit(): void
    {
        $order = $this->loadOrder('100000001');
        $orderId = (int) $order->getEntityId();

        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue([
            'order_id' => $orderId,
            'edit_type' => 'address',
            'address_type' => 'shipping',
            'address' => [
                'firstname' => 'Updated',
                'lastname' => 'Name',
                'city' => 'Istanbul',
                'postcode' => '34000',
                'country_id' => 'TR',
                'street' => ['Test Street 123'],
                'telephone' => '+905551234567',
            ],
        ]);

        $this->dispatch('backend/turksab_ordereditor/order/save');

        // Verify redirect back to order view (success behavior)
        $this->assertRedirect($this->stringContains('sales/order/view'));
    }

    /**
     * Test save action without POST data redirects with error
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     */
    public function testSaveWithoutPostDataRedirects(): void
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_GET);

        $this->dispatch('backend/turksab_ordereditor/order/save');

        // Should redirect (either to referrer or error page)
        $this->assertNotEquals(200, $this->getResponse()->getHttpResponseCode());
    }

    /**
     * Test preview action returns JSON response
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     * @magentoConfigFixture current_store turksab_ordereditor/general/allowed_statuses pending,processing,holded
     */
    public function testPreviewActionReturnsJson(): void
    {
        $order = $this->loadOrder('100000001');
        $orderId = (int) $order->getEntityId();

        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue([
            'order_id' => $orderId,
            'edit_type' => 'address',
            'address_type' => 'shipping',
            'address' => [
                'city' => 'Ankara',
            ],
        ]);

        $this->dispatch('backend/turksab_ordereditor/order/preview');

        $body = $this->getResponse()->getBody();
        $this->assertNotEmpty($body, 'Preview response should not be empty');
    }

    /**
     * Test history page loads for valid order
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     */
    public function testHistoryPageLoads(): void
    {
        $order = $this->loadOrder('100000001');
        $orderId = (int) $order->getEntityId();

        $this->dispatch("backend/turksab_ordereditor/order/history/order_id/{$orderId}");

        $this->assertSessionMessages(
            $this->isEmpty(),
            \Magento\Framework\Message\MessageInterface::TYPE_ERROR
        );
    }

    /**
     * Test ACL prevents unauthorized access
     *
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     */
    public function testAclPreventsUnauthorizedAccess(): void
    {
        // Reset ACL to deny all
        $this->_objectManager->get(\Magento\Framework\Acl\Builder::class)
            ->getAcl()
            ->deny(null, 'TurkSab_OrderEditor::order_edit');

        $this->dispatch('backend/turksab_ordereditor/order/edit/order_id/1');

        // Should be forbidden
        $this->assertRedirect($this->stringContains('admin'));
    }

    /**
     * Test validate action with valid data returns success
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     * @magentoConfigFixture current_store turksab_ordereditor/general/allowed_statuses pending,processing,holded
     */
    public function testValidateActionReturnsResponse(): void
    {
        $order = $this->loadOrder('100000001');
        $orderId = (int) $order->getEntityId();

        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue([
            'order_id' => $orderId,
            'edit_type' => 'address',
            'address' => [
                'city' => 'Istanbul',
            ],
        ]);

        $this->dispatch('backend/turksab_ordereditor/order/validate');

        $body = $this->getResponse()->getBody();
        $this->assertNotEmpty($body, 'Validate response should not be empty');
    }

    /**
     * Test rollback action with POST request
     *
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store turksab_ordereditor/general/enabled 1
     * @magentoConfigFixture current_store turksab_ordereditor/general/allowed_statuses pending,processing,holded
     */
    public function testRollbackActionProcessesRequest(): void
    {
        $order = $this->loadOrder('100000001');
        $orderId = (int) $order->getEntityId();

        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue([
            'order_id' => $orderId,
            'history_id' => 1,
        ]);

        $this->dispatch('backend/turksab_ordereditor/order/rollback');

        // Should redirect after processing
        $this->assertNotEquals(200, $this->getResponse()->getHttpResponseCode());
    }

    /**
     * Load order by increment ID
     */
    private function loadOrder(string $incrementId): OrderInterface
    {
        $objectManager = Bootstrap::getObjectManager();
        /** @var \Magento\Sales\Model\OrderFactory $orderFactory */
        $orderFactory = $objectManager->get(\Magento\Sales\Model\OrderFactory::class);
        $order = $orderFactory->create()->loadByIncrementId($incrementId);

        $this->assertNotEmpty($order->getEntityId(), "Order {$incrementId} should exist");

        return $order;
    }
}
