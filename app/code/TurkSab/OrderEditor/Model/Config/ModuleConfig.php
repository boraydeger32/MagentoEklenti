<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Configuration reader for TurkSab_OrderEditor module.
 */
class ModuleConfig
{
    private const XML_PATH_ENABLED = 'turksab_ordereditor/general/enabled';
    private const XML_PATH_ALLOWED_STATUSES = 'turksab_ordereditor/general/allowed_statuses';
    private const XML_PATH_RETENTION_DAYS = 'turksab_ordereditor/history/retention_days';
    private const XML_PATH_NOTIFICATION_ENABLED = 'turksab_ordereditor/notification/enabled';
    private const XML_PATH_NOTIFICATION_TEMPLATE = 'turksab_ordereditor/notification/template';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Check if module is enabled.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get allowed order statuses for editing.
     *
     * @param int|null $storeId
     * @return array
     */
    public function getAllowedStatuses(?int $storeId = null): array
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_ALLOWED_STATUSES,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        if (empty($value)) {
            return [];
        }

        return explode(',', (string) $value);
    }

    /**
     * Check if an order status is allowed for editing.
     *
     * @param string $status
     * @param int|null $storeId
     * @return bool
     */
    public function isStatusAllowed(string $status, ?int $storeId = null): bool
    {
        return in_array($status, $this->getAllowedStatuses($storeId), true);
    }

    /**
     * Get history retention days. Returns 0 for unlimited.
     *
     * @return int
     */
    public function getHistoryRetentionDays(): int
    {
        return (int) $this->scopeConfig->getValue(
            self::XML_PATH_RETENTION_DAYS,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Check if email notification is enabled.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isNotificationEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_NOTIFICATION_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get notification email template identifier.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getNotificationTemplate(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            self::XML_PATH_NOTIFICATION_TEMPLATE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }
}
