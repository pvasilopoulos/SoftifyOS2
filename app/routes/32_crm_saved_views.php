<?php
declare(strict_types=1);

use App\Controllers\Crm\SavedViewController;

/** @var App\Core\Router $router */

// Αποθηκευμένες προβολές λίστας (ο έλεγχος δικαιώματος γίνεται ανά λίστα στον controller)
$a = ['auth', 'tenant'];
$router->get('/crm/saved-views', [SavedViewController::class, 'index'], ['auth', 'tenant', 'can:crm.customize']);
$router->post('/crm/saved-views/{entity}', [SavedViewController::class, 'store'], $a);
$router->post('/crm/saved-views/{entity}/order', [SavedViewController::class, 'order'], $a);
$router->post('/crm/saved-views/{entity}/{id}', [SavedViewController::class, 'update'], $a);
$router->post('/crm/saved-views/{entity}/{id}/save', [SavedViewController::class, 'saveCurrent'], $a);
$router->post('/crm/saved-views/{entity}/{id}/reset', [SavedViewController::class, 'reset'], $a);
$router->post('/crm/saved-views/{entity}/{id}/duplicate', [SavedViewController::class, 'duplicate'], $a);
$router->post('/crm/saved-views/{entity}/{id}/delete', [SavedViewController::class, 'destroy'], $a);
$router->post('/crm/saved-views/{entity}/{id}/pin', [SavedViewController::class, 'pin'], $a);
$router->post('/crm/saved-views/{entity}/{id}/default', [SavedViewController::class, 'makeDefault'], $a);
$router->post('/crm/saved-views/{entity}/{id}/scope-default', [SavedViewController::class, 'scopeDefault'], $a);
