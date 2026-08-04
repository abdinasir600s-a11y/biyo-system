<div align="center">
  <img src="assets/img/logo.png" alt="Sahal Water Delivery logo" width="150">

  <h1>Sahal Water Delivery</h1>

  <p>
    <strong>Smart water delivery and business operations—all in one place.</strong>
  </p>

  <p>
    Manage orders, tank inventory, supplier purchases, drivers, payments,
    debts, expenses, and reports from one responsive platform.
  </p>

  <p>
    <img alt="PHP 8+" src="https://img.shields.io/badge/PHP-8%2B-777BB4?style=flat-square&logo=php&logoColor=white">
    &nbsp;
    <img alt="MySQL 8+" src="https://img.shields.io/badge/MySQL-8%2B-4479A1?style=flat-square&logo=mysql&logoColor=white">
    &nbsp;
    <img alt="JavaScript" src="https://img.shields.io/badge/JavaScript-ES6%2B-F7DF1E?style=flat-square&logo=javascript&logoColor=111">
    &nbsp;
    <img alt="Responsive UI" src="https://img.shields.io/badge/UI-Responsive-0798A5?style=flat-square">
    &nbsp;
    <a href="LICENSE"><img alt="MIT License" src="https://img.shields.io/badge/License-MIT-F5C518?style=flat-square"></a>
  </p>

  <p>
    <a href="#system-preview">Preview</a>
    &nbsp;•&nbsp;
    <a href="#main-features">Features</a>
    &nbsp;•&nbsp;
    <a href="#local-installation">Installation</a>
    &nbsp;•&nbsp;
    <a href="#mobile-webview">Mobile</a>
    &nbsp;•&nbsp;
    <a href="#license">License</a>
  </p>
</div>

---

## Overview

Sahal Water Delivery centralizes the daily operations of a water delivery
business. It connects customer orders, tanker inventory, supplier purchases,
driver assignments, payments, debts, expenses, and operational reports in one
role-based system.

The interface is responsive and can be used from desktop, tablet, or mobile.
A Flutter WebView wrapper is also included for Android and other supported
Flutter platforms.

## System Preview

<table>
  <tr>
    <td width="50%" align="center">
      <strong>Administration Dashboard</strong><br><br>
      <img src="docs/screenshots/dashboard.png" alt="Sahal Water Delivery administration dashboard">
    </td>
    <td width="50%" align="center">
      <strong>Order Management</strong><br><br>
      <img src="docs/screenshots/orders.png" alt="Sahal Water Delivery order management">
    </td>
  </tr>
  <tr>
    <td width="50%" align="center">
      <strong>Purchases and Inventory</strong><br><br>
      <img src="docs/screenshots/purchases.png" alt="Sahal Water Delivery purchases and inventory">
    </td>
    <td width="50%" align="center">
      <strong>Supplier Payables</strong><br><br>
      <img src="docs/screenshots/payables.png" alt="Sahal Water Delivery supplier payables">
    </td>
  </tr>
</table>

## Main Features

### Administration

- Dashboard with operational and financial summaries
- Customer, employee, driver, and user-account management
- Order review, fulfillment, assignment, delivery, and completion workflow
- Tank-only, purchase-only, direct-sale, stock-in, and mixed fulfillment
- Water source, tanker type, vehicle, region, and district management
- Purchase creation, editing, supplier payment, partial payment, and refunds
- Supplier payables and customer debt tracking
- Company accounts, payment methods, payments, and account transfers
- Fuel, maintenance, salary, and business expense management
- Search, filters, status tracking, printable documents, and reports

### Customer Portal

- Submit and track water orders
- View order status and delivery information
- Review balances and customer debts
- Submit payment requests
- Receive order and payment notifications

### Driver Portal

- View assigned deliveries
- Access customer and route information
- Update delivery progress
- Record delivery confirmation and related details

## Fulfillment and Inventory Rules

| Movement | Meaning |
|---|---|
| **Sold From Tank** | The complete order was supplied from existing tank stock. |
| **Direct Sold** | The complete order was purchased from a supplier and delivered directly to the customer. |
| **Stock In** | Water was purchased for storage and added to tank inventory. |
| **Mixed** | One order used both existing tank stock and a supplier purchase. |

## Technology Stack

| Layer | Technology |
|---|---|
| Backend | PHP with PDO |
| Database | MySQL / MariaDB |
| Frontend | HTML, CSS, and vanilla JavaScript |
| PDF documents | Dompdf |
| Local environment | XAMPP |
| Mobile wrapper | Flutter WebView |

