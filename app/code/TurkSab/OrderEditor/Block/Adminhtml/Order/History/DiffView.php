<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Block\Adminhtml\Order\History;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\Registry;
use Magento\Sales\Api\Data\OrderInterface;
use TurkSab\OrderEditor\Api\EditHistoryRepositoryInterface;
use TurkSab\OrderEditor\Api\Data\EditHistoryInterface;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Diff view block for side-by-side comparison of order changes.
 */
class DiffView extends Template
{
    /**
     * @var string
     */
    protected $_template = 'TurkSab_OrderEditor::order/history/diff_view.phtml';

    /**
     * @var Registry
     */
    private Registry $coreRegistry;

    /**
     * @var EditHistoryRepositoryInterface
     */
    private EditHistoryRepositoryInterface $editHistoryRepository;

    /**
     * @var Json
     */
    private Json $jsonSerializer;

    /**
     * @var EditHistoryInterface|null
     */
    private ?EditHistoryInterface $historyEntry = null;

    /**
     * @param Context $context
     * @param Registry $registry
     * @param EditHistoryRepositoryInterface $editHistoryRepository
     * @param Json $jsonSerializer
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        EditHistoryRepositoryInterface $editHistoryRepository,
        Json $jsonSerializer,
        array $data = []
    ) {
        $this->coreRegistry = $registry;
        $this->editHistoryRepository = $editHistoryRepository;
        $this->jsonSerializer = $jsonSerializer;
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
     * Get history entry.
     *
     * @return EditHistoryInterface|null
     */
    public function getHistoryEntry(): ?EditHistoryInterface
    {
        if ($this->historyEntry === null) {
            $historyId = (int)$this->getRequest()->getParam('history_id');
            if ($historyId) {
                try {
                    $this->historyEntry = $this->editHistoryRepository->getById($historyId);
                } catch (\Exception $e) {
                    $this->historyEntry = null;
                }
            }
        }
        return $this->historyEntry;
    }

    /**
     * Get before snapshot data.
     *
     * @return array<string, mixed>
     */
    public function getBeforeSnapshot(): array
    {
        $entry = $this->getHistoryEntry();
        if ($entry === null) {
            return [];
        }
        $snapshot = $entry->getBeforeSnapshot();
        if (empty($snapshot)) {
            return [];
        }
        try {
            return $this->jsonSerializer->unserialize($snapshot);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Get after snapshot data.
     *
     * @return array<string, mixed>
     */
    public function getAfterSnapshot(): array
    {
        $entry = $this->getHistoryEntry();
        if ($entry === null) {
            return [];
        }
        $snapshot = $entry->getAfterSnapshot();
        if (empty($snapshot)) {
            return [];
        }
        try {
            return $this->jsonSerializer->unserialize($snapshot);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Get changed fields by comparing before and after snapshots.
     *
     * @return array<string, array{before: mixed, after: mixed}>
     */
    public function getChangedFields(): array
    {
        $before = $this->getBeforeSnapshot();
        $after = $this->getAfterSnapshot();
        $changes = [];

        $allKeys = array_unique(array_merge(array_keys($before), array_keys($after)));
        foreach ($allKeys as $key) {
            $beforeVal = $before[$key] ?? null;
            $afterVal = $after[$key] ?? null;
            if ($beforeVal !== $afterVal) {
                $changes[$key] = [
                    'before' => $beforeVal,
                    'after' => $afterVal,
                ];
            }
        }

        return $changes;
    }

    /**
     * Check if there are changes.
     *
     * @return bool
     */
    public function hasChanges(): bool
    {
        return !empty($this->getChangedFields());
    }

    /**
     * Get back URL to order history.
     *
     * @return string
     */
    public function getBackUrl(): string
    {
        return $this->getUrl('sales/order/view', [
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }

    /**
     * Format field name for display.
     *
     * @param string $fieldName
     * @return string
     */
    public function formatFieldName(string $fieldName): string
    {
        return ucwords(str_replace('_', ' ', $fieldName));
    }

    /**
     * Format value for display.
     *
     * @param mixed $value
     * @return string
     */
    public function formatValue($value): string
    {
        if ($value === null) {
            return __('N/A')->render();
        }
        if (is_array($value)) {
            return $this->jsonSerializer->serialize($value);
        }
        return (string)$value;
    }
}
