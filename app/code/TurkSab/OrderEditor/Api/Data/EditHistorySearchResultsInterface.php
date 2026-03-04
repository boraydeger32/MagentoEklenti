<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

/**
 * Search results interface for edit history listing
 *
 * @api
 */
interface EditHistorySearchResultsInterface extends SearchResultsInterface
{
    /**
     * Get edit history items
     *
     * @return \TurkSab\OrderEditor\Api\Data\EditHistoryInterface[]
     */
    public function getItems(): array;

    /**
     * Set edit history items
     *
     * @param \TurkSab\OrderEditor\Api\Data\EditHistoryInterface[] $items
     * @return $this
     */
    public function setItems(array $items): self;
}
