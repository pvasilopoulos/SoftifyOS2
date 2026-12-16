<?php
declare(strict_types=1);

use App\Controllers\AiSettingsController;
use App\Controllers\Crm\AiController;

/** @var App\Core\Router $router */

// AI βοηθός (Claude)
$router->get('/settings/ai', [AiSettingsController::class, 'index'], ['auth', 'can:settings.view']);
$router->post('/settings/ai', [AiSettingsController::class, 'save'], ['auth', 'can:settings.edit']);

$router->post('/ai/company/{id}/summary', [AiController::class, 'companySummary'], ['auth', 'tenant', 'can:ai.use', 'can:crm.companies.view']);
$router->post('/ai/company/{id}/next', [AiController::class, 'companyNext'], ['auth', 'tenant', 'can:ai.use', 'can:crm.companies.view']);
$router->get('/ai/search', [AiController::class, 'search'], ['auth', 'tenant', 'can:ai.use', 'can:crm.companies.view']);
$router->post('/ai/mail/summary', [AiController::class, 'mailSummary'], ['auth', 'can:ai.use', 'can:m365.mail']);
$router->post('/ai/mail/draft', [AiController::class, 'mailDraft'], ['auth', 'can:ai.use', 'can:m365.mail']);
