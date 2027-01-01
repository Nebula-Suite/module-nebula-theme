<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use UnexpectedValueException;

/**
 * Reads one fieldset of core's product form and decides, field by field, what Nebula can show.
 *
 * Plain text, choice lists, checkboxes and dates are shown. Anything that needs its own JavaScript is
 * named instead, and its stored value is carried so a save posts what core's form would post. A tab with
 * a value that cannot be carried that way is not postable, and nothing in it is shown.
 */
class TabParser
{
    /** Core components whose behaviour the Nebula field covers. */
    private const PLAIN_COMPONENTS = [
        '',
        'Magento_Ui/js/form/element/abstract',
        'Magento_Ui/js/form/element/text',
        'Magento_Ui/js/form/element/textarea',
        'Magento_Ui/js/form/element/select',
        'Magento_Ui/js/form/element/multiselect',
        'Magento_Ui/js/form/element/single-checkbox',
        'Magento_Ui/js/form/element/date',
    ];

    private const PLAIN_CONTAINERS = [
        '',
        'uiComponent',
        'Magento_Ui/js/form/components/fieldset',
        'Magento_Ui/js/form/components/group',
    ];

    private const CONTAINER_TYPES = ['container', 'fieldset', 'group'];

    /** Elements whose component rewrites the loaded value before core posts it. */
    private const REWRITING_ELEMENTS = ['fileUploader', 'imageUploader', 'checkboxset', 'dynamicRows', 'date'];

    /** Date settings that make core post another format, or a time. */
    private const DATE_SETTINGS = [
        'showsTime',
        'timeOnly',
        'dateFormat',
        'pickerDateTimeFormat',
        'outputDateFormat',
        'inputDateFormat',
    ];

    private const LINKS = ['imports', 'links', 'listens', 'exports'];

    private const USE_DEFAULT_TEMPLATE = 'ui/form/element/helper/service';

