<?php
declare(strict_types=1);

use App\Controllers\Crm\CompanyController;
use App\Controllers\Crm\DealController;

/** @var App\Core\Router $router */

$t = ['auth', 'tenant'];

// Εταιρείες
$router->get('/crm/companies', [CompanyController::class, 'index'], [...$t, 'can:crm.companies.view']);
$router->get('/crm/companies/create', [CompanyController::class, 'create'], [...$t, 'can:crm.companies.create']);
$router->post('/crm/companies', [CompanyController::class, 'store'], [...$t, 'can:crm.companies.create']);
$router->get('/crm/companies/export', [CompanyController::class, 'export'], [...$t, 'can:crm.companies.export']);
$router->get('/crm/companies/{id}', [CompanyController::class, 'show'], [...$t, 'can:crm.companies.view']);
$router->get('/crm/companies/{id}/edit', [CompanyController::class, 'edit'], [...$t, 'can:crm.companies.edit']);
$router->post('/crm/companies/{id}', [CompanyController::class, 'update'], [...$t, 'can:crm.companies.edit']);
$router->post('/crm/companies/{id}/delete', [CompanyController::class, 'destroy'], [...$t, 'can:crm.companies.delete']);

// Ευκαιρίες (pipeline)
$router->get('/crm/deals', [DealController::class, 'board'], [...$t, 'can:crm.deals.view']);
$router->get('/crm/deals/list', [DealController::class, 'index'], [...$t, 'can:crm.deals.view']);
$router->get('/crm/deals/export', [DealController::class, 'export'], [...$t, 'can:crm.deals.export']);
$router->get('/crm/deals/create', [DealController::class, 'create'], [...$t, 'can:crm.deals.create']);
$router->post('/crm/deals', [DealController::class, 'store'], [...$t, 'can:crm.deals.create']);
$router->get('/crm/deals/{id}', [DealController::class, 'show'], [...$t, 'can:crm.deals.view']);
$router->get('/crm/deals/{id}/edit', [DealController::class, 'edit'], [...$t, 'can:crm.deals.edit']);
$router->post('/crm/deals/{id}', [DealController::class, 'update'], [...$t, 'can:crm.deals.edit']);
$router->post('/crm/deals/{id}/move', [DealController::class, 'move'], [...$t, 'can:crm.deals.edit']);
$router->post('/crm/deals/{id}/won', [DealController::class, 'won'], [...$t, 'can:crm.deals.edit']);
$router->post('/crm/deals/{id}/lost', [DealController::class, 'lost'], [...$t, 'can:crm.deals.edit']);
$router->post('/crm/deals/{id}/reopen', [DealController::class, 'reopen'], [...$t, 'can:crm.deals.edit']);
$router->post('/crm/deals/{id}/delete', [DealController::class, 'destroy'], [...$t, 'can:crm.deals.delete']);
