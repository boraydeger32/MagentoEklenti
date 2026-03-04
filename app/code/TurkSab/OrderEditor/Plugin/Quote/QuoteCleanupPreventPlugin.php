<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Plugin\Quote;

use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Cron\CleanExpiredQuotes;
use Psr\Log\LoggerInterface;

/**
 * Around plugin on CleanExpiredQuotes::execute() to exclude protected quotes.
 *
 * Quotes linked to active order edit sessions (tracked in turksab_order_edit_quote_map)
 * must not be deleted by the cron cleanup job.
 */
class QuoteCleanupPreventPlugin
{
    private const QUOTE_MAP_TABLE = 'turksab_order_edit_quote_map';

    /**
     * @param ResourceConnection $resourceConnection
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Wrap CleanExpiredQuotes::execute to protect mapped quotes from deletion.
     *
     * Strategy: Before the cron runs, set protected quotes as active (is_active = 1)
     * with a future updated_at timestamp so they fall outside the expiry window.
     * After execution, restore original values.
     *
     * @param CleanExpiredQuotes $subject
     * @param callable $proceed
     * @return void
     */
    public function aroundExecute(CleanExpiredQuotes $subject, callable $proceed): void
    {
        $protectedQuoteIds = $this->getProtectedQuoteIds();

        if (empty($protectedQuoteIds)) {
            $proceed();
            return;
        }

        $connection = $this->resourceConnection->getConnection();
        $quoteTable = $this->resourceConnection->getTableName('quote');

        // Save original values for protected quotes
        $select = $connection->select()
            ->from($quoteTable, ['entity_id', 'is_active', 'updated_at'])
            ->where('entity_id IN (?)', $protectedQuoteIds);

        $originalValues = $connection->fetchAll($select);

        try {
            // Temporarily mark protected quotes as active with future timestamp
            $connection->update(
                $quoteTable,
                [
                    'is_active' => 1,
                    'updated_at' => date('Y-m-d H:i:s', strtotime('+1 year')),
                ],
                ['entity_id IN (?)' => $protectedQuoteIds]
            );

            $proceed();
        } finally {
            // Restore original values
            foreach ($originalValues as $row) {
                $connection->update(
                    $quoteTable,
                    [
                        'is_active' => $row['is_active'],
                        'updated_at' => $row['updated_at'],
                    ],
                    ['entity_id = ?' => (int) $row['entity_id']]
                );
            }

            $this->logger->debug(
                sprintf(
                    'TurkSab_OrderEditor: Protected %d quote(s) from cleanup.',
                    count($protectedQuoteIds)
                )
            );
        }
    }

    /**
     * Get quote IDs that are protected by active edit sessions.
     *
     * @return int[]
     */
    private function getProtectedQuoteIds(): array
    {
        $connection = $this->resourceConnection->getConnection();
        $tableName = $this->resourceConnection->getTableName(self::QUOTE_MAP_TABLE);

        try {
            $select = $connection->select()
                ->from($tableName, ['quote_id'])
                ->distinct(true);

            $ids = $connection->fetchCol($select);

            return array_map('intval', $ids);
        } catch (\Exception $e) {
            $this->logger->error(
                'TurkSab_OrderEditor: Failed to fetch protected quote IDs.',
                ['exception' => $e->getMessage()]
            );
            return [];
        }
    }
}
