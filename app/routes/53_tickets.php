<?php
declare(strict_types=1);

use App\Controllers\TicketController as T;

/** @var App\Core\Router $router */

// Tickets υποστήριξης
$mw = ['auth', 'tenant', 'can:tickets.view'];

$router->get('/tickets', [T::class, 'index'], $mw);
$router->get('/tickets/export', [T::class, 'export'], $mw);
$router->get('/tickets/reports', [\App\Controllers\TicketReportController::class, 'index'], ['auth', 'tenant', 'can:tickets.reports']);
$router->get('/tickets/reports/export', [\App\Controllers\TicketReportController::class, 'export'], ['auth', 'tenant', 'can:tickets.reports']);
$router->get('/tickets/lookup', [T::class, 'lookup'], $mw);
$router->post('/tickets/views', [T::class, 'saveView'], $mw);
$router->post('/tickets/bulk', [T::class, 'bulk'], $mw);
$router->get('/tickets/create', [T::class, 'create'], ['auth', 'tenant', 'can:tickets.create']);
$router->post('/tickets', [T::class, 'store'], ['auth', 'tenant', 'can:tickets.create']);
// Βοηθήματα της φόρμας «Νέο ticket»
$mc = ['auth', 'tenant', 'can:tickets.create'];
$router->get('/tickets/create/context', [\App\Controllers\TicketCreateController::class, 'context'], $mc);
$router->post('/tickets/create/contact', [\App\Controllers\TicketCreateController::class, 'contact'], $mc);
$router->post('/tickets/create/ack', [\App\Controllers\TicketCreateController::class, 'ack'], $mc);
$router->post('/tickets/create/macro', [\App\Controllers\TicketCreateController::class, 'macro'], $mc);
$router->post('/tickets/create/ai/write', [\App\Controllers\TicketCreateController::class, 'aiWrite'], $mc);
$router->post('/tickets/create/ai/triage', [\App\Controllers\TicketCreateController::class, 'aiTriage'], $mc);
$router->get('/tickets/files/{id}', [T::class, 'file'], $mw);
$router->post('/tickets/messages/{id}/resend', [T::class, 'resend'], $mw);
$router->post('/tickets/messages/{id}/edit', [T::class, 'editMessage'], $mw);
$router->get('/tickets/messages/{id}/headers', [T::class, 'headers'], $mw);

// Φάση 4: πρόσθετα πεδία, εγκρίσεις, checklist
use App\Controllers\TicketWorkController as TW;

$router->post('/tickets/approvals/{id}/decide', [TW::class, 'decideApproval'], $mw);
$router->post('/tickets/approvals/{id}/cancel', [TW::class, 'cancelApproval'], $mw);
$router->post('/tickets/checklist/{id}/toggle', [TW::class, 'toggleChecklist'], $mw);
$router->post('/tickets/checklist/{id}/delete', [TW::class, 'deleteChecklist'], $mw);
$router->post('/tickets/time/{id}/delete', [TW::class, 'deleteTime'], $mw);

$router->get('/tickets/vars', [\App\Controllers\EmailDesignController::class, 'vars'], $mw);
$router->get('/tickets/{id}', [T::class, 'show'], $mw);
$router->post('/tickets/{id}/fields', [TW::class, 'fields'], $mw);
$router->post('/tickets/{id}/approvals', [TW::class, 'requestApproval'], $mw);
$router->post('/tickets/{id}/checklist', [TW::class, 'addChecklist'], $mw);
$router->post('/tickets/{id}/checklist/sort', [TW::class, 'sortChecklist'], $mw);
$router->post('/tickets/{id}/time', [TW::class, 'logTime'], $mw);
$router->post('/tickets/{id}/reply', [T::class, 'reply'], $mw);
$router->post('/tickets/{id}/update', [T::class, 'update'], $mw);
$router->post('/tickets/{id}/assignees', [T::class, 'assignees'], $mw);
$router->post('/tickets/{id}/macro', [T::class, 'macro'], $mw);
$router->post('/tickets/{id}/follow', [T::class, 'follow'], $mw);
$router->post('/tickets/{id}/merge', [T::class, 'merge'], $mw);
$router->post('/tickets/{id}/split', [T::class, 'split'], $mw);
$router->post('/tickets/{id}/link', [T::class, 'link'], $mw);
$router->post('/tickets/{id}/presence', [T::class, 'presence'], $mw);
$router->post('/tickets/{id}/preview', [T::class, 'preview'], $mw);
$router->post('/tickets/{id}/delete', [T::class, 'destroy'], $mw);
$router->post('/tickets/{id}/email-templates', [\App\Controllers\TicketTemplateController::class, 'ticketSave'], $mw);
$router->get('/tickets/{id}/email-preview/{event}', [\App\Controllers\TicketTemplateController::class, 'ticketPreview'], $mw);

