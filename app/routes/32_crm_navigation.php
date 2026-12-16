<?php
declare(strict_types=1);

use App\Controllers\Crm\NavPrefsController;

/** @var App\Core\Router $router */

// Πλοήγηση & καρτέλες: ρυθμίσεις ανά οργανισμό, ρόλο, χρήστη
$cz = ['auth', 'tenant', 'can:crm.customize'];
$router->get('/crm/navigation', [NavPrefsController::class, 'index'], $cz);
$router->post('/crm/navigation', [NavPrefsController::class, 'save'], $cz);
$router->post('/crm/navigation/reset', [NavPrefsController::class, 'reset'], $cz);

// Προσωπική επιλογή του χρήστη (από το μενού της γραμμής καρτελών)
$router->post('/crm/navigation/mine', [NavPrefsController::class, 'mine'], ['auth', 'tenant']);

// Menu builder: ανά οργανισμό / ρόλο / χρήστη (org.menu) και «Το μενού μου» (όλοι)
$router->get('/crm/menu', [App\Controllers\Crm\MenuBuilderController::class, 'index'], ['auth', 'tenant']);
$router->post('/crm/menu', [App\Controllers\Crm\MenuBuilderController::class, 'save'], ['auth', 'tenant']);
$router->post('/crm/menu/reset', [App\Controllers\Crm\MenuBuilderController::class, 'reset'], ['auth', 'tenant']);

// Αναζήτηση πελάτη (πελάτες / υποκαταστήματα / χώροι): ρυθμίσεις ανά οργανισμό
$router->get('/crm/search-settings', [App\Controllers\Crm\SearchSettingsController::class, 'index'], $cz);
$router->post('/crm/search-settings', [App\Controllers\Crm\SearchSettingsController::class, 'save'], $cz);
