<?php
declare(strict_types=1);

use App\Controllers\PasswordResetController as R;
use App\Controllers\SystemAdminController as S;

/** @var App\Core\Router $router */

// «Ξεχάσατε τον κωδικό;» και ορισμός κωδικού από σύνδεσμο email (επαναφορά / πρόσκληση)
$router->get('/forgot-password', [R::class, 'showForgot'], ['guest']);
$router->post('/forgot-password', [R::class, 'sendForgot'], ['guest']);
$router->get('/reset-password/{token}', [R::class, 'showReset']);
$router->post('/reset-password/{token}', [R::class, 'reset']);

// Ρυθμίσεις → Αποστολή email
$router->get('/settings/mail', [S::class, 'mail'], ['auth', 'can:settings.view']);
$router->post('/settings/mail', [S::class, 'saveMail'], ['auth', 'can:settings.edit']);
$router->post('/settings/mail/test', [S::class, 'testMail'], ['auth', 'can:settings.edit']);

// Ρυθμίσεις → Ενότητες του οργανισμού
$router->get('/settings/modules', [S::class, 'modules'], ['auth', 'tenant', 'can:org.settings']);
$router->post('/settings/modules', [S::class, 'saveModules'], ['auth', 'tenant', 'can:org.settings']);

// Ρυθμίσεις → Εισαγωγή (με προεπισκόπηση αλλαγών)
$router->get('/settings/import', [S::class, 'import'], ['auth', 'can:settings.edit']);
$router->post('/settings/import', [S::class, 'upload'], ['auth', 'can:settings.edit']);
$router->post('/settings/import/apply', [S::class, 'applyImport'], ['auth', 'can:settings.edit']);

// Ρυθμίσεις → Κατάσταση συστήματος
$router->get('/settings/status', [S::class, 'status'], ['auth', 'can:settings.view']);
