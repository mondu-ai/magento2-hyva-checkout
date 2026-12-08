<?php

declare(strict_types=1);

namespace Mondu\MonduPaymentHyva\ViewModel;

use Exception;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mondu\Mondu\Helpers\BuyerStatus;
use Mondu\Mondu\Model\Ui\ConfigProvider;

class PaymentContent implements ArgumentInterface
{
    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param CustomerSession $customerSession
     * @param StoreManagerInterface $storeManager
     * @param BuyerStatus $buyerStatus
     * @param ConfigProvider $monduConfig
     * @param PriceCurrencyInterface $priceCurrency
     * @param CheckoutSession $checkoutSession
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly CustomerSession $customerSession,
        private readonly StoreManagerInterface $storeManager,
        private readonly BuyerStatus $buyerStatus,
        private readonly ConfigProvider $monduConfig,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly CheckoutSession $checkoutSession,
    ) {
    }

    /**
     * Returns the configured description of the Mondu payment method, or '' when none is set.
     *
     * @param string $methodCode
     * @return string
     */
    public function getDescription(string $methodCode): string
    {
        $description = $this->scopeConfig->getValue(
            "payment/{$methodCode}/description",
            ScopeInterface::SCOPE_STORE
        );

        return $description ? (string) __($description) : '';
    }

    /**
     * Returns the formatted amount an approved Mondu buyer can spend on one order, or '' when there is none.
     *
     * @return string
     */
    public function getAvailablePurchasingLimit(): string
    {
        $limitCents = $this->getAvailablePurchasingLimitCents();

        return $limitCents === null ? '' : $this->priceCurrency->format($limitCents / 100, false);
    }

    /**
     * Checks whether the order total exceeds the available purchasing limit, so Mondu will likely decline it.
     *
     * @return bool
     */
    public function isPurchasingLimitInsufficient(): bool
    {
        $limitCents = $this->getAvailablePurchasingLimitCents();
        if ($limitCents === null) {
            return false;
        }

        try {
            $grandTotal = (float) $this->checkoutSession->getQuote()->getGrandTotal();
        } catch (Exception $e) {
            return false;
        }

        return (int) round($grandTotal * 100) > $limitCents;
    }

    /**
     * Returns the amount in cents an approved Mondu buyer can spend on one order, or null when there is none.
     *
     * @return int|null
     */
    private function getAvailablePurchasingLimitCents(): ?int
    {
        $customerId = (int) $this->customerSession->getCustomerId();
        if (!$customerId || !$this->monduConfig->isBuyerOnboardingEnabled()) {
            return null;
        }

        try {
            $websiteId = (int) $this->storeManager->getStore()->getWebsiteId();
            $buyer = $this->buyerStatus->getBuyerForCustomer($customerId, $websiteId);
        } catch (Exception $e) {
            return null;
        }

        $approved = $buyer && $buyer['state'] === BuyerStatus::STATE_ACCEPTED;
        if (!$approved || !isset($buyer['max_purchase_value_cents'])) {
            return null;
        }

        return (int) $buyer['max_purchase_value_cents'];
    }
}
