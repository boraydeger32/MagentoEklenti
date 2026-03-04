<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Block\Adminhtml\Order\History;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\Registry;
use Magento\Sales\Api\Data\OrderInterface;
use TurkSab\OrderEditor\Api\EditHistoryRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrderBuilder;
use TurkSab\OrderEditor\Api\Data\EditHistoryInterface;

/**
 * Edit history grid block for order detail page.
 */
class Grid extends Template
{
    /**
     * @var string
     */
    protected $_template = 'TurkSab_OrderEditor::order/history/grid.phtml';

    /**
     * @var Registry
     */
    private Registry $coreRegistry;

    /**
     * @var EditHistoryRepositoryInterface
     */
    private EditHistoryRepositoryInterface $editHistoryRepository;

    /**
     * @var SearchCriteriaBuilder
     */
    private SearchCriteriaBuilder $searchCriteriaBuilder;

    /**
     * @var SortOrderBuilder
     */
    private SortOrderBuilder $sortOrderBuilder;

    /**
     * @param Context $context
     * @param Registry $registry
     * @param EditHistoryRepositoryInterface $editHistoryRepository
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param SortOrderBuilder $sortOrderBuilder
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        EditHistoryRepositoryInterface $editHistoryRepository,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        SortOrderBuilder $sortOrderBuilder,
        array $data = []
    ) {
        $this->coreRegistry = $registry;
        $this->editHistoryRepository = $editHistoryRepository;
        $this->searchCriteriaBuilder = $searchCriteriaBuilder;
        $this->sortOrderBuilder = $sortOrderBuilder;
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
     * Get edit history items for current order.
     *
     * @return EditHistoryInterface[]
     */
    public function getHistoryItems(): array
    {
        $sortOrder = $this->sortOrderBuilder
            ->setField('created_at')
            ->setDescendingDirection()
            ->create();

        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('order_id', $this->getOrder()->getEntityId())
            ->addSortOrder($sortOrder)
            ->create();

        $result = $this->editHistoryRepository->getList($searchCriteria);
        return $result->getItems();
    }

    /**
     * Check if there are history items.
     *
     * @return bool
     */
    public function hasHistoryItems(): bool
    {
        return !empty($this->getHistoryItems());
    }

    /**
     * Get diff view URL for a history entry.
     *
     * @param int $historyId
     * @return string
     */
    public function getDiffViewUrl(int $historyId): string
    {
        return $this->getUrl('ordereditor/history/diff', [
            'history_id' => $historyId,
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }

    /**
     * Get rollback URL for a history entry.
     *
     * @param int $historyId
     * @return string
     */
    public function getRollbackUrl(int $historyId): string
    {
        return $this->getUrl('ordereditor/history/rollback', [
            'history_id' => $historyId,
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }

    /**
     * Format date for display.
     *
     * @param string $date
     * @return string
     */
    public function formatDate($date, $format = \IntlDateFormatter::MEDIUM, $showTime = true, $timezone = null): string
    {
        return parent::formatDate($date, $format, $showTime, $timezone);
    }
}
