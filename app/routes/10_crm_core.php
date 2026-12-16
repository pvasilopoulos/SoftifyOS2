<?php
declare(strict_types=1);

use App\Controllers\Crm\ActivityController;
use App\Controllers\Crm\ContactController;
use App\Controllers\Crm\LookupController;

/** @var App\Core\Router $router */

$t = ['auth', 'tenant'];

// Επαφές
$router->get('/crm/contacts', [ContactController::class, 'index'], [...$t, 'can:crm.contacts.view']);
$router->get('/crm/contacts/create', [ContactController::class, 'create'], [...$t, 'can:crm.contacts.create']);
$router->post('/crm/contacts', [ContactController::class, 'store'], [...$t, 'can:crm.contacts.create']);
$router->get('/crm/contacts/export', [ContactController::class, 'export'], [...$t, 'can:crm.contacts.export']);
$router->get('/crm/contacts/import', [ContactController::class, 'importForm'], [...$t, 'can:crm.contacts.import']);
$router->post('/crm/contacts/import', [ContactController::class, 'import'], [...$t, 'can:crm.contacts.import']);
$router->post('/crm/contacts/bulk', [ContactController::class, 'bulk'], [...$t, 'can:crm.contacts.edit,crm.contacts.delete']);
$router->get('/crm/contacts/{id}', [ContactController::class, 'show'], [...$t, 'can:crm.contacts.view']);
$router->get('/crm/contacts/{id}/edit', [ContactController::class, 'edit'], [...$t, 'can:crm.contacts.edit']);
$router->post('/crm/contacts/{id}', [ContactController::class, 'update'], [...$t, 'can:crm.contacts.edit']);
$router->post('/crm/contacts/{id}/delete', [ContactController::class, 'destroy'], [...$t, 'can:crm.contacts.delete']);

// Δραστηριότητες (κοινό panel) — οι σελίδες λίστας/ημερολογίου ορίζονται στο 20_crm_activities.php
$router->post('/crm/activities', [ActivityController::class, 'store'], [...$t, 'can:crm.activities.create']);
$router->post('/crm/activities/{id}/toggle', [ActivityController::class, 'toggle'], [...$t, 'can:crm.activities.edit']);
$router->post('/crm/activities/{id}/delete', [ActivityController::class, 'destroy'], [...$t, 'can:crm.activities.delete']);
$router->post('/crm/activities/bulk', [ActivityController::class, 'bulk'], [...$t, 'can:crm.activities.edit,crm.activities.delete']);

// Αναζήτηση για comboboxes
$router->get('/crm/lookup/{type}', [LookupController::class, 'search'], [...$t]);
