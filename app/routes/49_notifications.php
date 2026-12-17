<?php
declare(strict_types=1);

use App\Controllers\NotificationController as N;

/** @var App\Core\Router $router */

// Κάθε συνδεδεμένος χρήστης βλέπει τις δικές του ειδοποιήσεις
$router->get('/notifications', [N::class, 'index'], ['auth']);
$router->get('/notifications/data', [N::class, 'data'], ['auth']);
$router->get('/notifications/poll', [N::class, 'poll'], ['auth']);
$router->post('/notifications/mark', [N::class, 'mark'], ['auth']);
$router->get('/notifications/settings', [N::class, 'settings'], ['auth']);
$router->post('/notifications/settings', [N::class, 'saveSettings'], ['auth']);

// Οργανισμός: προεπιλογές και ανακοινώσεις
$router->get('/settings/notifications', [N::class, 'org'], ['auth', 'tenant', 'can:org.notifications.manage']);
$router->post('/settings/notifications', [N::class, 'saveOrg'], ['auth', 'tenant', 'can:org.notifications.manage']);
$router->post('/settings/notifications/announce', [N::class, 'announce'], ['auth', 'tenant', 'can:org.notifications.manage']);
$router->post('/settings/notifications/announce/{id}/revoke', [N::class, 'revoke'], ['auth', 'tenant', 'can:org.notifications.manage']);
