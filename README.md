# Installment Price for WooCommerce (IPWC)

An open-source WooCommerce extension for configuring gateway-specific product prices, installment pricing, and discounts. It allows store administrators to define pricing rules for selected payment gateways and product scopes.

- **Author:** [Ali Varshochi](https://github.com/AliVarshochi)
- **Repository:** https://github.com/AliVarshochi/ipwc-installment-price
- **License:** GPL-2.0-or-later
- **Version:** 1.0.0

## Features

- Configure a price for each payment gateway as a percentage adjustment, fixed amount adjustment, or explicit final price.
- Configure percentage-based or fixed-amount discounts for individual gateways.
- Apply pricing rules to all products, selected product categories, or specific products.
- Set rule priorities and enable or disable individual rules.
- Display a cash/installment pricing selector on product pages.
- Preserve the customer's selected pricing option in the cart and checkout.
- Store pricing details in the order as a snapshot.
- Support product-specific percentages, including individual product variations.
- Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
- Provide additional compatibility handling for TorobPay and SnappPay installment widgets.
- Migrate settings from certain legacy versions of the plugin.

> Compatibility with third-party payment gateways and plugins depends on their versions and implementations. Test integrations in a staging environment before using them on a live store.

## Requirements

- WordPress 5.8 or later
- PHP 7.4 or later
- WooCommerce 6.0 or later

The plugin header declares WooCommerce as a dependency. The plugin also checks at runtime whether WooCommerce is active.

## Installation

### Install from a ZIP file

1. Download the latest installable ZIP from the repository's [Releases](https://github.com/AliVarshochi/ipwc-installment-price/releases) page.
2. In WordPress admin, go to **Plugins → Add New Plugin → Upload Plugin**.
3. Select the downloaded ZIP file and click **Install Now**.
4. Activate the plugin.
5. Open the **Installment Payment** menu in the WordPress admin area to configure gateways, pricing rules, and general settings.

### Manual installation

Extract the plugin directory into `wp-content/plugins/`, then activate it from the WordPress Plugins screen.

## Quick start

1. Install and activate the payment gateways you want to use with WooCommerce.
2. Open **Installment Payment → Gateways** and configure the display title, logo, and installment count.
3. Go to **Installment Payment → Pricing Rules** and create a rule for a gateway.
4. Choose the rule scope: all products, selected categories, or specific products.
5. Set the price adjustment method and, if needed, a discount. Save the rule.
6. Enable pricing features and configure the selector display location in the general settings.
7. Test product pages, the cart, and checkout with the payment methods you have configured.

Admin menu labels may vary in future versions.

## Project structure

```text
ipwc-installment-price/
├── assets/
│   └── admin/
├── includes/
│   └── admin/
├── ipwc-installment-price.php
├── uninstall.php
├── README.md
├── LICENSE
└── CHANGELOG.md
```

## Development and contributions

Bug reports and feature requests can be submitted through [GitHub Issues](https://github.com/AliVarshochi/ipwc-installment-price/issues). To contribute code:

1. Fork the repository.
2. Create a clearly named branch.
3. Make your changes and test them.
4. Submit a Pull Request with a clear description.

See [CONTRIBUTING.md](CONTRIBUTING.md) for contribution guidelines.

## Security

Please do not report security vulnerabilities in public Issues. Follow the instructions in [SECURITY.md](SECURITY.md) to report them responsibly.

## License

The plugin code is distributed under the **GNU General Public License v2.0 or later**. The bundled Vazirmatn font is distributed under its separate SIL Open Font License; see `assets/admin/fonts/OFL.txt`.