    /**
     * @param \Nebula\Theme\Model\Product\FormTabs\PostedValue $postedValue
     * @param \Magento\Framework\Stdlib\DateTime\TimezoneInterface $timezone
     */
    public function __construct(
        private readonly PostedValue $postedValue,
        private readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * @param \Nebula\Theme\Model\Product\FormTabs\Fieldset $fieldset
     * @param array<string, mixed> $node The fieldset as core's form definition holds it.
     * @param array<string, mixed> $values The form data of this product.
     * @param string[] $attributeCodes Product attributes the Nebula form already shows.
     * @return \Nebula\Theme\Model\Product\FormTabs\ModuleTab
     */
    public function parse(Fieldset $fieldset, array $node, array $values, array $attributeCodes): ModuleTab
    {
        $config = $this->config($node);
        $scope = (string) ($config['dataScope'] ?? '');
        $fields = [];
        $carried = [];
        $omitted = [];
        try {
            if (!$this->isPlainContainer($config)) {
                return new ModuleTab($fieldset, [], [], [], false);
            }
            foreach ($this->leaves($node, $scope, $this->isHidden($config)) as $leaf) {
                if (in_array($leaf['path'], $this->attributePaths($attributeCodes), true)) {
                    continue;
                }
                $field = $leaf['hidden'] || $leaf['path'] === null ? null : $this->field($leaf, $values);
                if ($field !== null) {
                    $fields[] = $field;
                    continue;
                }
                $carried += $this->carry($leaf, $values);
                if (!$leaf['hidden']) {
                    $omitted[] = $leaf['label'];
                }
            }
        } catch (UnexpectedValueException) {
            return new ModuleTab($fieldset, [], [], [], false);
        }

        return new ModuleTab($fieldset, $fields, $carried, array_values(array_unique($omitted)), true);
    }

    /**
     * @param string[] $codes
     * @return string[]
     */
    private function attributePaths(array $codes): array
    {
        return array_map(static fn (string $code): string => 'product.' . $code, $codes);
    }

    /**
     * Every node that is not a plain container, in form order.
     *
     * @param array<string, mixed> $node
     * @param string $scope
     * @param bool $hidden
     * @return array<int, array{name: string, label: string, path: string|null, hidden: bool, config: array<string, mixed>}>
     */
    private function leaves(array $node, string $scope, bool $hidden): array
    {
        $children = array_filter((array) ($node['children'] ?? []), 'is_array');
        uasort($children, fn (array $a, array $b): int => $this->sortOrder($a) <=> $this->sortOrder($b));

        $leaves = [];
        foreach ($children as $name => $child) {
            $config = $this->config($child);
            if (!empty($child['arguments']['data']['disabled']) || !empty($config['componentDisabled'])) {
                continue;
            }
            // Core gives a field its own name as data scope, and a container none.
            $own = (string) ($config['dataScope'] ?? ($config['componentType'] === 'field' ? $name : ''));
            $childScope = implode('.', array_filter([$scope, $own], static fn (string $part): bool => $part !== ''));
            $childHidden = $hidden || $this->isHidden($config);
            if ($this->isPlainContainer($config)) {
                array_push($leaves, ...$this->leaves($child, $childScope, $childHidden));
                continue;
            }
            $leaves[] = [
                'name' => (string) $name,
                'label' => $this->label($config, (string) $name),
                'path' => $own === '' ? null : $this->path($childScope),
                'hidden' => $childHidden || $this->element($config) === 'hidden',
                'config' => $config,
            ];
        }

        return $leaves;
    }

    /**
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    private function config(array $node): array
    {
        $data = (array) ($node['arguments']['data'] ?? []);
        $config = (array) ($data['config'] ?? []) + (array) ($data['js_config'] ?? []);
        $config['formElement'] ??= $node['attributes']['formElement'] ?? null;
        $config['options'] ??= $data['options'] ?? null;
        $config['componentType'] ??= match (true) {
            $config['formElement'] !== null => 'field',
            isset($node['attributes']['class']) => $this->typeOf((string) $node['attributes']['class']),
            default => '',
        };

        return $config;
    }

    /**
     * @param string $class
     * @return string
     */
    private function typeOf(string $class): string
    {
        return match (ltrim($class, '\\')) {
            'Magento\Ui\Component\Form\Fieldset' => 'fieldset',
            'Magento\Ui\Component\Container' => 'container',
            'Magento\Ui\Component\DynamicRows' => 'dynamicRows',
            default => 'other',
        };
    }

    /**
     * @param array<string, mixed> $config
     * @return string
     */
    private function element(array $config): string
    {
        $type = (string) $config['componentType'];

        return in_array($type, ['field', ''], true) ? (string) $config['formElement'] : $type;
    }

    /**
     * @param array<string, mixed> $config
     * @return bool
     */
    private function isPlainContainer(array $config): bool
    {
        return in_array($config['componentType'], self::CONTAINER_TYPES, true)
            && in_array($config['formElement'], [null, 'container'], true)
            && in_array((string) ($config['component'] ?? ''), self::PLAIN_CONTAINERS, true)
            && empty($config['is_collection'])
            && empty($config['content']);
    }

    /**
     * @param array<string, mixed> $config
     * @return bool
     */
    private function isHidden(array $config): bool
    {
        return isset($config['visible']) && !filter_var($config['visible'], FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param array<string, mixed> $node
     * @return int
     */
    private function sortOrder(array $node): int
    {
        return (int) ($node['arguments']['data']['config']['sortOrder'] ?? $node['attributes']['sortOrder'] ?? 0);
    }

    /**
     * @param array<string, mixed> $config
     * @param string $name
     * @return string
     */
    private function label(array $config, string $name): string
    {
        foreach (['label', 'title', 'description'] as $key) {
            $label = is_array($config[$key] ?? null) ? '' : trim((string) ($config[$key] ?? ''));
            if ($label !== '') {
                return $label;
            }
        }

        return $name;
    }

    /**
     * @param string $scope
     * @return string|null Null when core's form keeps the value out of the post.
     */
    private function path(string $scope): ?string
    {
        return str_starts_with($scope, 'data.') && strpbrk($scope, ':$[]') === false ? substr($scope, 5) : null;
    }

    /**
     * @param array<string, mixed> $config
     * @return bool Whether core's component changes the loaded value before it is posted.
     */
    private function rewrites(array $config): bool
    {
        if (in_array($this->element($config), self::REWRITING_ELEMENTS, true) || !empty($config['is_collection'])) {
            return true;
        }
        foreach (['imports', 'links'] as $kind) {
            if (isset($config[$kind]['value'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $config
     * @return bool
     */
    private function isPlainField(array $config): bool
    {
        foreach (self::LINKS as $kind) {
            if (!empty($config[$kind])) {
                return false;
            }
        }
        $service = $config['service']['template'] ?? self::USE_DEFAULT_TEMPLATE;

        return in_array((string) ($config['component'] ?? ''), self::PLAIN_COMPONENTS, true)
            && in_array($config['template'] ?? 'ui/form/field', ['ui/form/field'], true)
            && empty($config['elementTmpl'])
            && empty($config['multiple'])
            && empty($config['switcherConfig']['enabled'])
            && $service === self::USE_DEFAULT_TEMPLATE;
    }

    /**
     * @param array{name: string, label: string, path: string|null, hidden: bool, config: array<string, mixed>} $leaf
     * @param array<string, mixed> $values
     * @return array<string, mixed>|null Null when Nebula cannot show the field.
     */
    private function field(array $leaf, array $values): ?array
    {
        $config = $leaf['config'];
        if (!$this->isPlainField($config)) {
            return null;
        }
        $path = (string) $leaf['path'];
        $loaded = $this->loaded($path, $values);
        $control = match ($this->element($config)) {
            'input' => ['type' => 'text', 'value' => $this->start($loaded, $config)],
            'textarea' => ['type' => 'textarea', 'value' => $this->start($loaded, $config)],
            'select' => $this->select($loaded, $config),
            'multiselect' => $this->multiselect($loaded, $config),
            'checkbox' => $this->checkbox($loaded, $config),
            'date' => $this->date($loaded, $config),
            default => null,
        };
        if ($control === null) {
            return null;
        }
        $validation = array_filter((array) ($config['validation'] ?? []));
        $hasUseDefault = isset($config['service']['template']);
        $isDisabled = !empty($config['disabled']);

        return $control + [
            'path' => $path,
            'name' => $this->postedValue->name($path),
            'label' => $leaf['label'],
            'note' => trim((string) ($config['notice'] ?? '')),
            'required' => isset($validation['required-entry']) || !empty($config['required']),
            'validationClass' => implode(' ', array_keys(array_filter($validation, static fn ($rule) => $rule === true))),
            'disabled' => $isDisabled && !$hasUseDefault,
            'useDefault' => $hasUseDefault ? ['code' => $leaf['name'], 'value' => $isDisabled] : null,
        ];
    }

    /**
     * @param string $path
     * @param array<string, mixed> $values
     * @return mixed
     */
    private function loaded(string $path, array $values): mixed
    {
        foreach (explode('.', $path) as $key) {
            if (!is_array($values) || !array_key_exists($key, $values)) {
                return null;
            }
            $values = $values[$key];
        }

        return $values;
    }

    /**
     * @param mixed $loaded
     * @param array<string, mixed> $config
     * @return string
     */
    private function start(mixed $loaded, array $config): string
    {
        return $this->postedValue->string($loaded ?? $config['default'] ?? '');
    }

    /**
     * @param array<string, mixed> $config
     * @return array<int, array{value: string, label: string}>|null Null when a choice has choices of its own.
     */
    private function options(array $config): ?array
    {
        $source = $config['options'];
        $rows = $source instanceof OptionSourceInterface ? $source->toOptionArray() : (array) $source;
        $options = [];
        foreach ($rows as $row) {
            if (!is_array($row) || is_array($row['value'] ?? null) || !empty($row['optgroup'])) {
                return null;
            }
            $options[] = [
                'value' => $this->postedValue->string($row['value'] ?? ''),
                'label' => (string) ($row['label'] ?? ''),
            ];
        }
        $caption = trim((string) ($config['caption'] ?? ''));
        if (isset($config['caption']) && !in_array('', array_column($options, 'value'), true)) {
            array_unshift($options, ['value' => '', 'label' => $caption]);
        }

        return $options;
    }

    /**
     * @param mixed $loaded
     * @param array<string, mixed> $config
     * @return array<string, mixed>|null
     */
    private function select(mixed $loaded, array $config): ?array
    {
        $options = $this->options($config);
        if ($options === null) {
            return null;
        }
        $offered = array_column($options, 'value');
        $value = $this->start($loaded, $config);
        if ($value === '' && $offered !== [] && !in_array('', $offered, true)) {
            $value = $offered[0];
        }

        return $value !== '' && !in_array($value, $offered, true)
            ? null
            : ['type' => 'select', 'value' => $value, 'options' => $options];
    }

    /**
     * @param mixed $loaded
     * @param array<string, mixed> $config
     * @return array<string, mixed>|null
     */
    private function multiselect(mixed $loaded, array $config): ?array
    {
        $options = $this->options($config);
        $value = $this->choices($loaded, $config);
        if ($options === null || array_diff($value, array_column($options, 'value')) !== []) {
            return null;
        }

        return ['type' => 'multiselect', 'value' => $value, 'options' => $options];
    }

    /**
     * @param mixed $loaded
     * @param array<string, mixed> $config
     * @return string[]
     */
    private function choices(mixed $loaded, array $config): array
    {
        foreach ([$loaded, $config['default'] ?? null] as $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $list = is_array($value) ? $value : explode(',', $this->postedValue->string($value));
            if (!array_is_list($list)) {
                throw new UnexpectedValueException('Core posts these choices under their own keys.');
            }

            return array_map($this->postedValue->string(...), $list);
        }

        return [];
    }

    /**
     * @param mixed $loaded
     * @param array<string, mixed> $config
     * @return array<string, mixed>|null
     */
    private function checkbox(mixed $loaded, array $config): ?array
    {
        $map = (array) ($config['valueMap'] ?? []);
        if (!isset($map['true'], $map['false'])) {
            return null;
        }
        $on = $this->postedValue->string($map['true']);
        $off = $this->postedValue->string($map['false']);
        $value = $this->checkboxStart($loaded, $config);

        return $value === $on || $value === $off
            ? ['type' => 'checkbox', 'value' => $value === $on, 'trueValue' => $on, 'falseValue' => $off]
            : null;
    }

    /**
     * @param mixed $loaded
     * @param array<string, mixed> $config
     * @return string
     */
    private function checkboxStart(mixed $loaded, array $config): string
    {
        $value = $this->start($loaded, $config);

        return $loaded === null && $value === '' && isset($config['valueMap']['false'])
            ? $this->postedValue->string($config['valueMap']['false'])
            : $value;
    }

    /**
     * @param mixed $loaded
     * @param array<string, mixed> $config
     * @return array<string, mixed>|null
     */
    private function date(mixed $loaded, array $config): ?array
    {
        $settings = (array) $config['options'] + $config;
        if (array_filter(array_intersect_key($settings, array_flip(self::DATE_SETTINGS)))) {
            return null;
        }
        $pattern = (string) $this->timezone->getDateFormat();
        if (preg_match('/^[yMd .\/-]+$/', $pattern) !== 1) {
            return null;
        }
        $value = $this->start($loaded, $config);
        if ($value === '') {
            return ['type' => 'date', 'value' => '', 'datePattern' => $pattern];
        }

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})(?!\d)/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
                ? ['type' => 'date', 'value' => substr($value, 0, 10), 'datePattern' => $pattern]
                : null;
    }

    /**
     * What core's form posts for a field that Nebula does not show.
     *
     * @param array{name: string, label: string, path: string|null, hidden: bool, config: array<string, mixed>} $leaf
     * @param array<string, mixed> $values
     * @return array<string, string>
     * @throws \UnexpectedValueException When that cannot be told from the stored value.
     */
    private function carry(array $leaf, array $values): array
    {
        $config = $leaf['config'];
        if ($this->rewrites($config)) {
            throw new UnexpectedValueException('The component changes the value before core posts it.');
        }
        $path = $leaf['path'];
        if ($path === null) {
            return [];
        }
        $loaded = $this->loaded($path, $values);
        $element = $this->element($config);
        if ($element === 'multiselect') {
            $choices = $this->choices($loaded, $config);

            return $choices === [] ? [$path => ''] : $this->postedValue->flatten($choices, $path);
        }
        if ($element === 'checkbox') {
            return [$path => $this->checkboxStart($loaded, $config)];
        }
        if ($element === 'select') {
            $value = $this->select($loaded, $config)['value'] ?? $this->start($loaded, $config);
            if ($value === '' && $this->options($config) === null) {
                throw new UnexpectedValueException('Core starts on the first choice of a nested list.');
            }

            return [$path => $value];
        }
        if ($config['formElement'] === null || $config['componentType'] !== 'field') {
            if (is_array($loaded) && $loaded !== []) {
                throw new UnexpectedValueException('Rows behind a component of their own.');
            }

            return $this->postedValue->flatten($loaded, $path);
        }

        return [$path => $this->start($loaded, $config)];
    }
}
