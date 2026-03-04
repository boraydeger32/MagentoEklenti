<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Quote;

use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Framework\App\ResourceConnection;
use Psr\Log\LoggerInterface;

/**
 * Restores and protects quotes for item editing workflow
 *
 * When editing order items, the original quote must be restored so that
 * Magento's cart/quote engine can be used for price calculation, rule
 * evaluation, and item management. This class also manages the
 * turksab_order_edit_quote_map table to protect quotes from cron cleanup.
 */
class QuoteRestorer
{
    private const QUOTE_MAP_TABLE = 'turksab_order_edit_quote_map';

    /**
     * @param CartRepositoryInterface $cartRepository
     * @param ResourceConnection $resourceConnection
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CartRepositoryInterface $cartRepository,
        private readonly ResourceConnection $resourceConnection,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Restore the quote associated with an order for editing
     *
     * @param OrderInterface $order
     * @return CartInterface
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     */
    public function restore(OrderInterface $order): CartInterface
    {
        $quoteId = (int) $order->getQuoteId();
        if ($quoteId <= 0) {
            throw new \Magento\Framework\Exception\LocalizedException(
                __('Order #%1 has no associated quote.', $order->getIncrementId())
            );
        }

        try {
            $quote = $this->cartRepository->get($quoteId);
            $quote->setIsActive(true);
            $this->cartRepository->save($quote);
            $this->protect($order, $quoteId);

            return $quote;
        } catch (\Throwable $e) {
            $this->logger->error('Failed to restore quote for order editing', [
                'order_id' => $order->getEntityId(),
                'quote_id' => $quoteId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Mark a quote as protected in the quote map table
     *
     * @param OrderInterface $order
     * @param int $quoteId
     * @return void
     */
    public function protect(OrderInterface $order, int $quoteId): void
    {
        $connection = $this->resourceConnection->getConnection();
        $tableName = $this->resourceConnection->getTableName(self::QUOTE_MAP_TABLE);
        $orderId = (int) $order->getEntityId();

        $connection->insertOnDuplicate(
            $tableName,
            [
                'order_id' => $orderId,
                'quote_id' => $quoteId,
                'is_protected' => 1,
            ],
            ['quote_id', 'is_protected']
        );
    }

    /**
     * Remove protection from a quote, allowing cron cleanup
     *
     * @param int $orderId
     * @return void
     */
    public function unprotect(int $orderId): void
    {
        $connection = $this->resourceConnection->getConnection();
        $tableName = $this->resourceConnection->getTableName(self::QUOTE_MAP_TABLE);

        $connection->update(
            $tableName,
            ['is_protected' => 0],
            ['order_id = ?' => $orderId]
        );
    }

    /**
     * Check if a quote is protected for editing
     *
     * @param int $quoteId
     * @return bool
     */
    public function isProtected(int $quoteId): bool
    {
        $connection = $this->resourceConnection->getConnection();
        $tableName = $this->resourceConnection->getTableName(self::QUOTE_MAP_TABLE);

        $select = $connection->select()
            ->from($tableName, ['is_protected'])
            ->where('quote_id = ?', $quoteId)
            ->where('is_protected = ?', 1);

        return (bool) $connection->fetchOne($select);
    }

    /**
     * Deactivate the quote after editing is complete
     *
     * @param CartInterface $quote
     * @return void
     */
    public function deactivate(CartInterface $quote): void
    {
        try {
            $quote->setIsActive(false);
            $this->cartRepository->save($quote);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to deactivate quote after editing', [
                'quote_id' => $quote->getId(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
