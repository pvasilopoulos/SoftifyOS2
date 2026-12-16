<?php
declare(strict_types=1);

use App\Controllers\OrganizationController;
use App\Controllers\TenantController;

/** @var App\Core\Router $router */

// Οργανισμοί του χρήστη: επιλογή / εναλλαγή / δημιουργία
$router->get('/organizations', [OrganizationController::class, 'select'], ['auth']);
$router->post('/organizations/switch', [OrganizationController::class, 'switch'], ['auth']);
$router->post('/organizations', [OrganizationController::class, 'create'], ['auth']);

// Τρέχων οργανισμός: στοιχεία & μέλη
$router->get('/organization', [OrganizationController::class, 'show'], ['auth', 'tenant', 'can:org.settings,org.members']);
$router->post('/organization', [OrganizationController::class, 'update'], ['auth', 'tenant', 'can:org.settings']);
$router->post('/organization/members', [OrganizationController::class, 'addMember'], ['auth', 'tenant', 'can:org.members']);
$router->post('/organization/members/{id}', [OrganizationController::class, 'updateMember'], ['auth', 'tenant', 'can:org.members']);
$router->post('/organization/members/{id}/remove', [OrganizationController::class, 'removeMember'], ['auth', 'tenant', 'can:org.members']);

// Πλατφόρμα: όλοι οι οργανισμοί
$router->get('/tenants', [TenantController::class, 'index'], ['auth', 'can:tenants.view']);
$router->post('/tenants', [TenantController::class, 'store'], ['auth', 'can:tenants.manage']);
$router->get('/tenants/{id}', [TenantController::class, 'show'], ['auth', 'can:tenants.view']);
$router->post('/tenants/{id}', [TenantController::class, 'update'], ['auth', 'can:tenants.manage']);
$router->post('/tenants/{id}/status', [TenantController::class, 'toggleStatus'], ['auth', 'can:tenants.manage']);
$router->post('/tenants/{id}/delete', [TenantController::class, 'destroy'], ['auth', 'can:tenants.manage']);
$router->post('/tenants/{id}/members', [TenantController::class, 'addMember'], ['auth', 'can:tenants.manage']);
$router->post('/tenants/{id}/members/{uid}/remove', [TenantController::class, 'removeMember'], ['auth', 'can:tenants.manage']);
$router->post('/tenants/{id}/enter', [TenantController::class, 'enter'], ['auth', 'can:tenants.access_all']);
