<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Test\Unit\Model\Snapshot;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use TurkSab\OrderEditor\Model\Snapshot\SnapshotComparator;

/**
 * Unit tests for SnapshotComparator — diff detection and human-readable summary generation.
 */
class SnapshotComparatorTest extends TestCase
{
    private SnapshotComparator $comparator;

    private LoggerInterface|MockObject $loggerMock;

    protected function setUp(): void
    {
        $this->loggerMock = $this->createMock(LoggerInterface::class);
        $this->comparator = new SnapshotComparator($this->loggerMock);
    }

    public function testNoChangesReturnsEmptyDiff(): void
    {
        $snapshot = [
            'order' => ['status' => 'pending', 'customer_email' => 'test@example.com'],
            'billing_address' => ['city' => 'Istanbul'],
            'items' => [['item_id' => 1, 'sku' => 'SKU-001', 'name' => 'Product', 'qty_ordered' => 2]],
        ];

        $diff = $this->comparator->compare($snapshot, $snapshot);
        $this->assertEmpty($diff);
    }

    public function testAddressChangeDetected(): void
    {
        $before = ['billing_address' => ['city' => 'Istanbul', 'street' => '123 Main']];
        $after = ['billing_address' => ['city' => 'Ankara', 'street' => '123 Main']];

        $diff = $this->comparator->compare($before, $after);

        $this->assertArrayHasKey('billing_address', $diff);
        $this->assertArrayHasKey('city', $diff['billing_address']);
        $this->assertEquals('Istanbul', $diff['billing_address']['city']['from']);
        $this->assertEquals('Ankara', $diff['billing_address']['city']['to']);
    }

    public function testShippingAddressChangeDetected(): void
    {
        $before = ['shipping_address' => ['postcode' => '34000']];
        $after = ['shipping_address' => ['postcode' => '06000']];

        $diff = $this->comparator->compare($before, $after);

        $this->assertArrayHasKey('shipping_address', $diff);
        $this->assertEquals('34000', $diff['shipping_address']['postcode']['from']);
        $this->assertEquals('06000', $diff['shipping_address']['postcode']['to']);
    }

    public function testItemQtyChangeDetected(): void
    {
        $before = ['items' => [['item_id' => 1, 'sku' => 'SKU-001', 'name' => 'Widget', 'qty_ordered' => 2]]];
        $after = ['items' => [['item_id' => 1, 'sku' => 'SKU-001', 'name' => 'Widget', 'qty_ordered' => 5]]];

        $diff = $this->comparator->compare($before, $after);

        $this->assertArrayHasKey('items', $diff);
        $this->assertCount(1, $diff['items']);
        $this->assertEquals('modified', $diff['items'][0]['type']);
        $this->assertEquals(2, $diff['items'][0]['changes']['qty_ordered']['from']);
        $this->assertEquals(5, $diff['items'][0]['changes']['qty_ordered']['to']);
    }

    public function testItemAdditionDetected(): void
    {
        $before = ['items' => [['item_id' => 1, 'sku' => 'SKU-001', 'name' => 'Widget', 'qty_ordered' => 1]]];
        $after = ['items' => [
            ['item_id' => 1, 'sku' => 'SKU-001', 'name' => 'Widget', 'qty_ordered' => 1],
            ['item_id' => 2, 'sku' => 'SKU-002', 'name' => 'Gadget', 'qty_ordered' => 3],
        ]];

        $diff = $this->comparator->compare($before, $after);

        $this->assertArrayHasKey('items', $diff);
        $this->assertCount(1, $diff['items']);
        $this->assertEquals('added', $diff['items'][0]['type']);
        $this->assertEquals('SKU-002', $diff['items'][0]['sku']);
        $this->assertEquals('Gadget', $diff['items'][0]['name']);
    }

    public function testItemRemovalDetected(): void
    {
        $before = ['items' => [
            ['item_id' => 1, 'sku' => 'SKU-001', 'name' => 'Widget', 'qty_ordered' => 1],
            ['item_id' => 2, 'sku' => 'SKU-002', 'name' => 'Gadget', 'qty_ordered' => 2],
        ]];
        $after = ['items' => [['item_id' => 1, 'sku' => 'SKU-001', 'name' => 'Widget', 'qty_ordered' => 1]]];

        $diff = $this->comparator->compare($before, $after);

        $this->assertArrayHasKey('items', $diff);
        $this->assertCount(1, $diff['items']);
        $this->assertEquals('removed', $diff['items'][0]['type']);
        $this->assertEquals('SKU-002', $diff['items'][0]['sku']);
    }

    public function testNumericPrecisionComparison(): void
    {
        $before = ['totals' => ['grand_total' => '100.0000']];
        $after = ['totals' => ['grand_total' => '100.00']];

        $diff = $this->comparator->compare($before, $after);

        $this->assertArrayNotHasKey('totals', $diff, 'Numerically equal totals should not appear in diff');
    }

    public function testTotalsChangeDetected(): void
    {
        $before = ['totals' => ['grand_total' => '100.0000', 'subtotal' => '90.0000']];
        $after = ['totals' => ['grand_total' => '110.5000', 'subtotal' => '100.5000']];

        $diff = $this->comparator->compare($before, $after);

        $this->assertArrayHasKey('totals', $diff);
        $this->assertArrayHasKey('grand_total', $diff['totals']);
        $this->assertArrayHasKey('subtotal', $diff['totals']);
    }

