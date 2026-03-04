<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Block\Adminhtml\Order\Edit\Tab;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Widget\Context;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;
use Magento\Sales\Api\Data\OrderInterface;

/**
 * Customer info editing tab block for order editor.
 */
class CustomerInfo extends Template
{
    /**
     * @var string
     */
    protected $_template = 'TurkSab_OrderEditor::order/edit/tab/customer_info.phtml';

    /**
     * @var Registry
     */
    private Registry $coreRegistry;

    /**
     * @var CustomerRepositoryInterface
     */
    private CustomerRepositoryInterface $customerRepository;

    /**
     * @param Context $context
     * @param Registry $registry
     * @param CustomerRepositoryInterface $customerRepository
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        CustomerRepositoryInterface $customerRepository,
        array $data = []
    ) {
        $this->coreRegistry = $registry;
        $this->customerRepository = $customerRepository;
        parent::__construct($context, $data);
    }

    /**
     * Get current order.
     *
     * @return OrderInterface
     */
    public function getOrder(): OrderInterface
    {
        return $this->coreRegistry->registry('current_order');
    }

    /**
     * Get customer email.
     *
     * @return string
     */
    public function getCustomerEmail(): string
    {
        return (string) $this->getOrder()->getCustomerEmail();
    }

    /**
     * Get customer first name.
     *
     * @return string
     */
    public function getCustomerFirstname(): string
    {
        return (string) $this->getOrder()->getCustomerFirstname();
    }

    /**
     * Get customer last name.
     *
     * @return string
     */
    public function getCustomerLastname(): string
    {
        return (string) $this->getOrder()->getCustomerLastname();
    }

    /**
     * Get customer middle name.
     *
     * @return string
     */
    public function getCustomerMiddlename(): string
    {
        return (string) $this->getOrder()->getCustomerMiddlename();
    }

    /**
     * Get customer group ID.
     *
     * @return int|null
     */
    public function getCustomerGroupId(): ?int
    {
        $groupId = $this->getOrder()->getCustomerGroupId();
        return $groupId !== null ? (int) $groupId : null;
    }

    /**
     * Check if order is from guest customer.
     *
     * @return bool
     */
    public function isGuestOrder(): bool
    {
        return (bool) $this->getOrder()->getCustomerIsGuest();
    }

    /**
     * Get associated customer entity if exists.
     *
     * @return CustomerInterface|null
     */
    public function getCustomer(): ?CustomerInterface
    {
        $customerId = $this->getOrder()->getCustomerId();
        if (!$customerId) {
            return null;
        }

        try {
            return $this->customerRepository->getById((int) $customerId);
        } catch (NoSuchEntityException|LocalizedException $e) {
            return null;
        }
    }

    /**
     * Get save customer info URL.
     *
     * @return string
     */
    public function getSaveUrl(): string
    {
        return $this->getUrl('ordereditor/order/saveCustomerInfo', [
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }
}
