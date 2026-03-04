<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Cron;

use Magento\Framework\App\ResourceConnection;
use Psr\Log\LoggerInterface;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;

/**
 * Cron job to clean expired edit history entries based on configured retention period.
 */
class CleanEditHistory
{
    private const TABLE_NAME = 'turksab_order_edit_history';

    /**
     * @param ModuleConfig $moduleConfig
     * @param ResourceConnection $resourceConnection
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ModuleConfig $moduleConfig,
        private readonly ResourceConnection $resourceConnection,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Execute cron job to delete edit history entries older than the configured retention period.
     *
     * @return void
     */
    public function execute(): void
    {
        $retentionDays = $this->moduleConfig->getHistoryRetentionDays();

        if ($retentionDays <= 0) {
            return;
        }

        try {
            $connection = $this->resourceConnection->getConnection();
            $tableName = $this->resourceConnection->getTableName(self::TABLE_NAME);

            $cutoffDate = date('Y-m-d H:i:s', strtotime(sprintf('-%d days', $retentionDays)));

            $deletedCount = $connection->delete(
                $tableName,
                ['edited_at < ?' => $cutoffDate]
            );

            if ($deletedCount > 0) {
                $this->logger->info(
                    sprintf(
                        'TurkSab_OrderEditor: Cleaned %d edit history entries older than %d days.',
                        $deletedCount,
                        $retentionDays
                    )
                );
            }
        } catch (\Exception $e) {
            $this->logger->error(
                'TurkSab_OrderEditor: Failed to clean edit history.',
                ['exception' => $e->getMessage()]
            );
        }
    }
}
