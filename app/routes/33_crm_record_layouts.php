<?php
declare(strict_types=1);

use App\Controllers\Crm\RecordLayoutController;

/** @var App\Core\Router $router */

// Διατάξεις σελίδας εγγραφής (ο έλεγχος δικαιώματος γίνεται ανά οντότητα στον controller)
$a = ['auth', 'tenant'];
$router->get('/crm/record-layouts', [RecordLayoutController::class, 'index'], ['auth', 'tenant', 'can:crm.customize']);
$router->get('/crm/record-layouts/{entity}/related', [RecordLayoutController::class, 'related'], $a);
$router->post('/crm/record-layouts/{entity}', [RecordLayoutController::class, 'store'], $a);
$router->post('/crm/record-layouts/{entity}/select', [RecordLayoutController::class, 'select'], $a);
$router->post('/crm/record-layouts/{entity}/{id}', [RecordLayoutController::class, 'update'], $a);
$router->post('/crm/record-layouts/{entity}/{id}/delete', [RecordLayoutController::class, 'destroy'], $a);
$router->post('/crm/record-layouts/{entity}/{id}/default', [RecordLayoutController::class, 'toggleDefault'], $a);
