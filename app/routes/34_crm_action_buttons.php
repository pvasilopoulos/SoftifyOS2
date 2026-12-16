<?php
declare(strict_types=1);

use App\Controllers\Crm\ActionButtonController;

/** @var App\Core\Router $router */

// Κουμπιά ενεργειών: ρυθμίσεις (crm.customize) και εκτέλεση από τη σελίδα εγγραφής (έλεγχος ανά κουμπί/εγγραφή)
$a = ['auth', 'tenant', 'can:crm.customize'];
$router->get('/crm/action-buttons', [ActionButtonController::class, 'index'], $a);
$router->get('/crm/action-buttons/create', [ActionButtonController::class, 'create'], $a);
$router->post('/crm/action-buttons', [ActionButtonController::class, 'store'], $a);
$router->get('/crm/action-buttons/{id}/edit', [ActionButtonController::class, 'edit'], $a);
$router->post('/crm/action-buttons/{id}', [ActionButtonController::class, 'update'], $a);
$router->post('/crm/action-buttons/{id}/toggle', [ActionButtonController::class, 'toggle'], $a);
$router->post('/crm/action-buttons/{id}/duplicate', [ActionButtonController::class, 'duplicate'], $a);
$router->post('/crm/action-buttons/{id}/move', [ActionButtonController::class, 'move'], $a);
$router->post('/crm/action-buttons/{id}/delete', [ActionButtonController::class, 'destroy'], $a);
$router->post('/crm/action-buttons/{id}/run', [ActionButtonController::class, 'run'], ['auth', 'tenant']);
