<?php
declare(strict_types=1);

use App\Controllers\UploadSettingsController;

/** @var App\Core\Router $router */

// Ρυθμίσεις → Αρχεία & ανεβάσματα (γενικά: settings.*, οργανισμός: org.settings)
$router->get('/settings/uploads', [UploadSettingsController::class, 'index'], ['auth', 'can:settings.view,org.settings']);
$router->post('/settings/uploads', [UploadSettingsController::class, 'saveGlobal'], ['auth', 'can:settings.edit']);
$router->post('/settings/uploads/organization', [UploadSettingsController::class, 'saveTenant'], ['auth', 'tenant', 'can:org.settings']);
