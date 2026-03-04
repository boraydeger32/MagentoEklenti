<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model;

use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterfaceFactory;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use TurkSab\OrderEditor\Api\Data\EditHistoryInterface;
use TurkSab\OrderEditor\Api\Data\EditHistorySearchResultsInterface;
use TurkSab\OrderEditor\Api\EditHistoryRepositoryInterface;
use TurkSab\OrderEditor\Model\EditHistoryFactory;
use TurkSab\OrderEditor\Model\ResourceModel\EditHistory as EditHistoryResource;
use TurkSab\OrderEditor\Model\ResourceModel\EditHistory\CollectionFactory;

/**
 * Repository implementation for edit history CRUD operations
 */
class EditHistoryRepository implements EditHistoryRepositoryInterface
{
    /**
     * @param EditHistoryResource $resource
     * @param EditHistoryFactory $editHistoryFactory
     * @param CollectionFactory $collectionFactory
     * @param SearchResultsInterfaceFactory $searchResultsFactory
     * @param CollectionProcessorInterface $collectionProcessor
     */
    public function __construct(
        private readonly EditHistoryResource $resource,
        private readonly EditHistoryFactory $editHistoryFactory,
        private readonly CollectionFactory $collectionFactory,
        private readonly SearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor
    ) {
    }

    /**
     * @inheritdoc
     */
    public function save(EditHistoryInterface $editHistory): EditHistoryInterface
    {
        try {
            /** @var EditHistory $editHistory */
            $this->resource->save($editHistory);
        } catch (\Exception $exception) {
            throw new CouldNotSaveException(
                __('Could not save the edit history entry: %1', $exception->getMessage()),
                $exception
            );
        }

        return $editHistory;
    }

    /**
     * @inheritdoc
     */
    public function getById(int $entityId): EditHistoryInterface
    {
        $editHistory = $this->editHistoryFactory->create();
        $this->resource->load($editHistory, $entityId);

        if (!$editHistory->getEntityId()) {
            throw new NoSuchEntityException(
                __('Edit history entry with ID "%1" does not exist.', $entityId)
            );
        }

        return $editHistory;
    }

    /**
     * @inheritdoc
     */
    public function getList(SearchCriteriaInterface $searchCriteria): EditHistorySearchResultsInterface
    {
        $collection = $this->collectionFactory->create();
        $this->collectionProcessor->process($searchCriteria, $collection);

        /** @var EditHistorySearchResultsInterface $searchResults */
        $searchResults = $this->searchResultsFactory->create();
        $searchResults->setSearchCriteria($searchCriteria);
        $searchResults->setItems($collection->getItems());
        $searchResults->setTotalCount($collection->getSize());

        return $searchResults;
    }

    /**
     * @inheritdoc
     */
    public function delete(EditHistoryInterface $editHistory): bool
    {
        try {
            /** @var EditHistory $editHistory */
            $this->resource->delete($editHistory);
        } catch (\Exception $exception) {
            throw new CouldNotDeleteException(
                __('Could not delete the edit history entry: %1', $exception->getMessage()),
                $exception
            );
        }

        return true;
    }

    /**
     * @inheritdoc
     */
    public function deleteById(int $entityId): bool
    {
        return $this->delete($this->getById($entityId));
    }
}
