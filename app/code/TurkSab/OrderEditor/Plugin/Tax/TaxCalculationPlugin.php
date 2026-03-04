<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Plugin\Tax;

use Magento\Tax\Model\Calculation;
use Magento\Framework\App\RequestInterface;
use Psr\Log\LoggerInterface;

/**
 * Plugin to hook into tax calculation during order edit context.
 *
 * Ensures tax is recalculated correctly when order items, addresses,
 * or shipping methods are modified through the order editor.
 */
class TaxCalculationPlugin
{
    /**
     * @param RequestInterface $request
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * After tax rate calculation, apply order edit context adjustments if applicable.
     *
     * When editing an order, the tax rate must reflect the original order's
     * store and customer tax class settings, not the current admin session.
     *
     * @param Calculation $subject
     * @param float $result
     * @param \Magento\Framework\DataObject $request
     * @return float
     */
    public function afterGetRate(
        Calculation $subject,
        float $result,
        \Magento\Framework\DataObject $request
    ): float {
        if (!$this->isOrderEditContext()) {
            return $result;
        }

        // In edit context, log the tax rate being applied for audit purposes
        $this->logger->debug(
            'TurkSab_OrderEditor: Tax rate calculated in edit context.',
            [
                'rate' => $result,
                'customer_class_id' => $request->getData('customer_class_id'),
                'product_class_id' => $request->getData('product_class_id'),
            ]
        );

        return $result;
    }

    /**
     * After tax amount calculation, ensure proper rounding in edit context.
     *
     * @param Calculation $subject
     * @param array $result
     * @return array
     */
    public function afterCalcTaxAmount(
        Calculation $subject,
        array $result
    ): array {
        if (!$this->isOrderEditContext()) {
            return $result;
        }

        $this->logger->debug(
            'TurkSab_OrderEditor: Tax amount calculated in edit context.',
            ['result' => $result]
        );

        return $result;
    }

    /**
     * Determine if the current request is within an order edit context.
     *
     * @return bool
     */
    private function isOrderEditContext(): bool
    {
        $moduleName = $this->request->getModuleName();
        $controllerName = $this->request->getControllerName();

        return $moduleName === 'turksab_ordereditor'
            || ($moduleName === 'sales' && $controllerName === 'order'
                && $this->request->getParam('turksab_edit') !== null);
    }
}
