<?php
declare(strict_types=1);

use App\Controllers\AppearanceController as A;
use App\Controllers\PreferencesController as P;

/** @var App\Core\Router $router */

// Ρυθμίσεις → Εμφάνιση & περιοχή (πλατφόρμα: settings.*, οργανισμός: org.settings)
$router->get('/settings/appearance', [A::class, 'index'], ['auth', 'can:settings.view,org.settings']);
$router->post('/settings/appearance', [A::class, 'savePlatform'], ['auth', 'can:settings.edit']);
$router->post('/settings/appearance/organization', [A::class, 'saveOrg'], ['auth', 'tenant', 'can:org.settings']);

// Λογότυπα / favicon (δημόσια, και για τη σελίδα σύνδεσης)
$router->get('/branding/{file}', [A::class, 'file']);

// Προσωπικές προτιμήσεις κάθε χρήστη
$router->get('/preferences', [P::class, 'index'], ['auth']);
$router->post('/preferences', [P::class, 'save'], ['auth']);
$router->post('/preferences/theme', [P::class, 'theme'], ['auth']);
