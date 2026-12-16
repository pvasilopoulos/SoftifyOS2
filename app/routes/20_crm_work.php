<?php
declare(strict_types=1);

use App\Controllers\Crm\ActivityController;
use App\Controllers\Crm\DashboardController as CrmDashboardController;
use App\Controllers\Crm\ReportController;

/** @var App\Core\Router $router */

$t = ['auth', 'tenant'];

// Πίνακας ελέγχου CRM
$router->get('/crm', [CrmDashboardController::class, 'index'], [...$t, 'can:crm.dashboard']);

// Δραστηριότητες (λίστα / επεξεργασία) — store/toggle/delete ορίζονται στο 10_crm_core.php
$router->get('/crm/activities', [ActivityController::class, 'index'], [...$t, 'can:crm.activities.view']);
$router->get('/crm/activities/{id}/edit', [ActivityController::class, 'edit'], [...$t, 'can:crm.activities.edit']);
$router->post('/crm/activities/{id}/reschedule', [ActivityController::class, 'reschedule'], [...$t, 'can:crm.activities.edit']);
$router->post('/crm/activities/{id}', [ActivityController::class, 'update'], [...$t, 'can:crm.activities.edit']);

// Ημερολόγιο
$router->get('/crm/calendar', [ActivityController::class, 'calendar'], [...$t, 'can:crm.activities.view']);
$router->get('/crm/calendar/feed', [ActivityController::class, 'feed'], [...$t, 'can:crm.activities.view']);

// Αναφορές
$router->get('/crm/reports', [ReportController::class, 'index'], [...$t, 'can:crm.reports.view']);
$router->get('/crm/reports/export', [ReportController::class, 'export'], [...$t, 'can:crm.reports.view']);