// Ρυθμίσεις tickets
use App\Controllers\TicketSettingsController as TS;

$ms = ['auth', 'tenant', 'can:tickets.settings'];
$router->get('/settings/tickets', [TS::class, 'general'], $ms);
$router->post('/settings/tickets', [TS::class, 'saveGeneral'], $ms);
$router->get('/settings/tickets/departments', [TS::class, 'departments'], $ms);
$router->post('/settings/tickets/departments', [TS::class, 'saveDepartment'], $ms);
$router->post('/settings/tickets/departments/{id}', [TS::class, 'saveDepartment'], $ms);
$router->post('/settings/tickets/departments/{id}/delete', [TS::class, 'deleteDepartment'], $ms);
$router->get('/settings/tickets/lists', [TS::class, 'lists'], $ms);
$router->post('/settings/tickets/lists/{list}/sort', [TS::class, 'sortList'], $ms);
$router->get('/settings/tickets/lists/{list}', [TS::class, 'lists'], $ms);
$router->post('/settings/tickets/lists/{list}', [TS::class, 'saveListItem'], $ms);
$router->post('/settings/tickets/lists/{list}/{id}', [TS::class, 'saveListItem'], $ms);
$router->post('/settings/tickets/lists/{list}/{id}/delete', [TS::class, 'deleteListItem'], $ms);
$router->get('/settings/tickets/agents', [TS::class, 'agents'], $ms);
$router->post('/settings/tickets/agents/{uid}', [TS::class, 'saveAgent'], $ms);
$router->get('/settings/tickets/email', [TS::class, 'email'], $ms);
$router->post('/settings/tickets/email/settings', [TS::class, 'saveEmailSettings'], $ms);
$router->post('/settings/tickets/email/senders', [TS::class, 'saveSender'], $ms);
$router->post('/settings/tickets/email/mailboxes', [TS::class, 'saveMailbox'], $ms);
$router->post('/settings/tickets/email/mailboxes/{id}', [TS::class, 'saveMailbox'], $ms);
$router->post('/settings/tickets/email/mailboxes/{id}/action', [TS::class, 'mailboxAction'], $ms);
$router->get('/settings/tickets/maillog', [TS::class, 'mailLog'], $ms);
$router->get('/settings/tickets/design', [\App\Controllers\EmailDesignController::class, 'index'], $ms);
$router->post('/settings/tickets/design', [\App\Controllers\EmailDesignController::class, 'create'], $ms);
$router->post('/settings/tickets/design/preview', [\App\Controllers\EmailDesignController::class, 'preview'], $ms);
$router->get('/settings/tickets/design/name-check', [\App\Controllers\EmailDesignController::class, 'nameCheck'], $ms);
$router->post('/settings/tickets/design/import', [\App\Controllers\EmailDesignController::class, 'import'], $ms);
$router->post('/settings/tickets/design/kit', [\App\Controllers\EmailDesignController::class, 'kit'], $ms);
$router->post('/settings/tickets/design/snippets', [\App\Controllers\EmailDesignController::class, 'snippet'], $ms);
$router->get('/settings/tickets/design/{id}', [\App\Controllers\EmailDesignController::class, 'edit'], $ms);
$router->post('/settings/tickets/design/{id}', [\App\Controllers\EmailDesignController::class, 'save'], $ms);
$router->post('/settings/tickets/design/{id}/test', [\App\Controllers\EmailDesignController::class, 'test'], $ms);
$router->post('/settings/tickets/design/{id}/action', [\App\Controllers\EmailDesignController::class, 'action'], $ms);
$router->post('/settings/tickets/design/{id}/rename', [\App\Controllers\EmailDesignController::class, 'rename'], $ms);
$router->get('/settings/tickets/design/{id}/export', [\App\Controllers\EmailDesignController::class, 'export'], $ms);
$router->get('/settings/tickets/design/{id}/versions/{vid}', [\App\Controllers\EmailDesignController::class, 'version'], $ms);
$router->post('/settings/tickets/maillog/retry', [TS::class, 'retryMail'], $ms);
// Πρότυπα email (πολλά ανά γεγονός) και «Ποιο πρότυπο φεύγει»
$router->get('/settings/tickets/templates', [\App\Controllers\TicketTemplateController::class, 'index'], $ms);
$router->post('/settings/tickets/templates', [\App\Controllers\TicketTemplateController::class, 'save'], $ms);
$router->post('/settings/tickets/templates/{id}/duplicate', [\App\Controllers\TicketTemplateController::class, 'duplicate'], $ms);
$router->post('/settings/tickets/templates/{id}/delete', [\App\Controllers\TicketTemplateController::class, 'delete'], $ms);
$router->get('/settings/tickets/templates/{id}/preview', [\App\Controllers\TicketTemplateController::class, 'preview'], $ms);
$router->get('/settings/tickets/template-map', [\App\Controllers\TicketTemplateController::class, 'map'], $ms);
$router->post('/settings/tickets/template-map', [\App\Controllers\TicketTemplateController::class, 'saveMap'], $ms);
$router->post('/settings/tickets/template-map/order', [\App\Controllers\TicketTemplateController::class, 'saveOrder'], $ms);
$router->post('/settings/tickets/template-map/sets', [\App\Controllers\TicketTemplateController::class, 'saveSet'], $ms);
$router->post('/settings/tickets/template-map/sets/{id}/delete', [\App\Controllers\TicketTemplateController::class, 'deleteSet'], $ms);