    public function testPaymentChangeDetected(): void
    {
        $before = ['payment' => ['method' => 'checkmo']];
        $after = ['payment' => ['method' => 'banktransfer']];

        $diff = $this->comparator->compare($before, $after);

        $this->assertArrayHasKey('payment', $diff);
        $this->assertEquals('checkmo', $diff['payment']['method']['from']);
        $this->assertEquals('banktransfer', $diff['payment']['method']['to']);
    }

    public function testOrderFieldChangeDetected(): void
    {
        $before = ['order' => ['customer_email' => 'old@example.com']];
        $after = ['order' => ['customer_email' => 'new@example.com']];

        $diff = $this->comparator->compare($before, $after);

        $this->assertArrayHasKey('order', $diff);
        $this->assertEquals('old@example.com', $diff['order']['customer_email']['from']);
    }

    // --- Summary generation tests ---

    public function testSummaryForNoChanges(): void
    {
        $summary = $this->comparator->generateSummary([]);
        $this->assertEquals('No changes detected.', $summary);
    }

    public function testSummaryForAddressChange(): void
    {
        $diff = ['billing_address' => ['city' => ['from' => 'Istanbul', 'to' => 'Ankara']]];

        $summary = $this->comparator->generateSummary($diff);

        $this->assertStringContainsString('Billing address updated', $summary);
        $this->assertStringContainsString('City', $summary);
    }

    public function testSummaryForItemAdded(): void
    {
        $diff = ['items' => [['type' => 'added', 'name' => 'Gadget', 'sku' => 'SKU-002', 'qty_ordered' => 3]]];

        $summary = $this->comparator->generateSummary($diff);

        $this->assertStringContainsString('Item added: Gadget', $summary);
        $this->assertStringContainsString('SKU: SKU-002', $summary);
        $this->assertStringContainsString('Qty: 3', $summary);
    }

    public function testSummaryForItemRemoved(): void
    {
        $diff = ['items' => [['type' => 'removed', 'name' => 'Widget', 'sku' => 'SKU-001']]];

        $summary = $this->comparator->generateSummary($diff);

        $this->assertStringContainsString('Item removed: Widget', $summary);
        $this->assertStringContainsString('SKU: SKU-001', $summary);
    }

    public function testSummaryForItemModified(): void
    {
        $diff = ['items' => [[
            'type' => 'modified',
            'name' => 'Widget',
            'sku' => 'SKU-001',
            'changes' => ['qty_ordered' => ['from' => 2, 'to' => 5]],
        ]]];

        $summary = $this->comparator->generateSummary($diff);

        $this->assertStringContainsString('Item modified: Widget', $summary);
        $this->assertStringContainsString('Qty ordered: 2 → 5', $summary);
    }

    public function testSummaryForTotalsUpdate(): void
    {
        $diff = ['totals' => ['grand_total' => ['from' => '100.00', 'to' => '110.50']]];

        $summary = $this->comparator->generateSummary($diff);

        $this->assertStringContainsString('Totals updated', $summary);
        $this->assertStringContainsString('Grand total: 100.00 → 110.50', $summary);
    }

    public function testSummaryForOrderFieldChange(): void
    {
        $diff = ['order' => ['customer_email' => ['from' => 'old@test.com', 'to' => 'new@test.com']]];

        $summary = $this->comparator->generateSummary($diff);

        $this->assertStringContainsString('Customer email changed from "old@test.com" to "new@test.com"', $summary);
    }

    public function testSummaryForPaymentChange(): void
    {
        $diff = ['payment' => ['method' => ['from' => 'checkmo', 'to' => 'banktransfer']]];

        $summary = $this->comparator->generateSummary($diff);

        $this->assertStringContainsString('Payment updated', $summary);
        $this->assertStringContainsString('Method', $summary);
    }

    public function testMultipleChangesInSingleComparison(): void
    {
        $before = [
            'billing_address' => ['city' => 'Istanbul'],
            'items' => [
                ['item_id' => 1, 'sku' => 'SKU-001', 'name' => 'Widget', 'qty_ordered' => 2],
                ['item_id' => 2, 'sku' => 'SKU-002', 'name' => 'Gadget', 'qty_ordered' => 1],
            ],
            'totals' => ['grand_total' => '150.0000'],
        ];
        $after = [
            'billing_address' => ['city' => 'Ankara'],
            'items' => [
                ['item_id' => 1, 'sku' => 'SKU-001', 'name' => 'Widget', 'qty_ordered' => 5],
            ],
            'totals' => ['grand_total' => '200.0000'],
        ];

        $diff = $this->comparator->compare($before, $after);

        $this->assertArrayHasKey('billing_address', $diff);
        $this->assertArrayHasKey('items', $diff);
        $this->assertArrayHasKey('totals', $diff);

        // Should have 1 removed + 1 modified item
        $this->assertCount(2, $diff['items']);
    }

    public function testNullValueHandlingInSummary(): void
    {
        $diff = ['order' => ['note' => ['from' => null, 'to' => 'Added note']]];

        $summary = $this->comparator->generateSummary($diff);

        $this->assertStringContainsString('(empty)', $summary);
        $this->assertStringContainsString('Added note', $summary);
    }
}
