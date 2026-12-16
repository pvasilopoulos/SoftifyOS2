<?php
declare(strict_types=1);

use App\Controllers\Api\CrmApiController;
use App\Controllers\Crm\AutomationController;
use App\Controllers\Crm\CrmSettingsController;
use App\Controllers\Crm\WebhookController;

/** @var App\Core\Router $router */

$t = ['auth', 'tenant'];

// ---------------------------------------------------------------- Παραμετροποίηση CRM
$cz = [...$t, 'can:crm.customize'];
$router->get('/crm/settings', [CrmSettingsController::class, 'index'], $cz);

// Pipelines & στάδια
$router->post('/crm/settings/pipelines', [CrmSettingsController::class, 'storePipeline'], $cz);
$router->post('/crm/settings/pipelines/{id}', [CrmSettingsController::class, 'updatePipeline'], $cz);
$router->post('/crm/settings/pipelines/{id}/default', [CrmSettingsController::class, 'defaultPipeline'], $cz);
$router->post('/crm/settings/pipelines/{id}/delete', [CrmSettingsController::class, 'deletePipeline'], $cz);
$router->post('/crm/settings/pipelines/{id}/stages', [CrmSettingsController::class, 'storeStage'], $cz);
$router->post('/crm/settings/pipelines/{id}/stages/order', [CrmSettingsController::class, 'orderStages'], $cz);
$router->post('/crm/settings/stages/{id}', [CrmSettingsController::class, 'updateStage'], $cz);
$router->post('/crm/settings/stages/{id}/delete', [CrmSettingsController::class, 'deleteStage'], $cz);

// Προσαρμοσμένα πεδία
$router->post('/crm/settings/fields', [CrmSettingsController::class, 'storeField'], $cz);
$router->post('/crm/settings/fields/order', [CrmSettingsController::class, 'orderFields'], $cz);
$router->post('/crm/settings/fields/{id}', [CrmSettingsController::class, 'updateField'], $cz);
$router->post('/crm/settings/fields/{id}/delete', [CrmSettingsController::class, 'deleteField'], $cz);

// Λίστες (πηγές, κλάδοι, λόγοι απώλειας)
$router->post('/crm/settings/lists', [CrmSettingsController::class, 'storeListItem'], $cz);
$router->post('/crm/settings/lists/order', [CrmSettingsController::class, 'orderList'], $cz);
$router->post('/crm/settings/lists/{id}', [CrmSettingsController::class, 'updateListItem'], $cz);
$router->post('/crm/settings/lists/{id}/delete', [CrmSettingsController::class, 'deleteListItem'], $cz);

// Ετικέτες
$router->post('/crm/settings/tags', [CrmSettingsController::class, 'storeTag'], $cz);
$router->post('/crm/settings/tags/{id}', [CrmSettingsController::class, 'updateTag'], $cz);
$router->post('/crm/settings/tags/{id}/merge', [CrmSettingsController::class, 'mergeTag'], $cz);
$router->post('/crm/settings/tags/{id}/delete', [CrmSettingsController::class, 'deleteTag'], $cz);

// Ομάδες
$router->post('/crm/settings/teams', [CrmSettingsController::class, 'storeTeam'], $cz);
$router->post('/crm/settings/teams/{id}', [CrmSettingsController::class, 'updateTeam'], $cz);
$router->post('/crm/settings/teams/{id}/members', [CrmSettingsController::class, 'teamMembers'], $cz);
$router->post('/crm/settings/teams/{id}/delete', [CrmSettingsController::class, 'deleteTeam'], $cz);

// ---------------------------------------------------------------- Αυτοματισμοί
$au = [...$t, 'can:crm.automations.manage'];
$router->get('/crm/automations', [AutomationController::class, 'index'], $au);
$router->get('/crm/automations/create', [AutomationController::class, 'create'], $au);
$router->post('/crm/automations', [AutomationController::class, 'store'], $au);
$router->get('/crm/automations/{id}/edit', [AutomationController::class, 'edit'], $au);
$router->get('/crm/automations/{id}/logs', [AutomationController::class, 'logs'], $au);
$router->post('/crm/automations/{id}', [AutomationController::class, 'update'], $au);
$router->post('/crm/automations/{id}/toggle', [AutomationController::class, 'toggle'], $au);
$router->post('/crm/automations/{id}/duplicate', [AutomationController::class, 'duplicate'], $au);
$router->post('/crm/automations/{id}/delete', [AutomationController::class, 'destroy'], $au);

