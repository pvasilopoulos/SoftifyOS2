<?php
declare(strict_types=1);

use App\Controllers\Crm\BranchController;

/** @var App\Core\Router $router */

// Υποκαταστήματα πελατών και χώροι (δικαιώματα του πελάτη)
$t = ['auth', 'tenant'];
$view = [...$t, 'can:crm.companies.view'];
$edit = [...$t, 'can:crm.companies.edit'];

$router->get('/crm/branches', [BranchController::class, 'index'], $view);
$router->get('/crm/companies/{id}/branches', [BranchController::class, 'forCompany'], $view);
$router->get('/crm/companies/{id}/branches/create', [BranchController::class, 'create'], $edit);
$router->post('/crm/companies/{id}/branches', [BranchController::class, 'store'], $edit);
$router->get('/crm/branches/{id}', [BranchController::class, 'show'], $view);
$router->get('/crm/branches/{id}/edit', [BranchController::class, 'edit'], $edit);
$router->post('/crm/branches/{id}', [BranchController::class, 'update'], $edit);
$router->post('/crm/branches/{id}/delete', [BranchController::class, 'destroy'], $edit);
$router->post('/crm/branches/{id}/spaces', [BranchController::class, 'storeSpace'], $edit);
$router->post('/crm/branches/{id}/spaces/order', [BranchController::class, 'reorderSpaces'], $edit);
$router->post('/crm/spaces/{id}', [BranchController::class, 'updateSpace'], $edit);
$router->post('/crm/spaces/{id}/delete', [BranchController::class, 'destroySpace'], $edit);
