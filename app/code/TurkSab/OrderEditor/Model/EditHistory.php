<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model;

use Magento\Framework\Model\AbstractModel;
use TurkSab\OrderEditor\Api\Data\EditHistoryInterface;
use TurkSab\OrderEditor\Model\ResourceModel\EditHistory as EditHistoryResource;

/**
 * Edit history entity model
 */
class EditHistory extends AbstractModel implements EditHistoryInterface
{
    /**
     * @var string
     */
    protected $_eventPrefix = 'turksab_ordereditor_edithistory';

    /**
     * Initialize resource model
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(EditHistoryResource::class);
    }

    /**
     * @inheritdoc
     */
    public function getEntityId(): ?int
    {
        $value = $this->getData(self::ENTITY_ID);
        return $value !== null ? (int)$value : null;
    }

    /**
     * @inheritdoc
     */
    public function setEntityId($entityId): self
    {
        return $this->setData(self::ENTITY_ID, $entityId);
    }

    /**
     * @inheritdoc
     */
    public function getOrderId(): ?int
    {
        $value = $this->getData(self::ORDER_ID);
        return $value !== null ? (int)$value : null;
    }

    /**
     * @inheritdoc
     */
    public function setOrderId(int $orderId): self
    {
        return $this->setData(self::ORDER_ID, $orderId);
    }

    /**
     * @inheritdoc
     */
    public function getIncrementId(): ?string
    {
        return $this->getData(self::INCREMENT_ID);
    }

    /**
     * @inheritdoc
     */
    public function setIncrementId(string $incrementId): self
    {
        return $this->setData(self::INCREMENT_ID, $incrementId);
    }

    /**
     * @inheritdoc
     */
    public function getAdminUserId(): ?int
    {
        $value = $this->getData(self::ADMIN_USER_ID);
        return $value !== null ? (int)$value : null;
    }

    /**
     * @inheritdoc
     */
    public function setAdminUserId(int $adminUserId): self
    {
        return $this->setData(self::ADMIN_USER_ID, $adminUserId);
    }

    /**
     * @inheritdoc
     */
    public function getAdminUsername(): ?string
    {
        return $this->getData(self::ADMIN_USERNAME);
    }

    /**
     * @inheritdoc
     */
    public function setAdminUsername(string $adminUsername): self
    {
        return $this->setData(self::ADMIN_USERNAME, $adminUsername);
    }

    /**
     * @inheritdoc
     */
    public function getEditType(): ?string
    {
        return $this->getData(self::EDIT_TYPE);
    }

    /**
     * @inheritdoc
     */
    public function setEditType(string $editType): self
    {
        return $this->setData(self::EDIT_TYPE, $editType);
    }

    /**
     * @inheritdoc
     */
    public function getBeforeSnapshot(): ?string
    {
        return $this->getData(self::BEFORE_SNAPSHOT);
    }

    /**
     * @inheritdoc
     */
    public function setBeforeSnapshot(string $beforeSnapshot): self
    {
        return $this->setData(self::BEFORE_SNAPSHOT, $beforeSnapshot);
    }

    /**
     * @inheritdoc
     */
    public function getAfterSnapshot(): ?string
    {
        return $this->getData(self::AFTER_SNAPSHOT);
    }

    /**
     * @inheritdoc
     */
    public function setAfterSnapshot(string $afterSnapshot): self
    {
        return $this->setData(self::AFTER_SNAPSHOT, $afterSnapshot);
    }

    /**
     * @inheritdoc
     */
    public function getIsRolledBack(): bool
    {
        return (bool)$this->getData(self::IS_ROLLED_BACK);
    }

    /**
     * @inheritdoc
     */
    public function setIsRolledBack(bool $isRolledBack): self
    {
        return $this->setData(self::IS_ROLLED_BACK, $isRolledBack);
    }

    /**
     * @inheritdoc
     */
    public function getCreatedAt(): ?string
    {
        return $this->getData(self::CREATED_AT);
    }

    /**
     * @inheritdoc
     */
    public function setCreatedAt(string $createdAt): self
    {
        return $this->setData(self::CREATED_AT, $createdAt);
    }

    /**
     * @inheritdoc
     */
    public function getUpdatedAt(): ?string
    {
        return $this->getData(self::UPDATED_AT);
    }

    /**
     * @inheritdoc
     */
    public function setUpdatedAt(string $updatedAt): self
    {
        return $this->setData(self::UPDATED_AT, $updatedAt);
    }
}
