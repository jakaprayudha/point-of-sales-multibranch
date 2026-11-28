<?php
declare(strict_types=1);

// JOINNER_CONFIG dapat menunjuk file konfigurasi lain (misalnya untuk database pengujian).
$configFile = getenv('JOINNER_CONFIG') ?: __DIR__ . '/../config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Konfigurasi belum tersedia. Salin config/config.example.php menjadi config/config.php.');
}
$GLOBALS['config'] = require $configFile;

error_reporting(E_ALL);
ini_set('display_errors', $GLOBALS['config']['debug'] ? '1' : '0');
ini_set('log_errors', '1');
// Log error aplikasi di storage/logs (di luar public_html), bukan log bersama milik hosting.
$errorLog = (string) ($GLOBALS['config']['error_log_file'] ?? '') ?: __DIR__ . '/../storage/logs/php-error.log';
if (!is_dir(dirname($errorLog))) {
    @mkdir(dirname($errorLog), 0750, true);
}
if (is_dir(dirname($errorLog)) && is_writable(dirname($errorLog))) {
    ini_set('error_log', $errorLog);
}
date_default_timezone_set('Asia/Jakarta');

require __DIR__ . '/helpers.php';
require __DIR__ . '/Lead.php';
require __DIR__ . '/icons.php';
require __DIR__ . '/Mailer.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/Modules.php';
require __DIR__ . '/Platform.php';
require __DIR__ . '/Company.php';
require __DIR__ . '/Pos.php';
require __DIR__ . '/Sales.php';
require __DIR__ . '/Demo.php';
require __DIR__ . '/Barcode.php';
require __DIR__ . '/Catalog.php';
require __DIR__ . '/Settings.php';
require __DIR__ . '/Users.php';
require __DIR__ . '/Stock.php';
require __DIR__ . '/Transfer.php';
require __DIR__ . '/Finance.php';
require __DIR__ . '/Customers.php';
require __DIR__ . '/Pricing.php';
require __DIR__ . '/Purchasing.php';
require __DIR__ . '/Reports.php';
require __DIR__ . '/Export.php';
require __DIR__ . '/Approvals.php';
require __DIR__ . '/DemoTransactions.php';
require __DIR__ . '/Warehouse.php';
require __DIR__ . '/Forecast.php';
require __DIR__ . '/Journal.php';
require __DIR__ . '/Integrations.php';
require __DIR__ . '/System.php';
require __DIR__ . '/Receipt.php';
require __DIR__ . '/Payments.php';
require __DIR__ . '/Totp.php';
require __DIR__ . '/Notifications.php';
require __DIR__ . '/Cache.php';
require __DIR__ . '/Expenses.php';
require __DIR__ . '/Closing.php';
require __DIR__ . '/Import.php';
require __DIR__ . '/Offsite.php';
require __DIR__ . '/Loyalty.php';
require __DIR__ . '/Promotions.php';
require __DIR__ . '/Staff.php';
require __DIR__ . '/Deposits.php';
require __DIR__ . '/Remnants.php';
require __DIR__ . '/Statements.php';
require __DIR__ . '/Messaging.php';
require __DIR__ . '/Merge.php';
require __DIR__ . '/Tax.php';
require __DIR__ . '/Financials.php';
require __DIR__ . '/Consignment.php';
require __DIR__ . '/Sessions.php';
require __DIR__ . '/Digest.php';
require __DIR__ . '/PublicCatalog.php';
require __DIR__ . '/Risk.php';
require __DIR__ . '/StoreCredit.php';
require __DIR__ . '/PphFinal.php';
require __DIR__ . '/QuickApprove.php';
require __DIR__ . '/Board.php';
require __DIR__ . '/Onboarding.php';
require __DIR__ . '/Help.php';
require __DIR__ . '/Archive.php';
require __DIR__ . '/Lang.php';
require __DIR__ . '/BankRecon.php';
require __DIR__ . '/PriceApproval.php';
require __DIR__ . '/Portal.php';
require __DIR__ . '/Rebalance.php';
require __DIR__ . '/CustomerDisplay.php';
require __DIR__ . '/Collect.php';
require __DIR__ . '/Marketplace.php';
require __DIR__ . '/Tailor.php';
require __DIR__ . '/Attendance.php';
require __DIR__ . '/Passkey.php';
require __DIR__ . '/Monitor.php';
require __DIR__ . '/CustomReports.php';
require __DIR__ . '/view_helpers.php';