// Ωράρια & SLA, κανόνες, macros
use App\Controllers\TicketAutomationController as TA;

$router->get('/settings/tickets/hours', [TA::class, 'hours'], $ms);
$router->post('/settings/tickets/hours', [TA::class, 'saveHours'], $ms);
$router->post('/settings/tickets/hours/sla', [TA::class, 'saveSla'], $ms);
$router->post('/settings/tickets/hours/sla/sort', [TA::class, 'sortSla'], $ms);
$router->post('/settings/tickets/hours/sla/{id}', [TA::class, 'saveSla'], $ms);
$router->post('/settings/tickets/hours/sla/{id}/delete', [TA::class, 'deleteSla'], $ms);
$router->post('/settings/tickets/hours/{id}', [TA::class, 'saveHours'], $ms);
$router->post('/settings/tickets/hours/{id}/delete', [TA::class, 'deleteHours'], $ms);
$router->get('/settings/tickets/rules', [\App\Controllers\TicketRulesController::class, 'index'], $ms);
$router->get('/settings/tickets/rules/history', [\App\Controllers\TicketRulesController::class, 'history'], $ms);
$router->post('/settings/tickets/rules', [\App\Controllers\TicketRulesController::class, 'save'], $ms);
$router->post('/settings/tickets/rules/sort', [\App\Controllers\TicketRulesController::class, 'sort'], $ms);
$router->post('/settings/tickets/rules/test', [\App\Controllers\TicketRulesController::class, 'test'], $ms);
$router->post('/settings/tickets/rules/template', [\App\Controllers\TicketRulesController::class, 'fromTemplate'], $ms);
$router->post('/settings/tickets/rules/{id}', [\App\Controllers\TicketRulesController::class, 'save'], $ms);
$router->post('/settings/tickets/rules/{id}/delete', [\App\Controllers\TicketRulesController::class, 'delete'], $ms);
$router->post('/settings/tickets/rules/{id}/toggle', [\App\Controllers\TicketRulesController::class, 'toggle'], $ms);
$router->post('/settings/tickets/rules/{id}/duplicate', [\App\Controllers\TicketRulesController::class, 'duplicate'], $ms);
$router->get('/settings/tickets/macros', [TA::class, 'macros'], $ms);
$router->post('/settings/tickets/macros', [TA::class, 'saveMacro'], $ms);
$router->post('/settings/tickets/macros/sort', [TA::class, 'sortMacros'], $ms);
$router->post('/settings/tickets/macros/{id}', [TA::class, 'saveMacro'], $ms);
$router->post('/settings/tickets/macros/{id}/delete', [TA::class, 'deleteMacro'], $ms);

