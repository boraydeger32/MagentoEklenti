<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Snapshot;

use Psr\Log\LoggerInterface;

/**
 * Compares two order snapshots and generates field-level diffs and human-readable summaries
 */
class SnapshotComparator
{
    /**
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Compare two snapshots and return field-level diff
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return array<string, mixed>
     */
    public function compare(array $before, array $after): array
    {
        $diff = [];

        // Compare order data
        if (isset($before['order'], $after['order'])) {
            $orderDiff = $this->compareFlat($before['order'], $after['order']);
            if (!empty($orderDiff)) {
                $diff['order'] = $orderDiff;
            }
        }

        // Compare addresses
        foreach (['billing_address', 'shipping_address'] as $addressKey) {
            $addressDiff = $this->compareFlat(
                $before[$addressKey] ?? [],
                $after[$addressKey] ?? []
            );
            if (!empty($addressDiff)) {
                $diff[$addressKey] = $addressDiff;
            }
        }

        // Compare payment
        if (isset($before['payment'], $after['payment'])) {
            $paymentDiff = $this->compareFlat($before['payment'], $after['payment']);
            if (!empty($paymentDiff)) {
                $diff['payment'] = $paymentDiff;
            }
        }

        // Compare totals
        if (isset($before['totals'], $after['totals'])) {
            $totalsDiff = $this->compareFlat($before['totals'], $after['totals']);
            if (!empty($totalsDiff)) {
                $diff['totals'] = $totalsDiff;
            }
        }

        // Compare items
        $itemsDiff = $this->compareItems(
            $before['items'] ?? [],
            $after['items'] ?? []
        );
        if (!empty($itemsDiff)) {
            $diff['items'] = $itemsDiff;
        }

        return $diff;
    }

    /**
     * Generate a human-readable summary of changes
     *
     * @param array<string, mixed> $diff
     * @return string
     */
    public function generateSummary(array $diff): string
    {
        $lines = [];

        if (isset($diff['order'])) {
            foreach ($diff['order'] as $field => $change) {
                $lines[] = sprintf(
                    'Order %s changed from "%s" to "%s"',
                    $this->humanizeFieldName($field),
                    $this->formatValue($change['from']),
                    $this->formatValue($change['to'])
                );
            }
        }

        foreach (['billing_address' => 'Billing', 'shipping_address' => 'Shipping'] as $key => $label) {
            if (isset($diff[$key])) {
                $changedFields = array_keys($diff[$key]);
                $lines[] = sprintf(
                    '%s address updated: %s',
                    $label,
                    implode(', ', array_map([$this, 'humanizeFieldName'], $changedFields))
                );
            }
        }

        if (isset($diff['payment'])) {
            $changedFields = array_keys($diff['payment']);
            $lines[] = sprintf(
                'Payment updated: %s',
                implode(', ', array_map([$this, 'humanizeFieldName'], $changedFields))
            );
        }

        if (isset($diff['items'])) {
            foreach ($diff['items'] as $itemChange) {
                switch ($itemChange['type']) {
                    case 'added':
                        $lines[] = sprintf(
                            'Item added: %s (SKU: %s, Qty: %s)',
                            $itemChange['name'] ?? 'Unknown',
                            $itemChange['sku'] ?? 'N/A',
                            $itemChange['qty_ordered'] ?? '0'
                        );
                        break;
                    case 'removed':
                        $lines[] = sprintf(
                            'Item removed: %s (SKU: %s)',
                            $itemChange['name'] ?? 'Unknown',
                            $itemChange['sku'] ?? 'N/A'
                        );
                        break;
                    case 'modified':
                        $fieldChanges = [];
                        foreach ($itemChange['changes'] as $field => $change) {
                            $fieldChanges[] = sprintf(
                                '%s: %s → %s',
                                $this->humanizeFieldName($field),
                                $this->formatValue($change['from']),
                                $this->formatValue($change['to'])
                            );
                        }
                        $lines[] = sprintf(
                            'Item modified: %s (SKU: %s) — %s',
                            $itemChange['name'] ?? 'Unknown',
                            $itemChange['sku'] ?? 'N/A',
                            implode(', ', $fieldChanges)
                        );
                        break;
                }
            }
        }

        if (isset($diff['totals'])) {
            $totalChanges = [];
            foreach ($diff['totals'] as $field => $change) {
                $totalChanges[] = sprintf(
                    '%s: %s → %s',
                    $this->humanizeFieldName($field),
                    $this->formatValue($change['from']),
                    $this->formatValue($change['to'])
                );
            }
            $lines[] = 'Totals updated: ' . implode(', ', $totalChanges);
        }

        if (empty($lines)) {
            return 'No changes detected.';
        }

        return implode("\n", $lines);
    }

