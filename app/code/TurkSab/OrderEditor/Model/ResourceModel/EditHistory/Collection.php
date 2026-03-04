<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\ResourceModel\EditHistory;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use TurkSab\OrderEditor\Model\EditHistory as EditHistoryModel;
use TurkSab\OrderEditor\Model\ResourceModel\EditHistory as EditHistoryResource;

/**
 * Edit history collection
 */
class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'entity_id';

    /**
     * Initialize collection
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(EditHistoryModel::class, EditHistoryResource::class);
    }
}
