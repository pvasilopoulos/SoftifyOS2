<?php
declare(strict_types=1);

use App\Controllers\M365Controller;
use App\Controllers\MicrosoftAuthController;
use App\Controllers\MicrosoftSettingsController;

/** @var App\Core\Router $router */

// Σύνδεση με Microsoft (OpenID Connect) και επιστροφή OAuth (login ή σύνδεση connector)
$router->get('/auth/microsoft', [MicrosoftAuthController::class, 'start']);
$router->get('/auth/microsoft/callback', [MicrosoftAuthController::class, 'callback']);

// Connector Microsoft 365 (προσωπικός λογαριασμός κάθε χρήστη)
$m = ['auth', 'can:m365.connect,m365.mail,m365.calendar'];
$router->get('/m365', [M365Controller::class, 'index'], $m);
$router->post('/m365/connect', [M365Controller::class, 'connect'], ['auth', 'can:m365.connect']);
$router->post('/m365/disconnect', [M365Controller::class, 'disconnect'], ['auth', 'can:m365.connect']);

// Email (Outlook)
$router->get('/m365/mail', [M365Controller::class, 'mail'], ['auth', 'can:m365.mail']);
$router->get('/m365/mail/read', [M365Controller::class, 'read'], ['auth', 'can:m365.mail']);
$router->get('/m365/mail/compose', [M365Controller::class, 'compose'], ['auth', 'can:m365.mail']);
$router->post('/m365/mail/send', [M365Controller::class, 'send'], ['auth', 'can:m365.mail']);

// Ημερολόγιο (Outlook)
$router->get('/m365/calendar', [M365Controller::class, 'calendar'], ['auth', 'can:m365.calendar']);
$router->post('/m365/calendar', [M365Controller::class, 'createEvent'], ['auth', 'can:m365.calendar']);

// Ρυθμίσεις συστήματος: εφαρμογή Microsoft Entra, σύνδεση και connector
$router->get('/settings/microsoft', [MicrosoftSettingsController::class, 'index'], ['auth', 'can:settings.view']);
$router->post('/settings/microsoft', [MicrosoftSettingsController::class, 'save'], ['auth', 'can:settings.edit']);

// Email: ενέργειες και συνημμένα
$router->post('/m365/mail/action', [M365Controller::class, 'action'], ['auth', 'can:m365.mail']);
$router->get('/m365/mail/attachment', [M365Controller::class, 'attachment'], ['auth', 'can:m365.mail']);
$router->post('/m365/calendar/event', [M365Controller::class, 'eventAction'], ['auth', 'can:m365.calendar']);