## Requirements

- PHP 8.0 or newer
- MySQL 8.0+ or a compatible MariaDB version
- Apache with `mod_rewrite` enabled
- Composer
- XAMPP recommended for local Windows development
- Flutter SDK only if the mobile wrapper will be used

## Local Installation

1. Clone or copy the project into the XAMPP web directory:

   ```powershell
   cd C:\xampp\htdocs
   git clone <repository-url> biyo-system
   cd biyo-system
   ```

2. Install PHP dependencies:

   ```powershell
   composer install
   ```

3. Start **Apache** and **MySQL** from the XAMPP Control Panel.

4. Open phpMyAdmin and create an empty database named:

   ```text
   biyo_tanker_system
   ```

5. Select that database, then import:

   ```text
   database/migration_001_clean.sql
   ```

   The migration is hosting-safe: it does not drop, create, or select a
   database. It creates the 29 tables used by the application and inserts only
   essential master data.

6. The local XAMPP defaults are already configured. On a hosted server, provide
   the connection through environment variables:

   ```text
   DB_HOST=your-database-host
   DB_USER=your-database-user
   DB_PASS=your-database-password
   DB_NAME=your-database-name
   ```

7. Open the application:

   ```text
   http://localhost/biyo-system/
   ```

8. Sign in with the temporary administrator account:

   ```text
   Email:    admin@biyo.local
   Password: ChangeMe@2026!
   ```

   > [!IMPORTANT]
   > Change the temporary administrator password immediately after the first
   > login, especially before exposing the application to the internet.

## Mobile WebView

The Flutter wrapper is located in [`web_view`](web_view).

For an Android emulator:

```powershell
cd web_view
flutter pub get
flutter run
```

The emulator uses:

```text
http://10.0.2.2/biyo-system/
```

For a physical phone, connect the phone and computer to the same Wi-Fi network,
then provide the computer's local IPv4 address:

```powershell
flutter run --dart-define=BIYO_BASE_URL=http://192.168.1.20/biyo-system/
```

Replace `192.168.1.20` with the computer's actual IPv4 address.

## Project Structure

```text
biyo-system/
├── admin/          Administration pages and workflows
├── assets/         Stylesheets, JavaScript, images, and branding
├── auth/           Authentication pages and handlers
├── config/         Database and application configuration
├── customer/       Customer dashboard and order features
├── database/       Database schema and clean installation SQL
├── driver/         Driver dashboard and delivery workflows
├── includes/       Shared services, domain logic, and UI components
├── integrations/   External-service integrations
├── landing/        Public-facing pages
├── vendor/         Composer dependencies
├── web_view/       Flutter mobile WebView wrapper
├── composer.json   PHP dependency definition
└── index.php       Application entry point
```

## Business Validation

The system applies validation in both the interface and backend, including:

- Quantities must be whole numbers within the permitted minimum
- Money values support decimals and cannot be negative
- Supplier payments cannot exceed the related purchase balance
- Payment methods are required only when an amount is being paid
- Partial payments remain payable until the balance is cleared
- Purchase reductions reconcile excess supplier payments to the original account
- Inventory movement labels follow the fulfillment source

## Production Checklist

Before deploying publicly:

- Move database credentials to environment variables
- Replace all seeded credentials and use strong passwords
- Enable HTTPS
- Disable detailed PHP errors in production
- Restrict database privileges to the application database
- Configure automated database and uploaded-file backups
- Review payment integration credentials and callback security
- Test every role on desktop and mobile

## Troubleshooting

### Database connection error

Confirm that MySQL is running and that the credentials in
`config/database.php` match the local server.

### Page not found

Confirm the project folder is named `biyo-system`, Apache is running, and the
project is inside `C:\xampp\htdocs`.

### Composer classes are missing

Run:

```powershell
composer install
```

### Mobile app cannot reach localhost

Use `10.0.2.2` on the Android emulator. On a physical device, use the
computer's LAN IP and allow Apache through the Windows firewall.

## Contributing

1. Create a feature branch.
2. Keep changes focused and preserve existing business rules.
3. Validate PHP syntax and test the affected role workflows.
4. Test responsive layouts on desktop and mobile.
5. Submit a pull request with a clear description and screenshots when the UI changes.

## License

This project is released under the [MIT License](LICENSE).

Copyright © 2026 abdinasiir600s.

---

<div align="center">
  <strong>Sahal Water Delivery</strong><br>
  Reliable operations from water source to customer delivery.
</div>
