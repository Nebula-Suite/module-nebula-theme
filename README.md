# nebula/module-theme
![Nebula Admin](https://img.shields.io/badge/Nebula-Admin-0E6B68) ![Free](https://img.shields.io/badge/Edition-Free-1C6B45) ![Included in Pro](https://img.shields.io/badge/Also%20in-Pro-B4560F)

> Read-only mirror of [admin/src/module-nebula-theme](https://github.com/Nebula-Suite/admin/tree/main/src/module-nebula-theme). Open issues and pull requests there.

Nebula_Theme. Part of the Nebula admin theme for Magento Open Source and MageOS.

```sh
composer require nebula/module-theme:^1.0
php bin/magento setup:upgrade
```

Version 1.0.0 is the initial Nebula release. The licence is not decided yet (see [LICENSE.md](LICENSE.md)). Original author and third-party notices are retained.

## Config scope hint

Every config field shows where its value comes from. At a store view or website, a line says which value it inherits and from which scope (its website or Default Config), or which parent value it overrides. At Default Config or a website, a badge counts the scopes below that set a value of their own, and opens a list of them grouped by value, each linking to the field at that scope.

It reads `core_config_data` once per page and needs no other package. AvS_ScopeHint (`avstudnitz/scopehint2`) is not required; when it is installed, its config popover is switched off in `etc/adminhtml/di.xml` so a field never shows two hints. Its product and category hints are not affected.

## Order status badges

Sales and customer order grids share `snippet.order_status_badge`. Labels and filter values come from Magento's configured statuses; colours use the active skin's semantic chip tokens in light and dark modes.

The snippet delegates to the DI-registered `order_status` column renderer. It prepares the label and badge class before rendering; the PHTML contains only escaped markup.

| Tone | Standard statuses |
| --- | --- |
| Information (blue) | Processing, PayPal Canceled Reversal |
| Success (green) | Complete |
| Warning (amber) | Pending, Pending Payment, Pending PayPal, On Hold, Payment Review |
| Error (red) | Canceled, Suspected Fraud, PayPal Reversed |
| Neutral (grey) | Closed |

Custom statuses inherit their assigned order state's tone. If a row supplies its state, that state resolves custom statuses directly. Otherwise assignments are loaded once per request; unassigned statuses, unknown states and conflicting state tones remain neutral. Known status meanings take precedence, so Suspected Fraud stays red even when assigned to Processing, and a canceled PayPal reversal is not presented as a completed order.
