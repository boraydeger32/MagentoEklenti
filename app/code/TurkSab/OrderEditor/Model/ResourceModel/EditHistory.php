<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Edit history resource model
 */
class EditHistory extends AbstractDb
{
    /**
     * @var string
     */
    public const TABLE_NAME = 'turksab_order_edit_history';

    /**
     * Initialize resource model
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(self::TABLE_NAME, 'entity_id');
    }
}
