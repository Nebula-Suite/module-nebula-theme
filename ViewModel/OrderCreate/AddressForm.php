<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\OrderCreate;

use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Model\ScopeInterface;
use Nebula\Theme\ViewModel\CustomerAddresses;

/**
 * Data source for the native Billing and Shipping panels (create-order rebuild,
 * R1). One ViewModel serves both scopes: the template passes 'billing' or
 * 'shipping' to the scope-aware methods, so the same address-fields partial is
 * reused for both panels and the add-address dialog.
 *
 * Country and region lookups are delegated to the shared CustomerAddresses
 * ViewModel so there is a single region source across the admin. Field values
 * come from the admin quote. Rendered input names are the exact legacy names
 * (order[billing_address][...] / order[shipping_address][...]) so Save is
 * untouched.
 */
class AddressForm implements ArgumentInterface
{
    private const SCOPE_BILLING = 'billing';
    private const XML_PATH_DEFAULT_COUNTRY = 'general/country/default';

    public function __construct(
        private readonly QuoteSession $quoteSession,
        private readonly CustomerAddresses $customerAddresses,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly Json $json,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly UrlInterface $backendUrl
    ) {
    }

    /**
     * Core's advanced VAT validator, the endpoint behind Create Order's Validate VAT Number.
     *
     * @return string
     */
    public function getVatValidateUrl(): string
    {
        return $this->backendUrl->getUrl('customer/system_config_validatevat/validateAdvanced');
    }

    /**
     * Store the order is being placed in, which the validator uses to pick the customer group.
     *
     * @return int|null
     */
    public function getStoreId(): ?int
    {
        $storeId = $this->quoteSession->getStoreId();

        return $storeId ? (int) $storeId : null;
    }

    /** The field-name prefix for a scope, e.g. order[billing_address]. */
    public function getFieldPrefix(string $scope): string
    {
        $key = $scope === self::SCOPE_BILLING ? 'billing_address' : 'shipping_address';

        return 'order[' . $key . ']';
    }

    /** The exact legacy input name for one field in a scope. */
    public function getFieldName(string $scope, string $field): string
    {
        return $this->getFieldPrefix($scope) . '[' . $field . ']';
    }

    /**
     * Current values for a scope (empty strings when nothing is set yet).
     *
     * @return array<string, string>
     */
    public function getValues(string $scope): array
    {
        $address = $this->getQuoteAddress($scope);
        $street = $address ? $address->getStreet() : [];

        $countryId = (string) ($address?->getCountryId() ?? '');
        if ($countryId === '') {
            // Parity with the legacy address form: an unset address defaults to
            // the store's configured default country, not the first <option>.
            $countryId = (string) $this->scopeConfig->getValue(
                self::XML_PATH_DEFAULT_COUNTRY,
                ScopeInterface::SCOPE_STORE,
                $this->quoteSession->getQuote()->getStoreId()
            );
        }

        return [
            'firstname' => (string) ($address?->getFirstname() ?? ''),
            'lastname' => (string) ($address?->getLastname() ?? ''),
            'street0' => (string) ($street[0] ?? ''),
            'country_id' => $countryId,
            'region' => (string) ($address?->getRegion() ?? ''),
            'region_id' => (string) ($address?->getRegionId() ?? ''),
            'city' => (string) ($address?->getCity() ?? ''),
            'postcode' => (string) ($address?->getPostcode() ?? ''),
            'telephone' => (string) ($address?->getTelephone() ?? ''),
            'vat_id' => (string) ($address?->getVatId() ?? ''),
        ];
    }

    /**
     * Country options for the select.
     *
     * @return list<array{value:string, label:string}>
     */
    public function getCountryOptions(): array
    {
        return $this->customerAddresses->getCountries();
    }

    /** Regions grouped by country id, JSON-encoded for the Alpine cascade. */
    public function getRegionsJson(): string
    {
        return $this->json->serialize($this->customerAddresses->getRegionsByCountry());
    }

    /**
     * The customer's saved addresses (id to field map) for the address-book
     * fill, JSON-encoded. Empty object when the order has no existing customer.
     */
    public function getAddressBookJson(): string
    {
        return $this->json->serialize($this->getAddressBook());
    }

    /**
     * The customer's saved addresses keyed by address id, each a field map plus
     * a display `label`. Empty when the order has no existing customer.
     *
     * @return array<string, array<string, string>>
     */
    public function getAddressBook(): array
    {
        $customerId = $this->quoteSession->getQuote()->getCustomerId();
        if (!$customerId) {
            return [];
        }

        try {
            $customer = $this->customerRepository->getById((int) $customerId);
        } catch (NoSuchEntityException) {
            return [];
        }

        $book = [];
        foreach ($customer->getAddresses() ?? [] as $addr) {
            $region = $addr->getRegion();
            $book[(string) $addr->getId()] = [
                'firstname' => (string) $addr->getFirstname(),
                'lastname' => (string) $addr->getLastname(),
                'street0' => (string) (($addr->getStreet() ?? [])[0] ?? ''),
                'country_id' => (string) $addr->getCountryId(),
                'region' => (string) ($region?->getRegion() ?? ''),
                'region_id' => (string) ($region?->getRegionId() ?? ''),
                'city' => (string) $addr->getCity(),
                'postcode' => (string) $addr->getPostcode(),
                'telephone' => (string) $addr->getTelephone(),
                'vat_id' => (string) $addr->getVatId(),
                'label' => trim($addr->getFirstname() . ' ' . $addr->getLastname()
                    . ' - ' . (($addr->getStreet() ?? [])[0] ?? '') . ', ' . $addr->getCity()),
            ];
        }

        return $book;
    }

    /**
     * The full x-data config for the nebulaOrderAddress Alpine component in a
     * scope, JSON-encoded. Drop it (escaped) into an x-data attribute.
     */
    public function getConfigJson(string $scope, bool $sameAsBilling = false): string
    {
        return $this->json->serialize([
            'scope' => $scope,
            'values' => $this->getValues($scope),
            'regions' => $this->customerAddresses->getRegionsByCountry(),
            'book' => $this->getAddressBook(),
            'sameAsBilling' => $sameAsBilling,
        ]);
    }

    private function getQuoteAddress(string $scope): ?Address
    {
        $quote = $this->quoteSession->getQuote();

        return $scope === self::SCOPE_BILLING
            ? $quote->getBillingAddress()
            : $quote->getShippingAddress();
    }
}