// Πεδία & ροές, εγκρίσεις, πρότυπα checklist
use App\Controllers\TicketFieldsController as TF;

$router->get('/settings/tickets/fields', [TF::class, 'index'], $ms);
$router->post('/settings/tickets/fields', [TF::class, 'saveField'], $ms);
$router->post('/settings/tickets/fields/sort', [TF::class, 'sortFields'], $ms);
$router->post('/settings/tickets/fields/transitions', [TF::class, 'saveTransition'], $ms);
$router->post('/settings/tickets/fields/transitions/{id}', [TF::class, 'saveTransition'], $ms);
$router->post('/settings/tickets/fields/transitions/{id}/delete', [TF::class, 'deleteTransition'], $ms);
$router->post('/settings/tickets/fields/checklists', [TF::class, 'saveTemplate'], $ms);
$router->post('/settings/tickets/fields/checklists/{id}', [TF::class, 'saveTemplate'], $ms);
$router->post('/settings/tickets/fields/checklists/{id}/delete', [TF::class, 'deleteTemplate'], $ms);
$router->post('/settings/tickets/fields/{id}', [TF::class, 'saveField'], $ms);
$router->post('/settings/tickets/fields/{id}/delete', [TF::class, 'deleteField'], $ms);

// Χρόνος & χρέωση (ρυθμίσεις)
$router->get('/settings/tickets/billing', [TS::class, 'billing'], $ms);
$router->post('/settings/tickets/billing', [TS::class, 'saveBilling'], $ms);

// Φάση 5: συμβόλαια, τιμολόγηση χρόνου, εξοπλισμός
use App\Controllers\AssetController as AS_;
use App\Controllers\ContractController as CT;

$mc = ['auth', 'tenant', 'can:tickets.contracts'];
$mb = ['auth', 'tenant', 'can:tickets.billing'];
$router->get('/contracts', [CT::class, 'index'], $mc);
$router->get('/contracts/create', [CT::class, 'create'], $mc);
$router->post('/contracts', [CT::class, 'store'], $mc);
$router->get('/contracts/billing', [CT::class, 'billing'], $mb);
$router->post('/contracts/billing', [CT::class, 'invoice'], $mb);
$router->get('/contracts/{id}', [CT::class, 'show'], $mc);
$router->get('/contracts/{id}/edit', [CT::class, 'edit'], $mc);
$router->post('/contracts/{id}', [CT::class, 'update'], $mc);
$router->post('/contracts/{id}/delete', [CT::class, 'destroy'], $mc);

$router->get('/equipment', [AS_::class, 'index'], $mw);
$router->get('/equipment/for-company', [AS_::class, 'forCompany'], $mw);
$router->get('/equipment/create', [AS_::class, 'create'], ['auth', 'tenant', 'can:tickets.assets']);
$router->post('/equipment', [AS_::class, 'store'], ['auth', 'tenant', 'can:tickets.assets']);
$router->get('/equipment/{id}', [AS_::class, 'show'], $mw);
$router->get('/equipment/{id}/edit', [AS_::class, 'edit'], ['auth', 'tenant', 'can:tickets.assets']);
$router->post('/equipment/{id}', [AS_::class, 'update'], ['auth', 'tenant', 'can:tickets.assets']);
$router->post('/equipment/{id}/delete', [AS_::class, 'destroy'], ['auth', 'tenant', 'can:tickets.assets']);
// Φάση 6: SoftiAI στα tickets
use App\Controllers\TicketAiController as TAI;

$router->post('/tickets/{id}/ai/summary', [TAI::class, 'summary'], $mw);
$router->post('/tickets/{id}/ai/reply', [TAI::class, 'reply'], $mw);
$router->post('/tickets/{id}/ai/classify', [TAI::class, 'classify'], $mw);
$router->post('/tickets/{id}/ai/ask', [TAI::class, 'ask'], $mw);
$router->get('/settings/tickets/ai', [TS::class, 'ai'], $ms);
$router->post('/settings/tickets/ai', [TS::class, 'saveAi'], $ms);
