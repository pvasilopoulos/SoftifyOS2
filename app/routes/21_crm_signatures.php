<?php
declare(strict_types=1);

use App\Controllers\Crm\SignatureController;

/** @var App\Core\Router $router */

$t = ['auth', 'tenant'];

// Υπογραφές σε παραστατικά (προσφορές, τιμολόγια και κάθε μελλοντικό τύπο του crm_documents).
// Το /void πριν από το /{entity}/{id}: το router κρατά την πρώτη αντιστοιχία.
$router->get('/crm/signatures/{id}/image', [SignatureController::class, 'image'], $t);
$router->post('/crm/signatures/{id}/void', [SignatureController::class, 'void'], [...$t, 'can:crm.documents.sign']);
$router->post('/crm/signatures/{entity}/{id}', [SignatureController::class, 'store'], [...$t, 'can:crm.documents.sign']);
