<?php
declare(strict_types=1);

use App\Controllers\ApiController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\PermissionController;
use App\Controllers\ProfileController;
use App\Controllers\RoleController;
use App\Controllers\SettingsController;
use App\Controllers\UserController;

/** @var App\Core\Router $router */

// ---------------------------------------------------------------- Auth
$router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
$router->post('/login', [AuthController::class, 'login'], ['guest']);
$router->get('/two-factor', [AuthController::class, 'showTwoFactor'], ['guest']);
$router->post('/two-factor', [AuthController::class, 'verifyTwoFactor'], ['guest']);
$router->get('/register', [AuthController::class, 'showRegister'], ['guest']);
$router->post('/register', [AuthController::class, 'register'], ['guest']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth']);

// ---------------------------------------------------------------- Dashboard
$router->get('/', [DashboardController::class, 'index'], ['auth']);
$router->post('/dashboard/layout', [DashboardController::class, 'save'], ['auth']);
$router->post('/dashboard/layout/reset', [DashboardController::class, 'reset'], ['auth']);
$router->post('/dashboard/widget', [DashboardController::class, 'widget'], ['auth']);

// ---------------------------------------------------------------- Users
$router->get('/users', [UserController::class, 'index'], ['auth', 'can:users.view']);
$router->get('/users/create', [UserController::class, 'create'], ['auth', 'can:users.create']);
$router->post('/users', [UserController::class, 'store'], ['auth', 'can:users.create']);
$router->get('/users/export', [UserController::class, 'export'], ['auth', 'can:users.export']);
$router->post('/users/bulk', [UserController::class, 'bulk'], ['auth', 'can:users.edit,users.delete,users.assign_roles']);
$router->get('/users/{id}', [UserController::class, 'show'], ['auth', 'can:users.view']);
$router->get('/users/{id}/edit', [UserController::class, 'edit'], ['auth', 'can:users.edit']);
$router->post('/users/{id}', [UserController::class, 'update'], ['auth', 'can:users.edit']);
$router->post('/users/{id}/delete', [UserController::class, 'destroy'], ['auth', 'can:users.delete']);
$router->post('/users/{id}/restore', [UserController::class, 'restore'], ['auth', 'can:users.delete']);
$router->post('/users/{id}/unlock', [UserController::class, 'unlock'], ['auth', 'can:users.edit']);
$router->post('/users/{id}/roles', [UserController::class, 'updateRoles'], ['auth', 'can:users.assign_roles']);
$router->post('/users/{id}/permissions', [UserController::class, 'updatePermissions'], ['auth', 'can:users.manage_permissions']);
$router->post('/users/{id}/sessions/revoke', [UserController::class, 'revokeSessions'], ['auth', 'can:sessions.manage']);
$router->post('/users/{id}/impersonate', [UserController::class, 'impersonate'], ['auth', 'can:users.impersonate']);
$router->post('/impersonate/stop', [UserController::class, 'stopImpersonating'], ['auth']);

// ---------------------------------------------------------------- Roles
$router->get('/roles', [RoleController::class, 'index'], ['auth', 'can:roles.view']);
$router->get('/roles/create', [RoleController::class, 'create'], ['auth', 'can:roles.create']);
$router->post('/roles', [RoleController::class, 'store'], ['auth', 'can:roles.create']);
$router->get('/roles/{id}/edit', [RoleController::class, 'edit'], ['auth', 'can:roles.edit,roles.view']);
$router->post('/roles/{id}', [RoleController::class, 'update'], ['auth', 'can:roles.edit']);
$router->post('/roles/{id}/delete', [RoleController::class, 'destroy'], ['auth', 'can:roles.delete']);
$router->post('/roles/{id}/clone', [RoleController::class, 'duplicate'], ['auth', 'can:roles.create']);

// ---------------------------------------------------------------- Permissions
$router->get('/permissions', [PermissionController::class, 'index'], ['auth', 'can:permissions.view']);
$router->post('/permissions', [PermissionController::class, 'store'], ['auth', 'can:permissions.manage']);
$router->post('/permissions/toggle', [PermissionController::class, 'toggle'], ['auth', 'can:permissions.manage']);
$router->post('/permissions/{id}/delete', [PermissionController::class, 'destroy'], ['auth', 'can:permissions.manage']);

// ---------------------------------------------------------------- Audit
$router->get('/audit', [AuditController::class, 'index'], ['auth', 'can:audit.view']);
$router->post('/audit/ai/analyze', [AuditController::class, 'aiAnalyze'], ['auth', 'can:audit.view', 'can:ai.use']);
$router->get('/audit/export', [AuditController::class, 'export'], ['auth', 'can:audit.export']);

// ---------------------------------------------------------------- Profile
$router->get('/profile', [ProfileController::class, 'show'], ['auth']);
$router->post('/profile', [ProfileController::class, 'update'], ['auth']);
$router->post('/profile/password', [ProfileController::class, 'password'], ['auth']);
$router->post('/profile/2fa/enable', [ProfileController::class, 'enableTwoFactor'], ['auth']);
$router->post('/profile/2fa/disable', [ProfileController::class, 'disableTwoFactor'], ['auth']);
$router->post('/profile/sessions/others', [ProfileController::class, 'revokeOtherSessions'], ['auth']);
$router->post('/profile/sessions/{id}/revoke', [ProfileController::class, 'revokeSession'], ['auth']);
$router->post('/profile/tokens', [ProfileController::class, 'createToken'], ['auth', 'can:api.access']);
$router->post('/profile/tokens/{id}/delete', [ProfileController::class, 'deleteToken'], ['auth']);

// ---------------------------------------------------------------- Settings
$router->get('/settings', [SettingsController::class, 'index'], ['auth']);
$router->get('/settings/export', [SettingsController::class, 'export'], ['auth', 'can:settings.view']);
$router->post('/settings', [SettingsController::class, 'update'], ['auth', 'can:settings.edit']);
$router->post('/settings/purge', [SettingsController::class, 'purge'], ['auth', 'can:settings.edit']);

// ---------------------------------------------------------------- REST API (Bearer token ή session)
$router->get('/api/v1/me', [ApiController::class, 'me'], ['auth']);
$router->get('/api/v1/users', [ApiController::class, 'users'], ['auth', 'can:users.view']);
$router->get('/api/v1/users/{id}', [ApiController::class, 'showUser'], ['auth', 'can:users.view']);
$router->get('/api/v1/roles', [ApiController::class, 'roles'], ['auth', 'can:roles.view']);
$router->get('/api/v1/can', [ApiController::class, 'can'], ['auth']);
$router->get('/api/v1/search', [ApiController::class, 'search'], ['auth']);

// ---------------------------------------------------------------- Ενότητες (multi-tenant CRM κ.λπ.)
// Κάθε αρχείο στο app/routes/ δηλώνει τα δικά του routes.
foreach (glob(__DIR__ . '/routes/*.php') ?: [] as $routeFile) {
    require $routeFile;
}
