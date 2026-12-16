<?php
declare(strict_types=1);

use App\Controllers\AiSettingsController;
use App\Controllers\Crm\AiController;

/** @var App\Core\Router $router */

// SoftiAI (Claude)
$router->get('/settings/ai', [AiSettingsController::class, 'index'], ['auth', 'can:settings.view']);
$router->post('/settings/ai', [AiSettingsController::class, 'save'], ['auth', 'can:settings.edit']);

$router->post('/ai/company/{id}/summary', [AiController::class, 'companySummary'], ['auth', 'tenant', 'can:ai.use', 'can:crm.companies.view']);
$router->post('/ai/company/{id}/next', [AiController::class, 'companyNext'], ['auth', 'tenant', 'can:ai.use', 'can:crm.companies.view']);
$router->post('/ai/company/{id}/activities', [AiController::class, 'companyActivities'], ['auth', 'tenant', 'can:ai.use', 'can:crm.companies.view']);
$router->get('/ai/search', [AiController::class, 'search'], ['auth', 'tenant', 'can:ai.use', 'can:crm.companies.view']);
$router->post('/ai/mail/summary', [AiController::class, 'mailSummary'], ['auth', 'can:ai.use', 'can:m365.mail']);
$router->post('/ai/mail/draft', [AiController::class, 'mailDraft'], ['auth', 'can:ai.use', 'can:m365.mail']);

// Βοηθός σε κάθε σελίδα (συνομιλία με εργαλεία)
$router->post('/ai/copilot', [App\Controllers\CopilotController::class, 'ask'], ['auth', 'tenant', 'can:ai.use']);
$router->get('/ai/copilot/conversations', [App\Controllers\CopilotController::class, 'conversations'], ['auth', 'tenant', 'can:ai.use']);
$router->get('/ai/copilot/{id}', [App\Controllers\CopilotController::class, 'show'], ['auth', 'tenant', 'can:ai.use']);
$router->post('/ai/copilot/{id}/delete', [App\Controllers\CopilotController::class, 'destroy'], ['auth', 'tenant', 'can:ai.use']);
$router->post('/ai/copilot/{id}/proposal', [App\Controllers\CopilotController::class, 'proposal'], ['auth', 'tenant', 'can:ai.use']);
