<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

use Magento\Framework\Phrase;
use UnexpectedValueException;

/**
 * Turns form data into the names and strings core's product form posts for it.
 *
 * Follows `mage/utils/objects.js` (`flatten` and `serialize`) on the JSON encoded data: null and empty
 * lists post nothing, booleans post `true` and `false`, and rows with whole number keys come first, ascending.
 */
class PostedValue
{
    /**
     * @param mixed $value
     * @return string
     * @throws \UnexpectedValueException When the value is not a scalar.
     */
    public function string(mixed $value): string
    {
        if ($value instanceof Phrase) {
            return $value->render();
        }

        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_float($value) => $this->float($value),
            is_int($value), is_string($value) => (string) $value,
            default => throw new UnexpectedValueException('Not a value a form field can post.'),
        };
    }

    /**
     * @param mixed $value
     * @param string $path Dotted path of the value in the form data.
     * @return array<string, string> Posted string by dotted path, in core's order.
     * @throws \UnexpectedValueException When core's form would post the value in another shape.
     */
    public function flatten(mixed $value, string $path): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value)) {
            return [$path => $this->string($value)];
        }

        $rows = array_filter($value, 'is_int', ARRAY_FILTER_USE_KEY);
        $named = array_diff_key($value, $rows);
        ksort($rows);
        $posted = [];
        foreach ($rows + $named as $key => $child) {
            if (str_contains((string) $key, '.')) {
                throw new UnexpectedValueException('A key with a dot changes shape when core posts it.');
            }
            $posted += $this->flatten($child, $path === '' ? (string) $key : $path . '.' . $key);
        }

        return $posted;
    }

    /**
     * @param string $path Dotted path, for example `product.vendor.title`.
     * @return string Field name, for example `product[vendor][title]`.
     */
    public function name(string $path): string
    {
        $parts = explode('.', $path);
        $root = array_shift($parts);

        return $root . implode('', array_map(static fn (string $part): string => '[' . $part . ']', $parts));
    }

    /**
     * @param float $value
     * @return string
     * @throws \UnexpectedValueException When PHP and JavaScript write the number differently.
     */
    private function float(float $value): string
    {
        $json = (string) json_encode($value);
        if ($json === '' || stripos($json, 'e') !== false) {
            throw new UnexpectedValueException('PHP and JavaScript write this number differently.');
        }

        return $json === '-0.0' ? '0' : (string) preg_replace('/\.0$/', '', $json);
    }
}
