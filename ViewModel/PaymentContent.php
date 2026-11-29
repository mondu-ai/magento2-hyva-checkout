<?php

declare(strict_types=1);

namespace Mondu\MonduPaymentHyva\ViewModel;

use Exception;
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
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly CustomerSession $customerSession,
        private readonly StoreManagerInterface $storeManager,
        private readonly BuyerStatus $buyerStatus,
        private readonly ConfigProvider $monduConfig,
        private readonly PriceCurrencyInterface $priceCurrency,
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
        $customerId = (int) $this->customerSession->getCustomerId();
        if (!$customerId || !$this->monduConfig->isBuyerOnboardingEnabled()) {
            return '';
        }

        try {
            $websiteId = (int) $this->storeManager->getStore()->getWebsiteId();
            $buyer = $this->buyerStatus->getBuyerForCustomer($customerId, $websiteId);
        } catch (Exception $e) {
            return '';
        }

        if (!$buyer
            || $buyer['state'] !== BuyerStatus::STATE_ACCEPTED
            || !isset($buyer['max_purchase_value_cents'])
        ) {
            return '';
        }

        return $this->priceCurrency->format((int) $buyer['max_purchase_value_cents'] / 100, false);
    }
}
