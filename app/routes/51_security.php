<?php
declare(strict_types=1);

use App\Controllers\SecurityPolicyController as P;
use App\Controllers\SettingsHistoryController as H;

/** @var App\Core\Router $router */

// Ρυθμίσεις → Πολιτικές ασφαλείας (προβολή: settings.view, αλλαγές: settings.edit)
$router->get('/settings/security-policy', [P::class, 'index'], ['auth', 'can:settings.view']);
$router->post('/settings/security-policy/{section}', [P::class, 'save'], ['auth', 'can:settings.edit']);

// Ρυθμίσεις → Ιστορικό αλλαγών (πλατφόρμα: settings.*, οργανισμός: org.settings)
$router->get('/settings/history', [H::class, 'index'], ['auth', 'can:settings.view,org.settings']);
$router->post('/settings/history/{id}/restore', [H::class, 'restore'], ['auth', 'can:settings.edit,org.settings']);
