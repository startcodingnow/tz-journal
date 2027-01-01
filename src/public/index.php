<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$router = new App\Router();

// Installer
$router->get('/install', ['App\Controllers\InstallController', 'index']);
$router->post('/install', ['App\Controllers\InstallController', 'run']);

// Auth
$router->get('/login', ['App\Controllers\AuthController', 'showLogin']);
$router->post('/login', ['App\Controllers\AuthController', 'login']);
$router->post('/logout', ['App\Controllers\AuthController', 'logout']);
$router->get('/change-password', ['App\Controllers\ChangePasswordController', 'show']);
$router->post('/change-password', ['App\Controllers\ChangePasswordController', 'store']);

// App
$router->get('/', ['App\Controllers\DashboardController', 'index']);
$router->get('/calendar', ['App\Controllers\CalendarController', 'index']);
$router->post('/calendar/day-note', ['App\Controllers\CalendarController', 'storeNote']);
$router->get('/insights', ['App\Controllers\InsightsController', 'index']);
$router->get('/review', ['App\Controllers\ReviewController', 'index']);
$router->post('/review/columns', ['App\Controllers\ReviewController', 'updateColumns']);
$router->get('/projections', ['App\Controllers\ProjectionController', 'index']);
$router->post('/projections', ['App\Controllers\ProjectionController', 'save']);
$router->post('/projections/preview', ['App\Controllers\ProjectionController', 'preview']);
$router->get('/charts', ['App\Controllers\ChartController', 'index']);
$router->get('/charts/bars', ['App\Controllers\ChartController', 'bars']);
$router->get('/charts/trade/{id}', ['App\Controllers\ChartController', 'trade']);
$router->get('/charts/{id}', ['App\Controllers\ChartController', 'show']);
$router->get('/trades', ['App\Controllers\TradeController', 'index']);
$router->get('/trades/new', ['App\Controllers\TradeController', 'create']);
$router->post('/trades', ['App\Controllers\TradeController', 'store']);
$router->post('/trades/bulk-tag', ['App\Controllers\TradeController', 'bulkTag']);
$router->get('/trades/{id}', ['App\Controllers\TradeController', 'show']);
$router->get('/trades/{id}/edit', ['App\Controllers\TradeController', 'edit']);
$router->post('/trades/{id}', ['App\Controllers\TradeController', 'update']);
$router->post('/trades/{id}/delete', ['App\Controllers\TradeController', 'destroy']);
$router->post('/trades/{id}/screenshots/{sid}/delete', ['App\Controllers\TradeController', 'deleteScreenshot']);
$router->get('/screenshots/{file}', ['App\Controllers\TradeController', 'serveScreenshot']);

// Import
$router->get('/import', ['App\Controllers\ImportController', 'index']);
$router->post('/import', ['App\Controllers\ImportController', 'upload']);

// Accounts
$router->get('/accounts', ['App\Controllers\AccountController', 'index']);
$router->get('/accounts/pnl', ['App\Controllers\AccountController', 'pnl']);
$router->post('/accounts/pnl/provider-order', ['App\Controllers\AccountController', 'updateProviderOrder']);
$router->post('/accounts/pnl/columns', ['App\Controllers\AccountController', 'updateColumns']);
$router->post('/accounts/lead-history', ['App\Controllers\AccountController', 'storeLeadHistory']);
$router->post('/accounts/lead-history/{id}', ['App\Controllers\AccountController', 'updateLeadHistory']);
$router->post('/accounts/lead-history/{id}/delete', ['App\Controllers\AccountController', 'deleteLeadHistory']);
$router->get('/accounts/{provider}', ['App\Controllers\AccountController', 'provider']);
$router->post('/accounts', ['App\Controllers\AccountController', 'store']);
$router->post('/accounts/{id}', ['App\Controllers\AccountController', 'update']);
$router->post('/accounts/{id}/toggle-active', ['App\Controllers\AccountController', 'toggleActive']);
$router->post('/accounts/{id}/clear', ['App\Controllers\AccountController', 'clear']);
$router->post('/accounts/{id}/transfers', ['App\Controllers\AccountController', 'storeTransfer']);
$router->post('/accounts/{id}/payouts', ['App\Controllers\AccountController', 'storePayout']);
$router->post('/accounts/{provider}/orders', ['App\Controllers\AccountController', 'storeOrder']);
$router->post('/accounts/orders/{id}/delete', ['App\Controllers\AccountController', 'deleteOrder']);
$router->get('/accounts/{provider}/export', ['App\Controllers\AccountController', 'exportProvider']);
$router->post('/accounts/{id}/transfers/{tid}/delete', ['App\Controllers\AccountController', 'deleteTransfer']);

// Export
$router->get('/export', ['App\Controllers\ExportController', 'index']);
$router->get('/export/journal', ['App\Controllers\ExportController', 'journal']);
$router->get('/export/trades.csv', ['App\Controllers\ExportController', 'tradesCsv']);

// Admin
$router->get('/admin', ['App\Controllers\AdminController', 'index']);
$router->get('/admin/database', ['App\Controllers\AdminController', 'database']);
$router->get('/admin/instruments', ['App\Controllers\AdminController', 'instruments']);
$router->post('/admin/instruments', ['App\Controllers\AdminController', 'storeInstrument']);
$router->get('/admin/instruments/{id}', ['App\Controllers\AdminController', 'editInstrument']);
$router->post('/admin/instruments/{id}', ['App\Controllers\AdminController', 'updateInstrument']);
$router->post('/admin/instruments/{id}/toggle', ['App\Controllers\AdminController', 'toggleInstrument']);
$router->get('/admin/users/new', ['App\Controllers\AdminController', 'createUserForm']);
$router->post('/admin/users', ['App\Controllers\AdminController', 'createUser']);
$router->get('/admin/user/{id}', ['App\Controllers\AdminController', 'userDetail']);
$router->post('/admin/users/{id}/reset', ['App\Controllers\AdminController', 'resetPassword']);
$router->post('/admin/users/{id}/toggle', ['App\Controllers\AdminController', 'toggleActive']);
$router->post('/admin/users/{id}/wipe', ['App\Controllers\AdminController', 'wipeData']);

// Base-path aware dispatch (works at a domain root or in a subfolder).
$uri = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
if ($basePath !== '' && str_starts_with($uri, $basePath)) {
    $uri = substr($uri, strlen($basePath));
}
if ($uri === '') {
    $uri = '/';
}

$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $uri);
