<?php
declare(strict_types=1);

use App\Controllers\Crm\RegistryController;

/** @var App\Core\Router $router */

// ΑΑΔΕ & ΓΕΜΗ: άντληση στοιχείων πελατών
$t = ['auth', 'tenant'];
$router->get('/crm/registry/settings', [RegistryController::class, 'settings'], [...$t, 'can:crm.customize']);
$router->post('/crm/registry/settings', [RegistryController::class, 'saveSettings'], [...$t, 'can:crm.customize']);
$router->post('/crm/registry/test', [RegistryController::class, 'test'], [...$t, 'can:crm.customize']);
$router->get('/crm/registry/lookup', [RegistryController::class, 'lookup'], [...$t, 'can:crm.companies.create,crm.companies.edit']);

$edit = [...$t, 'can:crm.companies.edit'];
$router->get('/crm/companies/{id}/registry', [RegistryController::class, 'compare'], $edit);
$router->post('/crm/companies/{id}/registry', [RegistryController::class, 'applyOne'], $edit);
$router->get('/crm/registry/bulk', [RegistryController::class, 'bulk'], $edit);
$router->post('/crm/registry/bulk', [RegistryController::class, 'startBulk'], $edit);
$router->get('/crm/registry/jobs/{id}', [RegistryController::class, 'job'], $edit);
$router->post('/crm/registry/jobs/{id}/step', [RegistryController::class, 'step'], $edit);
$router->post('/crm/registry/jobs/{id}/cancel', [RegistryController::class, 'cancel'], $edit);