// ---------------------------------------------------------------- Webhooks
$wh = [...$t, 'can:crm.webhooks.manage'];
$router->get('/crm/webhooks', [WebhookController::class, 'index'], $wh);
$router->get('/crm/webhooks/create', [WebhookController::class, 'create'], $wh);
$router->post('/crm/webhooks', [WebhookController::class, 'store'], $wh);
$router->get('/crm/webhooks/{id}/edit', [WebhookController::class, 'edit'], $wh);
$router->get('/crm/webhooks/{id}/deliveries', [WebhookController::class, 'deliveries'], $wh);
$router->post('/crm/webhooks/{id}', [WebhookController::class, 'update'], $wh);
$router->post('/crm/webhooks/{id}/toggle', [WebhookController::class, 'toggle'], $wh);
$router->post('/crm/webhooks/{id}/secret', [WebhookController::class, 'regenerateSecret'], $wh);
$router->post('/crm/webhooks/{id}/test', [WebhookController::class, 'test'], $wh);
$router->post('/crm/webhooks/{id}/delete', [WebhookController::class, 'destroy'], $wh);
$router->post('/crm/webhooks/{id}/deliveries/{delivery}/redeliver', [WebhookController::class, 'redeliver'], $wh);

// ---------------------------------------------------------------- CRM REST API (Bearer token, X-Tenant ή session)
$api = ['auth', 'tenant'];
$v1 = '/api/v1/crm';

foreach (['contacts' => 'Contact', 'companies' => 'Company', 'deals' => 'Deal'] as $res => $name) {
    $router->get("{$v1}/{$res}", [CrmApiController::class, "list{$name}s"], [...$api, "can:crm.{$res}.view"]);
    $router->post("{$v1}/{$res}", [CrmApiController::class, "create{$name}"], [...$api, "can:crm.{$res}.create"]);
    $router->get("{$v1}/{$res}/{id}", [CrmApiController::class, "show{$name}"], [...$api, "can:crm.{$res}.view"]);
    $router->patch("{$v1}/{$res}/{id}", [CrmApiController::class, "update{$name}"], [...$api, "can:crm.{$res}.edit"]);
    $router->delete("{$v1}/{$res}/{id}", [CrmApiController::class, "delete{$name}"], [...$api, "can:crm.{$res}.delete"]);
}
$router->post("{$v1}/deals/{id}/move", [CrmApiController::class, 'moveDeal'], [...$api, 'can:crm.deals.edit']);

$router->get("{$v1}/activities", [CrmApiController::class, 'listActivities'], [...$api, 'can:crm.activities.view']);
$router->post("{$v1}/activities", [CrmApiController::class, 'createActivity'], [...$api, 'can:crm.activities.create']);
$router->get("{$v1}/activities/{id}", [CrmApiController::class, 'showActivity'], [...$api, 'can:crm.activities.view']);
$router->post("{$v1}/activities/{id}/complete", [CrmApiController::class, 'completeActivity'], [...$api, 'can:crm.activities.edit']);

$router->get("{$v1}/products", [CrmApiController::class, 'listProducts'], [...$api, 'can:crm.products.view']);
$router->get("{$v1}/quotes", [CrmApiController::class, 'listQuotes'], [...$api, 'can:crm.quotes.view']);
$router->get("{$v1}/quotes/{id}", [CrmApiController::class, 'showQuote'], [...$api, 'can:crm.quotes.view']);
$router->get("{$v1}/invoices", [CrmApiController::class, 'listInvoices'], [...$api, 'can:crm.invoices.view']);
$router->get("{$v1}/invoices/{id}", [CrmApiController::class, 'showInvoice'], [...$api, 'can:crm.invoices.view']);
$router->get("{$v1}/pipelines", [CrmApiController::class, 'listPipelines'], [...$api, 'can:crm.deals.view']);
