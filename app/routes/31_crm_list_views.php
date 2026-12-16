<?php
declare(strict_types=1);

use App\Controllers\Crm\ListViewController;

/** @var App\Core\Router $router */

// Ρυθμίσεις ευρετηρίων (στήλες / φίλτρα / προεπιλογές) ανά οργανισμό, ρόλο, χρήστη
$cz = ['auth', 'tenant', 'can:crm.customize'];
$router->get('/crm/list-views', [ListViewController::class, 'index'], $cz);
$router->post('/crm/list-views', [ListViewController::class, 'save'], $cz);
$router->post('/crm/list-views/reset', [ListViewController::class, 'reset'], $cz);
$router->post('/crm/list-views/clear-personal', [ListViewController::class, 'clearPersonal'], $cz);

// Προσωπικές στήλες κάθε χρήστη (ο έλεγχος δικαιώματος γίνεται ανά λίστα στον controller)
$router->post('/crm/list-views/{entity}/mine', [ListViewController::class, 'mine'], ['auth', 'tenant']);