    /**
     * Compare two flat associative arrays and return changed fields
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function compareFlat(array $before, array $after): array
    {
        $diff = [];
        $allKeys = array_unique(array_merge(array_keys($before), array_keys($after)));

        foreach ($allKeys as $key) {
            $oldVal = $before[$key] ?? null;
            $newVal = $after[$key] ?? null;

            if (!$this->valuesEqual($oldVal, $newVal)) {
                $diff[$key] = ['from' => $oldVal, 'to' => $newVal];
            }
        }

        return $diff;
    }

    /**
     * Compare order items between snapshots
     *
     * @param array<int, array<string, mixed>> $beforeItems
     * @param array<int, array<string, mixed>> $afterItems
     * @return array<int, array<string, mixed>>
     */
    private function compareItems(array $beforeItems, array $afterItems): array
    {
        $diff = [];

        $beforeByItemId = [];
        foreach ($beforeItems as $item) {
            $key = $item['item_id'] ?? $item['sku'];
            $beforeByItemId[$key] = $item;
        }

        $afterByItemId = [];
        foreach ($afterItems as $item) {
            $key = $item['item_id'] ?? $item['sku'];
            $afterByItemId[$key] = $item;
        }

        // Removed items
        foreach ($beforeByItemId as $key => $item) {
            if (!isset($afterByItemId[$key])) {
                $diff[] = [
                    'type' => 'removed',
                    'item_id' => $item['item_id'] ?? null,
                    'sku' => $item['sku'] ?? null,
                    'name' => $item['name'] ?? null,
                ];
            }
        }

        // Added or modified items
        foreach ($afterByItemId as $key => $afterItem) {
            if (!isset($beforeByItemId[$key])) {
                $diff[] = [
                    'type' => 'added',
                    'item_id' => $afterItem['item_id'] ?? null,
                    'sku' => $afterItem['sku'] ?? null,
                    'name' => $afterItem['name'] ?? null,
                    'qty_ordered' => $afterItem['qty_ordered'] ?? null,
                ];
            } else {
                $itemDiff = $this->compareFlat($beforeByItemId[$key], $afterItem);
                if (!empty($itemDiff)) {
                    $diff[] = [
                        'type' => 'modified',
                        'item_id' => $afterItem['item_id'] ?? null,
                        'sku' => $afterItem['sku'] ?? null,
                        'name' => $afterItem['name'] ?? null,
                        'changes' => $itemDiff,
                    ];
                }
            }
        }

        return $diff;
    }

    /**
     * Check if two values are equal (handling type coercion for numeric strings)
     *
     * @param mixed $a
     * @param mixed $b
     * @return bool
     */
    private function valuesEqual(mixed $a, mixed $b): bool
    {
        if ($a === $b) {
            return true;
        }

        // Compare numeric values with precision
        if (is_numeric($a) && is_numeric($b)) {
            return bccomp((string)$a, (string)$b, 4) === 0;
        }

        // Compare arrays recursively
        if (is_array($a) && is_array($b)) {
            return $a == $b;
        }

        return false;
    }

    /**
     * Convert snake_case field name to human-readable format
     *
     * @param string $field
     * @return string
     */
    private function humanizeFieldName(string $field): string
    {
        return ucfirst(str_replace('_', ' ', $field));
    }

    /**
     * Format a value for display in summary
     *
     * @param mixed $value
     * @return string
     */
    private function formatValue(mixed $value): string
    {
        if ($value === null) {
            return '(empty)';
        }
        if (is_array($value)) {
            return implode(', ', $value);
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        return (string)$value;
    }
}
