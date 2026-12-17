<?php
declare(strict_types=1);

use App\Controllers\MessageController as M;

/** @var App\Core\Router $router */

// Μηνύματα μεταξύ χρηστών και ομάδων του οργανισμού
$mw = ['auth', 'tenant', 'can:org.messages.use'];

$router->get('/messages', [M::class, 'index'], $mw);
$router->get('/messages/poll', [M::class, 'poll'], $mw);
$router->get('/messages/unread', [M::class, 'unread'], $mw);
$router->get('/messages/people', [M::class, 'people'], $mw);
$router->get('/messages/files/{id}', [M::class, 'file'], $mw);
$router->post('/messages/dm', [M::class, 'dm'], $mw);
$router->post('/messages/create', [M::class, 'create'], $mw);
$router->post('/messages/status', [M::class, 'status'], $mw);
$router->get('/messages/search', [M::class, 'search'], $mw);
$router->get('/messages/activity', [M::class, 'activity'], $mw);
$router->get('/messages/thread/{id}', [M::class, 'thread'], $mw);
$router->post('/messages/thread/{id}/follow', [M::class, 'follow'], $mw);

$router->get('/messages/{id}/history', [M::class, 'history'], $mw);
$router->get('/messages/{id}/info', [M::class, 'info'], $mw);
$router->post('/messages/{id}/send', [M::class, 'send'], $mw);
$router->post('/messages/{id}/update', [M::class, 'update'], $mw);
$router->post('/messages/{id}/members', [M::class, 'addMembers'], $mw);
$router->post('/messages/{id}/members/{user}/remove', [M::class, 'removeMember'], $mw);
$router->post('/messages/{id}/leave', [M::class, 'leave'], $mw);
$router->post('/messages/{id}/join', [M::class, 'join'], $mw);
$router->post('/messages/{id}/archive', [M::class, 'archive'], $mw);
$router->post('/messages/{id}/mute', [M::class, 'mute'], $mw);
$router->post('/messages/{id}/typing', [M::class, 'typing'], $mw);
$router->post('/messages/{id}/summary', [M::class, 'summary'], $mw);

$router->post('/messages/msg/{id}/edit', [M::class, 'edit'], $mw);
$router->post('/messages/msg/{id}/delete', [M::class, 'delete'], $mw);
$router->post('/messages/msg/{id}/react', [M::class, 'react'], $mw);
$router->post('/messages/msg/{id}/pin', [M::class, 'pin'], $mw);
$router->post('/messages/msg/{id}/task', [M::class, 'task'], $mw);
