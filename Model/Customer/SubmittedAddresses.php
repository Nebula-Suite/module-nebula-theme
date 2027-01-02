<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

use Magento\Customer\Api\AddressMetadataInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Customer\Api\Data\AddressInterfaceFactory;
use Magento\Customer\Model\Address\Mapper as AddressMapper;
use Magento\Customer\Model\AddressFactory;
use Magento\Customer\Model\Metadata\FormFactory;
use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * The address changes a customer form save asks for, checked with Magento's own address rules.
 *
 * The form posts only what the administrator changed, so an address added or edited elsewhere while the form
 * was open is left alone.
 */
class SubmittedAddresses
{
    public const FIELD = 'nebula_customer_addresses';

    /**
     * @param \Magento\Customer\Api\CustomerRepositoryInterface $customerRepository
     * @param \Magento\Customer\Api\Data\AddressInterfaceFactory $addressDataFactory
     * @param \Magento\Customer\Model\AddressFactory $addressFactory
     * @param \Magento\Customer\Model\Address\Mapper $addressMapper
     * @param \Magento\Customer\Model\Metadata\FormFactory $formFactory
     * @param \Magento\Framework\Api\DataObjectHelper $dataObjectHelper
     */
    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AddressInterfaceFactory $addressDataFactory,
        private readonly AddressFactory $addressFactory,
        private readonly AddressMapper $addressMapper,
        private readonly FormFactory $formFactory,
        private readonly DataObjectHelper $dataObjectHelper
    ) {
    }

    /**
     * @param \Magento\Framework\App\RequestInterface $request
     * @param int|null $customerId Null for a customer that is not stored yet.
     * @return array{save: \Magento\Customer\Api\Data\AddressInterface[], remove: int[]}
     * @throws \Magento\Framework\Exception\LocalizedException When an address is not valid or no longer exists.
     */
    public function read(RequestInterface $request, ?int $customerId): array
    {
        $submitted = $request->getParam(self::FIELD);

        if (!is_array($submitted)) {
            return ['save' => [], 'remove' => []];
        }

        $customer = $customerId === null ? null : $this->customerRepository->getById($customerId);
        $stored = [];
        foreach ($customer?->getAddresses() ?? [] as $address) {
            $stored[(string) $address->getId()] = $address;
        }

        $remove = array_intersect(
            array_map(strval(...), array_filter((array) ($submitted['removed'] ?? []), is_scalar(...))),
            array_map(strval(...), array_keys($stored))
        );
        $stored = array_diff_key($stored, array_flip($remove));

        $save = [];
        foreach ((array) ($submitted['changed'] ?? []) as $key => $fields) {
            $key = (string) $key;
            $save[$key] = $this->applyFields($this->resolve($key, $stored), (array) $fields);
        }

        $billing = $this->defaultKey($submitted, AddressInterface::DEFAULT_BILLING, $customer?->getDefaultBilling());
        $shipping = $this->defaultKey($submitted, AddressInterface::DEFAULT_SHIPPING, $customer?->getDefaultShipping());

        foreach ([[$billing, $customer?->getDefaultBilling()], [$shipping, $customer?->getDefaultShipping()]] as $pair) {
            [$current, $previous] = array_map(strval(...), $pair);
            if ($current === $previous) {
                continue;
            }
            if ($current !== '') {
                $save[$current] ??= $this->resolve($current, $stored);
            } elseif (isset($stored[$previous])) {
                $save[$previous] ??= $stored[$previous];
            }
        }

        foreach ($save as $key => $address) {
            $address->setIsDefaultBilling((string) $key === $billing);
            $address->setIsDefaultShipping((string) $key === $shipping);
        }

        return ['save' => array_values($save), 'remove' => array_map(intval(...), array_values($remove))];
    }

    /**
     * @param mixed[] $submitted
     * @param string $field
     * @param string|null $stored
     * @return string The key of the default address after this save, empty for none.
     */
    private function defaultKey(array $submitted, string $field, ?string $stored): string
    {
        $key = $submitted[$field] ?? $stored;

        return is_scalar($key) ? (string) $key : '';
    }

    /**
     * @param string $key
     * @param array<int|string, \Magento\Customer\Api\Data\AddressInterface> $stored
     * @return \Magento\Customer\Api\Data\AddressInterface
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function resolve(string $key, array $stored): AddressInterface
    {
        if (str_starts_with($key, 'new_')) {
            return $this->addressDataFactory->create();
        }

        return $stored[$key] ?? throw new LocalizedException(
            __('An address you changed no longer exists. Reload the customer and try again.')
        );
    }

    /**
     * Only posted fields are written, so attributes the dialog does not show keep their stored value.
     *
     * @param \Magento\Customer\Api\Data\AddressInterface $address
     * @param mixed[] $fields
     * @return \Magento\Customer\Api\Data\AddressInterface
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function applyFields(AddressInterface $address, array $fields): AddressInterface
    {
        $current = $address->getId() ? $this->addressMapper->toFlatArray($address) : [];
        $form = $this->formFactory->create(
            AddressMetadataInterface::ENTITY_TYPE_ADDRESS,
            'adminhtml_customer_address',
            $current
        );
        $extracted = $form->extractData($form->prepareRequest(array_replace($current, $fields)));
        $errors = $form->validateData($extracted);

        $regionId = (int) ($extracted['region_id'] ?? 0);
        $values = array_intersect_key($extracted, $fields);
        $values['region'] = [
            'region' => ($extracted['region'] ?? null) ?: null,
            'region_id' => $regionId ?: null,
        ];
        // The address holds the id twice, and core stores this one over the one inside the region.
        $values['region_id'] = $regionId;
        $this->dataObjectHelper->populateWithArray($address, $values, AddressInterface::class);

        // A fresh model: core's customer save turns validation off on the registered ones.
        $modelErrors = $this->addressFactory->create()->updateData($address)->validate();
        $messages = array_unique(array_map(strval(...), array_merge(
            is_array($errors) ? $errors : [],
            is_array($modelErrors) ? $modelErrors : []
        )));

        if ($messages !== []) {
            throw new LocalizedException(__(
                'The address of %1 was not saved: %2',
                trim($address->getFirstname() . ' ' . $address->getLastname()),
                implode(' ', $messages)
            ));
        }

        return $address;
    }
}
