# Contributing

Thank you for considering a contribution.

## Before opening a Pull Request

- Open an Issue first for substantial changes so the approach can be discussed.
- Keep changes focused and compatible with the minimum supported PHP version (7.4).
- Follow WordPress coding conventions and escape output appropriately.
- Do not include credentials, production customer data, payment secrets, or private logs.
- Describe manual test steps and the WordPress, PHP, and WooCommerce versions used.

## Suggested test matrix

Test at minimum with a clean WordPress installation and WooCommerce enabled. Cover:
- Simple and variable products.
- Cash and installment payment selections.
- Product, category, and all-product rules.
- Percent, fixed, exact price, and discount calculations.
- Cart quantity changes and checkout refreshes.
- Order creation and order detail snapshot.
- HPOS enabled and disabled.
- Activation, upgrade, deactivation, and uninstall behavior.

## Pull Requests

Use a descriptive title, explain the reason for the change, list user-visible effects, and include screenshots for admin UI changes when useful.
