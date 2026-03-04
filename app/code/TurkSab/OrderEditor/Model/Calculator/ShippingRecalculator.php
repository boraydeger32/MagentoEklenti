<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Calculator;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address\RateRequestFactory;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Shipping\Model\CarrierFactory;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;

/**
 * Recalculates shipping costs when method, address, or item weight changes.
 *
 * Uses Magento carrier rate collection to obtain fresh rates
 * for the current shipping method based on updated order data.
 */
class ShippingRecalculator
{
    private const PRECISION = 4;

    /**
     * @param CarrierFactory $carrierFactory
     * @param RateRequestFactory $rateRequestFactory
     * @param ScopeConfigInterface $scopeConfig
     * @param CartRepositoryInterface $cartRepository
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CarrierFactory $carrierFactory,
        private readonly RateRequestFactory $rateRequestFactory,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Recalculate shipping cost for the order
     *
     * @param OrderInterface $order
     * @param string|null $newShippingMethod New shipping method code (e.g., 'flatrate_flatrate')
     * @return OrderInterface
     */
    public function recalculate(OrderInterface $order, ?string $newShippingMethod = null): OrderInterface
    {
        try {
            $shippingMethod = $newShippingMethod ?? $order->getShippingMethod();

            if (!$shippingMethod) {
                // Virtual order — no shipping
                return $order;
            }

            [$carrierCode, $methodCode] = $this->parseShippingMethod($shippingMethod);

            $carrier = $this->carrierFactory->get($carrierCode);
            if (!$carrier || !$carrier->isActive()) {
                $this->logger->warning(__('Shipping carrier is not active, keeping existing rate'), [
                    'order_id' => $order->getEntityId(),
                    'carrier_code' => $carrierCode,
                ]);
                if ($newShippingMethod) {
                    $order->setShippingMethod($shippingMethod);
                    $order->setShippingDescription($this->getShippingDescription($carrierCode, $methodCode));
                }
                return $order;
            }

            $rateRequest = $this->buildRateRequest($order);
            $rateResult = $carrier->collectRates($rateRequest);

            if (!$rateResult) {
                $this->logger->warning(__('No rate result from carrier, keeping existing rate'), [
                    'order_id' => $order->getEntityId(),
                    'carrier_code' => $carrierCode,
                ]);
                return $order;
            }

            $matchedRate = $this->findMatchingRate($rateResult, $carrierCode, $methodCode);

            if ($matchedRate) {
                $price = (float) $matchedRate->getPrice();
                $order->setShippingAmount($this->round($price));
                $order->setBaseShippingAmount($this->round($price));
                $order->setShippingDescription($matchedRate->getCarrierTitle() . ' - ' . $matchedRate->getMethodTitle());
            } else {
                $this->logger->warning(__('Matching shipping rate not found, keeping existing amount'), [
                    'order_id' => $order->getEntityId(),
                    'method' => $shippingMethod,
                ]);
            }

            if ($newShippingMethod) {
                $order->setShippingMethod($shippingMethod);
            }

            return $order;
        } catch (\Throwable $e) {
            $this->logger->error(__('Failed to recalculate shipping'), [
                'order_id' => $order->getEntityId(),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Build rate request from order data
     *
     * @param OrderInterface $order
     * @return \Magento\Quote\Model\Quote\Address\RateRequest
     */
    private function buildRateRequest(OrderInterface $order): \Magento\Quote\Model\Quote\Address\RateRequest
    {
        $shippingAddress = $order->getShippingAddress();
        $storeId = (int) $order->getStoreId();

        $totalWeight = $this->calculateTotalWeight($order);
        $totalQty = $this->calculateTotalQty($order);
        $subtotal = (float) $order->getSubtotal();

        $request = $this->rateRequestFactory->create();

        if ($shippingAddress) {
            $request->setDestCountryId($shippingAddress->getCountryId());
            $request->setDestRegionId($shippingAddress->getRegionId());
            $request->setDestRegionCode($shippingAddress->getRegionCode());
            $request->setDestPostcode($shippingAddress->getPostcode());
            $request->setDestCity($shippingAddress->getCity());
            $request->setDestStreet(implode("\n", $shippingAddress->getStreet() ?? []));
        }

        $request->setPackageWeight($totalWeight);
        $request->setPackageQty($totalQty);
        $request->setPackageValue($subtotal);
        $request->setStoreId($storeId);
        $request->setWebsiteId(
            (int) $this->scopeConfig->getValue(
                'general/store_information/website_id',
                ScopeInterface::SCOPE_STORE,
                $storeId
            ) ?: 1
        );
        $request->setBaseCurrency($order->getBaseCurrencyCode());
        $request->setPackageCurrency($order->getOrderCurrencyCode());
        $request->setFreeShipping($this->isFreeShipping($order));

        return $request;
    }

    /**
     * Find matching rate from carrier result
     *
     * @param \Magento\Shipping\Model\Rate\Result $rateResult
     * @param string $carrierCode
     * @param string $methodCode
     * @return \Magento\Quote\Model\Quote\Address\RateResult\Method|null
     */
    private function findMatchingRate(
        \Magento\Shipping\Model\Rate\Result $rateResult,
        string $carrierCode,
        string $methodCode
    ): ?\Magento\Quote\Model\Quote\Address\RateResult\Method {
        $rates = $rateResult->getAllRates();

        foreach ($rates as $rate) {
            if ($rate->getCarrier() === $carrierCode && $rate->getMethod() === $methodCode) {
                return $rate;
            }
        }

        return null;
    }

    /**
     * Parse shipping method into carrier and method codes
     *
     * @param string $shippingMethod
     * @return array{0: string, 1: string}
     */
    private function parseShippingMethod(string $shippingMethod): array
    {
        $parts = explode('_', $shippingMethod, 2);

        if (count($parts) < 2) {
            return [$shippingMethod, $shippingMethod];
        }

        return [$parts[0], $parts[1]];
    }

    /**
     * Calculate total weight from order items
     *
     * @param OrderInterface $order
     * @return float
     */
    private function calculateTotalWeight(OrderInterface $order): float
    {
        $totalWeight = 0.0;

        foreach ($order->getItems() as $item) {
            if ($item->getParentItemId()) {
                continue;
            }

            if ($item->getIsDeleted()) {
                continue;
            }

            $qty = (float) $item->getQtyOrdered();
            $weight = (float) $item->getWeight();
            $totalWeight += $qty * $weight;
        }

        $order->setWeight($totalWeight);

        return $totalWeight;
    }

    /**
     * Calculate total quantity from order items
     *
     * @param OrderInterface $order
     * @return float
     */
    private function calculateTotalQty(OrderInterface $order): float
    {
        $totalQty = 0.0;

        foreach ($order->getItems() as $item) {
            if ($item->getParentItemId()) {
                continue;
            }

            if ($item->getIsDeleted()) {
                continue;
            }

            $totalQty += (float) $item->getQtyOrdered();
        }

        return $totalQty;
    }

    /**
     * Check if order has free shipping applied
     *
     * @param OrderInterface $order
     * @return bool
     */
    private function isFreeShipping(OrderInterface $order): bool
    {
        return (float) $order->getShippingAmount() === 0.0
            && $order->getCouponCode()
            && str_contains((string) $order->getShippingDescription(), 'Free');
    }

    /**
     * Get shipping description from config
     *
     * @param string $carrierCode
     * @param string $methodCode
     * @return string
     */
    private function getShippingDescription(string $carrierCode, string $methodCode): string
    {
        $carrierTitle = (string) $this->scopeConfig->getValue(
            'carriers/' . $carrierCode . '/title'
        );
        $methodTitle = (string) $this->scopeConfig->getValue(
            'carriers/' . $carrierCode . '/name'
        );

        return ($carrierTitle ?: ucfirst($carrierCode)) . ' - ' . ($methodTitle ?: ucfirst($methodCode));
    }

    /**
     * Round value to configured precision
     *
     * @param float $value
     * @return float
     */
    private function round(float $value): float
    {
        return round($value, self::PRECISION);
    }
}
