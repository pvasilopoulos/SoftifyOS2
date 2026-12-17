<?php
declare(strict_types=1);

use App\Controllers\KbController as KB;
use App\Controllers\PortalController as P;
use App\Controllers\TicketSettingsController as TS;

/** @var App\Core\Router $router */

// Γνωσιακή βάση της ομάδας (ανάγνωση: tickets.view · συγγραφή: tickets.kb μέσα στον controller)
$mk = ['auth', 'tenant', 'can:tickets.view'];
$router->get('/kb', [KB::class, 'index'], $mk);
$router->get('/kb/create', [KB::class, 'create'], $mk);
$router->get('/kb/lookup', [KB::class, 'lookup'], $mk);
$router->post('/kb', [KB::class, 'store'], $mk);
$router->post('/kb/categories', [KB::class, 'saveCategory'], $mk);
$router->post('/kb/categories/{id}/delete', [KB::class, 'deleteCategory'], $mk);
$router->get('/kb/{id}', [KB::class, 'show'], $mk);
$router->get('/kb/{id}/edit', [KB::class, 'edit'], $mk);
$router->post('/kb/{id}', [KB::class, 'update'], $mk);
$router->post('/kb/{id}/delete', [KB::class, 'destroy'], $mk);

// Ρυθμίσεις: πύλη, φόρμες ιστοσελίδας, αξιολογήσεις
$ms = ['auth', 'tenant', 'can:tickets.settings'];
$router->get('/settings/tickets/portal', [TS::class, 'portal'], $ms);
$router->post('/settings/tickets/portal', [TS::class, 'savePortal'], $ms);
$router->post('/settings/tickets/forms', [TS::class, 'saveForm'], $ms);
$router->post('/settings/tickets/forms/{id}/delete', [TS::class, 'deleteForm'], $ms);

// Δημόσιο κέντρο υποστήριξης (χωρίς λογαριασμό εφαρμογής)
$router->get('/help/{org}', [P::class, 'home']);
$router->get('/help/{org}/search', [P::class, 'search']);
$router->get('/help/{org}/c/{id}', [P::class, 'category']);
$router->get('/help/{org}/a/{slug}', [P::class, 'article']);
$router->post('/help/{org}/a/{slug}/vote', [P::class, 'vote']);
$router->get('/help/{org}/login', [P::class, 'login']);
$router->post('/help/{org}/login', [P::class, 'sendLink']);
$router->get('/help/{org}/auth/{token}', [P::class, 'auth']);
$router->post('/help/{org}/auth/{token}', [P::class, 'confirmAuth']);
$router->post('/help/{org}/logout', [P::class, 'logout']);
$router->get('/help/{org}/tickets', [P::class, 'tickets']);
$router->get('/help/{org}/tickets/new', [P::class, 'newTicket']);
$router->post('/help/{org}/tickets', [P::class, 'storeTicket']);
$router->get('/help/{org}/tickets/{number}', [P::class, 'show']);
$router->post('/help/{org}/tickets/{number}/reply', [P::class, 'reply']);
$router->post('/help/{org}/tickets/{number}/close', [P::class, 'close']);
$router->get('/help/{org}/files/{id}', [P::class, 'file']);
$router->get('/help/{org}/survey/{token}', [P::class, 'survey']);
$router->post('/help/{org}/survey/{token}', [P::class, 'answerSurvey']);
// Φόρμα ιστοσελίδας: λειτουργεί και σε iframe άλλου ιστότοπου (χωρίς cookie), με δικό της υπογεγραμμένο token αντί για CSRF
$router->get('/help/{org}/form/{key}', [P::class, 'form']);
$router->post('/help/{org}/form/{key}', [P::class, 'submitForm'], ['nocsrf']);
