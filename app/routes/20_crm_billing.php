<?php
declare(strict_types=1);

use App\Controllers\Crm\DocumentController;
use App\Controllers\Crm\ProductController;

/** @var App\Core\Router $router */

$t = ['auth', 'tenant'];

// ---------------------------------------------------------------- Προϊόντα / υπηρεσίες
$router->get('/crm/products', [ProductController::class, 'index'], [...$t, 'can:crm.products.view,crm.products.manage']);
$router->get('/crm/products/create', [ProductController::class, 'create'], [...$t, 'can:crm.products.manage']);
$router->post('/crm/products', [ProductController::class, 'store'], [...$t, 'can:crm.products.manage']);
$router->get('/crm/products/{id}/edit', [ProductController::class, 'edit'], [...$t, 'can:crm.products.manage']);
$router->post('/crm/products/{id}', [ProductController::class, 'update'], [...$t, 'can:crm.products.manage']);
$router->post('/crm/products/{id}/toggle', [ProductController::class, 'toggle'], [...$t, 'can:crm.products.manage']);
$router->post('/crm/products/{id}/delete', [ProductController::class, 'destroy'], [...$t, 'can:crm.products.manage']);

// ---------------------------------------------------------------- Προσφορές & τιμολόγια
// Ο DocumentController βρίσκει τον τύπο (quote|invoice) από το path (/crm/quotes | /crm/invoices).
foreach (['quotes', 'invoices'] as $docs) {
    $p = "crm.{$docs}";
    $router->get("/crm/{$docs}", [DocumentController::class, 'index'], [...$t, "can:{$p}.view"]);
    $router->get("/crm/{$docs}/export", [DocumentController::class, 'export'], [...$t, "can:{$p}.export"]);
    $router->get("/crm/{$docs}/create", [DocumentController::class, 'create'], [...$t, "can:{$p}.create"]);
    $router->post("/crm/{$docs}", [DocumentController::class, 'store'], [...$t, "can:{$p}.create"]);
    $router->get("/crm/{$docs}/{id}", [DocumentController::class, 'show'], [...$t, "can:{$p}.view"]);
    $router->get("/crm/{$docs}/{id}/edit", [DocumentController::class, 'edit'], [...$t, "can:{$p}.edit"]);
    $router->post("/crm/{$docs}/{id}", [DocumentController::class, 'update'], [...$t, "can:{$p}.edit"]);
    // Το status ελέγχει δικαίωμα ανά ενέργεια (send/approve/issue/cancel) μέσα στον controller
    $router->post("/crm/{$docs}/{id}/status", [DocumentController::class, 'status'], [...$t, "can:{$p}.view"]);
    $router->post("/crm/{$docs}/{id}/duplicate", [DocumentController::class, 'duplicate'], [...$t, "can:{$p}.create"]);
    $router->post("/crm/{$docs}/{id}/delete", [DocumentController::class, 'destroy'], [...$t, "can:{$p}.delete"]);
}
$router->post('/crm/quotes/{id}/convert', [DocumentController::class, 'convert'], [...$t, 'can:crm.quotes.convert']);
$router->post('/crm/invoices/{id}/payment', [DocumentController::class, 'payment'], [...$t, 'can:crm.invoices.payments']);

// ---------------------------------------------------------------- Ρυθμίσεις τιμολόγησης
$router->get('/crm/billing/settings', [App\Controllers\Crm\BillingSettingsController::class, 'index'], [...$t, 'can:crm.billing.customize']);
$router->post('/crm/billing/settings', [App\Controllers\Crm\BillingSettingsController::class, 'save'], [...$t, 'can:crm.billing.customize']);
