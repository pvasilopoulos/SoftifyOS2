<?php
declare(strict_types=1);

use App\Controllers\FileController;

/** @var App\Core\Router $router */

// Διαχείριση αρχείων (tab «Αρχεία» σε κάθε εγγραφή + κεντρική σελίδα)
$f = ['auth', 'tenant', 'can:files.view'];

$router->get('/files', [FileController::class, 'index'], $f);
$router->get('/files/data', [FileController::class, 'data'], $f);
$router->get('/files/zip', [FileController::class, 'zip'], $f);
$router->post('/files/upload', [FileController::class, 'upload'], ['auth', 'tenant', 'can:files.upload']);
$router->post('/files/bulk', [FileController::class, 'bulk'], $f);
$router->post('/files/folder', [FileController::class, 'folder'], $f);
$router->get('/files/{id}/download', [FileController::class, 'download'], $f);
$router->get('/files/{id}/preview', [FileController::class, 'preview'], $f);
$router->get('/files/{id}/versions', [FileController::class, 'versions'], $f);
$router->get('/files/{id}/versions/{v}', [FileController::class, 'versionDownload'], $f);
$router->post('/files/{id}/versions/{v}/restore', [FileController::class, 'versionRestore'], ['auth', 'tenant', 'can:files.edit']);
$router->post('/files/{id}/update', [FileController::class, 'update'], $f);
$router->post('/files/{id}/delete', [FileController::class, 'destroy'], ['auth', 'tenant', 'can:files.delete']);
