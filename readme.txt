# TurkSab Order Editor for Magento 2

## Overview

TurkSab Order Editor allows Magento 2 store administrators to edit existing orders
directly from the admin panel — without the need to cancel and recreate orders.
Edit items, addresses, shipping, payment, coupons, and customer info with full
audit history and rollback capability.

## Requirements

- Magento 2.4.6 or later (Open Source or Commerce)
- PHP 8.1 or later
- MySQL 8.0 / MariaDB 10.4 or later
- Composer 2.x

## Installation

### Via Composer (Recommended)

1. Add the repository or place the package in your Magento project:
   ```
   composer require turksab/module-order-editor
   ```

2. Enable the module:
   ```
   bin/magento module:enable TurkSab_OrderEditor
   ```

3. Run setup upgrade:
   ```
   bin/magento setup:upgrade
   ```

4. Compile dependency injection:
   ```
   bin/magento setup:di:compile
   ```

5. Deploy static content (production mode):
   ```
   bin/magento setup:static-content:deploy
   ```

6. Clear cache:
   ```
   bin/magento cache:flush
   ```

### Manual Installation

1. Extract the contents of `source-code/app/code/TurkSab/OrderEditor/` into your
   Magento installation at `app/code/TurkSab/OrderEditor/`.

2. Follow steps 2-6 from the Composer installation above.

## Configuration

Navigate to **Stores > Configuration > Sales > Order Editor** to configure:

- **Enable/Disable** the module
- **Allowed Order Statuses** for editing (e.g., pending, processing, on hold)
- **Enable Edit History** logging
- **History Retention Days** for automatic cleanup
- **Enable Preview Mode** to show changes before saving
- **Restrict by ACL** for role-based access control

## Usage

1. Open any order in **Sales > Orders > [Order Detail]**
2. Click the **"Edit Order"** button in the top button bar
3. Use the tabbed interface to edit:
   - **Items** — Add, remove, or modify line items and quantities
   - **Addresses** — Update billing and shipping addresses
   - **Shipping** — Change shipping method
   - **Payment** — Change payment method (offline)
   - **Coupon** — Apply or remove coupon codes
   - **Customer Info** — Update name, email, or customer group
4. Click **"Preview Changes"** to review a before/after diff
5. Click **"Save Changes"** to apply the edits
6. View edit history and rollback from the **"Edit History"** tab

## REST API

The module provides REST API endpoints for programmatic access:

- `PUT /V1/order-editor/:orderId` — Edit an order
- `GET /V1/order-editor/:orderId/history` — Get edit history
- `POST /V1/order-editor/:orderId/rollback/:historyId` — Rollback to a previous state
- `POST /V1/order-editor/:orderId/preview` — Preview changes before saving

All endpoints require admin bearer token authentication.

## Support

For support, feature requests, or bug reports, please contact us through the
CodeCanyon item comments or at support@turksab.com.

## License

This extension is licensed under the Open Software License v3.0 (OSL-3.0).
See the LICENSE.txt file for details.
