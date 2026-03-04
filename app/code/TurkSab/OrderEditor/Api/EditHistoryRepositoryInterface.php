<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use TurkSab\OrderEditor\Api\Data\EditHistoryInterface;
use TurkSab\OrderEditor\Api\Data\EditHistorySearchResultsInterface;

/**
 * Repository interface for edit history CRUD operations
 *
 * @api
 */
interface EditHistoryRepositoryInterface
{
    /**
     * Save edit history entry
     *
     * @param \TurkSab\OrderEditor\Api\Data\EditHistoryInterface $editHistory
     * @return \TurkSab\OrderEditor\Api\Data\EditHistoryInterface
     * @throws \Magento\Framework\Exception\CouldNotSaveException
     */
    public function save(EditHistoryInterface $editHistory): EditHistoryInterface;

    /**
     * Get edit history entry by ID
     *
     * @param int $entityId
     * @return \TurkSab\OrderEditor\Api\Data\EditHistoryInterface
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     */
    public function getById(int $entityId): EditHistoryInterface;

    /**
     * Get list of edit history entries matching search criteria
     *
     * @param \Magento\Framework\Api\SearchCriteriaInterface $searchCriteria
     * @return \TurkSab\OrderEditor\Api\Data\EditHistorySearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): EditHistorySearchResultsInterface;

    /**
     * Delete edit history entry
     *
     * @param \TurkSab\OrderEditor\Api\Data\EditHistoryInterface $editHistory
     * @return bool
     * @throws \Magento\Framework\Exception\CouldNotDeleteException
     */
    public function delete(EditHistoryInterface $editHistory): bool;

    /**
     * Delete edit history entry by ID
     *
     * @param int $entityId
     * @return bool
     * @throws \Magento\Framework\Exception\CouldNotDeleteException
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     */
    public function deleteById(int $entityId): bool;
}
