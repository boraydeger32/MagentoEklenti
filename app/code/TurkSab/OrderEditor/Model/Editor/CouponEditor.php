<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Model\Editor;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\SalesRule\Api\CouponRepositoryInterface;
use Magento\SalesRule\Api\RuleRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use TurkSab\OrderEditor\Model\Calculator\TotalRecalculator;
use TurkSab\OrderEditor\Model\Grid\GridSynchronizer;
use Psr\Log\LoggerInterface;

/**
 * Handles coupon code application and removal on orders.
 *
 * Supports adding coupon codes with cart rule re-evaluation
 * and removing existing coupons with discount recalculation.
 */
class CouponEditor
{
    /**
     * @param OrderRepositoryInterface $orderRepository
     * @param CouponRepositoryInterface $couponRepository
     * @param RuleRepositoryInterface $ruleRepository
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param TotalRecalculator $totalRecalculator
     * @param GridSynchronizer $gridSynchronizer
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly CouponRepositoryInterface $couponRepository,
        private readonly RuleRepositoryInterface $ruleRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly TotalRecalculator $totalRecalculator,
        private readonly GridSynchronizer $gridSynchronizer,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Apply or remove a coupon code on the order
     *
     * Pass an empty string to remove the existing coupon.
     *
     * @param OrderInterface $order
     * @param string $couponCode Empty string to remove coupon
     * @return OrderInterface
     * @throws \InvalidArgumentException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function edit(OrderInterface $order, string $couponCode): OrderInterface
    {
        if ($couponCode === '') {
            return $this->removeCoupon($order);
        }

        return $this->applyCoupon($order, $couponCode);
    }

    /**
     * Apply a coupon code to the order
     *
     * @param OrderInterface $order
     * @param string $couponCode
     * @return OrderInterface
     * @throws \InvalidArgumentException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function applyCoupon(OrderInterface $order, string $couponCode): OrderInterface
    {
        $this->logger->info(__('Applying coupon code to order.'), [
            'order_id' => $order->getEntityId(),
            'coupon_code' => $couponCode,
        ]);

        $rule = $this->findRuleByCouponCode($couponCode);

        if ($rule === null) {
            throw new \InvalidArgumentException(
                (string) __('Coupon code "%1" is not valid.', $couponCode)
            );
        }

        if (!$rule->getIsActive()) {
            throw new \InvalidArgumentException(
                (string) __('Coupon code "%1" is associated with an inactive rule.', $couponCode)
            );
        }

        $discountAmount = $this->calculateDiscount($order, $rule);

        $order->setCouponCode($couponCode);
        $order->setAppliedRuleIds((string) $rule->getRuleId());
        $order->setDiscountAmount(-abs($discountAmount));
        $order->setBaseDiscountAmount(-abs($discountAmount));
        $order->setDiscountDescription($rule->getDescription() ?: $couponCode);

        $order = $this->totalRecalculator->recalculate($order);

        $this->orderRepository->save($order);
        $this->gridSynchronizer->synchronize($order);

        $this->logger->info(__('Coupon code applied successfully.'), [
            'order_id' => $order->getEntityId(),
            'coupon_code' => $couponCode,
            'discount_amount' => $discountAmount,
        ]);

        return $order;
    }

    /**
     * Remove the existing coupon from the order
     *
     * @param OrderInterface $order
     * @return OrderInterface
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function removeCoupon(OrderInterface $order): OrderInterface
    {
        $existingCoupon = $order->getCouponCode();

        if (empty($existingCoupon)) {
            $this->logger->info(__('No coupon to remove.'), [
                'order_id' => $order->getEntityId(),
            ]);
            return $order;
        }

        $this->logger->info(__('Removing coupon code from order.'), [
            'order_id' => $order->getEntityId(),
            'coupon_code' => $existingCoupon,
        ]);

        $order->setCouponCode('');
        $order->setAppliedRuleIds('');
        $order->setDiscountAmount(0);
        $order->setBaseDiscountAmount(0);
        $order->setDiscountDescription('');

        $order = $this->totalRecalculator->recalculate($order);

        $this->orderRepository->save($order);
        $this->gridSynchronizer->synchronize($order);

        $this->logger->info(__('Coupon code removed successfully.'), [
            'order_id' => $order->getEntityId(),
        ]);

        return $order;
    }

    /**
     * Find the sales rule associated with a coupon code
     *
     * @param string $couponCode
     * @return \Magento\SalesRule\Api\Data\RuleInterface|null
     */
    private function findRuleByCouponCode(string $couponCode): ?\Magento\SalesRule\Api\Data\RuleInterface
    {
        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('code', $couponCode)
            ->create();

        $coupons = $this->couponRepository->getList($searchCriteria);

        foreach ($coupons->getItems() as $coupon) {
            try {
                return $this->ruleRepository->getById($coupon->getRuleId());
            } catch (\Exception $e) {
                $this->logger->warning(__('Could not load rule for coupon.'), [
                    'coupon_code' => $couponCode,
                    'rule_id' => $coupon->getRuleId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return null;
    }

    /**
     * Calculate discount amount based on rule type
     *
     * @param OrderInterface $order
     * @param \Magento\SalesRule\Api\Data\RuleInterface $rule
     * @return float
     */
    private function calculateDiscount(
        OrderInterface $order,
        \Magento\SalesRule\Api\Data\RuleInterface $rule
    ): float {
        $subtotal = (float) $order->getSubtotal();
        $discountAmount = (float) $rule->getDiscountAmount();

        return match ($rule->getSimpleAction()) {
            'by_percent' => $subtotal * ($discountAmount / 100),
            'by_fixed' => min($discountAmount, $subtotal),
            'cart_fixed' => min($discountAmount, $subtotal),
            default => 0.0,
        };
    }
}
