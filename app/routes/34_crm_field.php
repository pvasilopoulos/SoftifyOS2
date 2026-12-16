<?php
declare(strict_types=1);

use App\Controllers\Crm\FieldController;

/** @var App\Core\Router $router */

// Εφαρμογή επισκέψεων για κινητό (PWA)
$f = ['auth', 'tenant', 'can:crm.visits'];
$router->get('/field', [FieldController::class, 'app'], $f);
$router->get('/field/data', [FieldController::class, 'data'], $f);
$router->get('/field/places', [FieldController::class, 'places'], $f);
$router->post('/field/sync', [FieldController::class, 'sync'], $f);
$router->get('/field/manifest', [FieldController::class, 'manifest'], ['auth']);
$router->get('/field/sw', [FieldController::class, 'serviceWorker']);

// Φωτογραφίες / υπογραφές και λίστα επισκέψεων (διαχείριση)
$v = ['auth', 'tenant', 'can:crm.visits,crm.activities.view'];
$router->get('/field/photo/{id}', [FieldController::class, 'photo'], $v);
$router->get('/field/signature/{id}', [FieldController::class, 'signature'], $v);
$router->get('/crm/visits', [FieldController::class, 'index'], $v);
