<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Api\Data;

/**
 * Edit history data interface
 *
 * @api
 */
interface EditHistoryInterface
{
    public const ENTITY_ID = 'entity_id';
    public const ORDER_ID = 'order_id';
    public const INCREMENT_ID = 'increment_id';
    public const ADMIN_USER_ID = 'admin_user_id';
    public const ADMIN_USERNAME = 'admin_username';
    public const EDIT_TYPE = 'edit_type';
    public const BEFORE_SNAPSHOT = 'before_snapshot';
    public const AFTER_SNAPSHOT = 'after_snapshot';
    public const IS_ROLLED_BACK = 'is_rolled_back';
    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';

    /**
     * Get entity ID
     *
     * @return int|null
     */
    public function getEntityId(): ?int;

    /**
     * Set entity ID
     *
     * @param int $entityId
     * @return $this
     */
    public function setEntityId(int $entityId): self;

    /**
     * Get order ID
     *
     * @return int|null
     */
    public function getOrderId(): ?int;

    /**
     * Set order ID
     *
     * @param int $orderId
     * @return $this
     */
    public function setOrderId(int $orderId): self;

    /**
     * Get order increment ID
     *
     * @return string|null
     */
    public function getIncrementId(): ?string;

    /**
     * Set order increment ID
     *
     * @param string $incrementId
     * @return $this
     */
    public function setIncrementId(string $incrementId): self;

    /**
     * Get admin user ID
     *
     * @return int|null
     */
    public function getAdminUserId(): ?int;

    /**
     * Set admin user ID
     *
     * @param int $adminUserId
     * @return $this
     */
    public function setAdminUserId(int $adminUserId): self;

    /**
     * Get admin username
     *
     * @return string|null
     */
    public function getAdminUsername(): ?string;

    /**
     * Set admin username
     *
     * @param string $adminUsername
     * @return $this
     */
    public function setAdminUsername(string $adminUsername): self;

    /**
     * Get edit type
     *
     * @return string|null
     */
    public function getEditType(): ?string;

    /**
     * Set edit type
     *
     * @param string $editType
     * @return $this
     */
    public function setEditType(string $editType): self;

    /**
     * Get before snapshot JSON
     *
     * @return string|null
     */
    public function getBeforeSnapshot(): ?string;

    /**
     * Set before snapshot JSON
     *
     * @param string $beforeSnapshot
     * @return $this
     */
    public function setBeforeSnapshot(string $beforeSnapshot): self;

    /**
     * Get after snapshot JSON
     *
     * @return string|null
     */
    public function getAfterSnapshot(): ?string;

    /**
     * Set after snapshot JSON
     *
     * @param string $afterSnapshot
     * @return $this
     */
    public function setAfterSnapshot(string $afterSnapshot): self;

    /**
     * Get is rolled back flag
     *
     * @return bool
     */
    public function getIsRolledBack(): bool;

    /**
     * Set is rolled back flag
     *
     * @param bool $isRolledBack
     * @return $this
     */
    public function setIsRolledBack(bool $isRolledBack): self;

    /**
     * Get created at timestamp
     *
     * @return string|null
     */
    public function getCreatedAt(): ?string;

    /**
     * Set created at timestamp
     *
     * @param string $createdAt
     * @return $this
     */
    public function setCreatedAt(string $createdAt): self;

    /**
     * Get updated at timestamp
     *
     * @return string|null
     */
    public function getUpdatedAt(): ?string;

    /**
     * Set updated at timestamp
     *
     * @param string $updatedAt
     * @return $this
     */
    public function setUpdatedAt(string $updatedAt): self;
}
