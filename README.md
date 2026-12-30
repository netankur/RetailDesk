# RetailDesk — MSME Shop Management, Inventory & POS Billing System

API-first MSME Shop Management, Inventory & POS Billing System built with **Core PHP 8.2+**, **MySQL 8+**, **PDO**, **Bootstrap 5 (Sandstone)**, **JavaScript ES6+**, **Chart.js**, and **FPDF**.

---

## Quick Start & Installation

1. **Configure environment**
   ```bash
   cp .env.example .env
   ```
   Update `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env`.

2. **Import database**
   - **With sample data:** import `database/database.sql`
   - **Clean install (tables + Super Admin only):** import `database/database_clean.sql`
   ```bash
   mysql -u root -p < database/database_clean.sql
   ```

3. **Run local server**
   ```bash
   php -S localhost:8000 -t public
   ```

4. **Default Login Accounts**
   - **Super Admin:** `admin@msmeshop.local` / `password`
   - **Cashier (sample DB only):** `cashier@msmeshop.local` / `password`

   > **Important:** Change the default password immediately after first login.

---

## User Guide

### 1. Dashboard
- View real-time KPIs: Today's Sales, Today's Invoices, Gross Profit, Today's Purchases, Low Stock, and Out of Stock.
- Track the 14-day sales trend chart, recent sales, and low-stock alerts.

### 2. POS Billing (`/pos`)
- **Add Items:** Click any product card, search by name/SKU, scan with a USB barcode scanner, or click the **Camera** icon to scan with your device camera.
- **Discounts & Payments:** Apply bill-level fixed (`₹`) or percentage (`%`) discounts, select a customer (or Walk-in Customer), choose payment method (Cash, UPI, Card, Bank Transfer), and enter paid amount to see change/due.
- **Hold & Resume:** Pause a bill with **Hold** and restore it later with **Resume**.
- **Print Receipt:** Print 58mm, 80mm thermal receipts or A4 invoices.

### 3. Mobile Barcode Scanner Sync (`/scanner`)
- Log in on your **PC** (`/pos`) and on your **Mobile** (`/scanner`) using the **same user account**.
- Tap **Start Camera** on your phone and scan barcodes. Every scanned item is automatically synced and added to your PC POS cart in real time.

### 4. Products, Categories & Inventory
- **Categories:** Create parent/child categories with descriptions and active status.
- **Products:** Manage SKU, barcodes, purchase/selling/MRP prices, GST %, units, and opening stock. Click any product row to view its details, purchase history, and stock movement history.
- **Inventory:** View total stock valuation, filter low/out-of-stock items, and perform manual Stock In/Out adjustments.

### 5. Purchases, Suppliers & Customers
- **Purchases:** Record supplier purchase invoices with multiple items; stock and supplier payables update automatically. Click any purchase row to view full item and payment details.
- **Customers & Suppliers:** Track contact info, GSTIN, total purchases, and outstanding balances.

### 6. Payments, Expenses & Reports
- **Payments:** Record customer receipts and supplier payments.
- **Expenses:** Track daily shop expenses by category and reverse entries if needed.
- **Reports:** Consolidated report viewer for Profit & Loss, Sales, Purchases, Inventory, Expenses, Payments, Customers, and Suppliers with **PDF (FPDF)** and **Excel (CSV)** export.

### 7. Users, Roles & Settings
- **Users & Roles:** Super Admin can create/edit/delete users and configure **Role-Wise Module Permissions** (View, Add, Edit, Delete per module).
- **Settings:** Configure shop name, address, phone, GSTIN, currency, invoice prefix, receipt footer, and upload a **Shop Logo** (shown in the sidebar menu and printed bills).

---

## REST API (`/api/v1`)

All endpoints return JSON: `{ "success": true, "message": "...", "data": {} }`.

| Module | Endpoints |
|--------|-----------|
| Auth | `POST /auth/login`, `POST /auth/logout`, `GET /auth/me`, `POST /auth/change-password` |
| Dashboard | `GET /dashboard` |
| Categories | `GET /categories`, `POST /categories`, `GET /categories/{id}`, `PUT /categories/{id}`, `DELETE /categories/{id}` |
| Products | `GET /products`, `POST /products`, `GET /products/{id}`, `PUT /products/{id}`, `DELETE /products/{id}`, `GET /products/barcode/{barcode}` |
| Inventory | `GET /inventory`, `GET /inventory/movements`, `POST /inventory/adjustment` |
| Customers | `GET /customers`, `POST /customers`, `PUT /customers/{id}`, `DELETE /customers/{id}` |
| Suppliers | `GET /suppliers`, `POST /suppliers`, `PUT /suppliers/{id}`, `DELETE /suppliers/{id}` |
| Purchases | `GET /purchases`, `POST /purchases`, `GET /purchases/{id}` |
| Sales | `GET /sales`, `POST /sales`, `GET /sales/{id}`, `POST /sales/{id}/return` |
| POS Hold & Sync | `GET /pos/held`, `POST /pos/held`, `DELETE /pos/held/{id}`, `POST /pos/scan-push`, `GET /pos/scan-poll` |
| Payments | `GET /payments`, `POST /payments` |
| Expenses | `GET /expense-categories`, `GET /expenses`, `POST /expenses`, `PUT /expenses/{id}`, `POST /expenses/{id}/reverse` |
| Reports | `GET /reports/sales`, `GET /reports/profit`, `GET /reports/inventory`, `GET /reports/module`, `GET /reports/export` |
| Users & Roles | `GET /users`, `POST /users`, `PUT /users/{id}`, `DELETE /users/{id}`, `GET /roles`, `GET /roles/{id}/permissions`, `PUT /roles/{id}/permissions` |
| Settings | `GET /settings`, `POST /settings`, `POST /settings/logo` |
