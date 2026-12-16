-- =====================================================================
--  SoftifyOS - Αρχικά δεδομένα
--  Προεπιλεγμένος διαχειριστής: admin@softify.local / Admin@12345
--  (θα ζητηθεί αλλαγή κωδικού στην πρώτη σύνδεση)
-- =====================================================================
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- Permissions
-- ---------------------------------------------------------------------
INSERT INTO permissions (name, label, description, module, is_system) VALUES
('*',                         'Πλήρης πρόσβαση',                'Super admin: κάθε δικαίωμα στο σύστημα',               'system',      1),
('dashboard.view',            'Προβολή πίνακα ελέγχου',          'Πρόσβαση στα στατιστικά του πίνακα ελέγχου',           'dashboard',   1),
('users.*',                   'Χρήστες: όλα',                    'Όλα τα δικαιώματα της ενότητας χρηστών',               'users',       1),
('users.view',                'Προβολή χρηστών',                 'Λίστα και προφίλ χρηστών',                             'users',       1),
('users.create',              'Δημιουργία χρηστών',              NULL,                                                   'users',       1),
('users.edit',                'Επεξεργασία χρηστών',             'Στοιχεία, κατάσταση, κωδικός, ξεκλείδωμα',            'users',       1),
('users.delete',              'Διαγραφή χρηστών',                'Soft delete και επαναφορά',                            'users',       1),
('users.export',              'Εξαγωγή χρηστών (CSV)',           NULL,                                                   'users',       1),
('users.assign_roles',        'Ανάθεση ρόλων',                   'Ανάθεση/αφαίρεση ρόλων σε χρήστες',                    'users',       1),
('users.manage_permissions',  'Ατομικά δικαιώματα',              'Allow/Deny εξαιρέσεις ανά χρήστη',                     'users',       1),
('users.impersonate',         'Σύνδεση ως άλλος χρήστης',        'Impersonation για υποστήριξη',                         'users',       1),
('roles.*',                   'Ρόλοι: όλα',                      'Όλα τα δικαιώματα της ενότητας ρόλων',                 'roles',       1),
('roles.view',                'Προβολή ρόλων',                   NULL,                                                   'roles',       1),
('roles.create',              'Δημιουργία ρόλων',                NULL,                                                   'roles',       1),
('roles.edit',                'Επεξεργασία ρόλων',               NULL,                                                   'roles',       1),
('roles.delete',              'Διαγραφή ρόλων',                  NULL,                                                   'roles',       1),
('permissions.view',          'Προβολή δικαιωμάτων',             'Πίνακας δικαιωμάτων (matrix)',                         'permissions', 1),
('permissions.manage',        'Διαχείριση δικαιωμάτων',          'Αλλαγές στο matrix, νέα δικαιώματα',                   'permissions', 1),
('audit.view',                'Προβολή καταγραφής',              'Ιστορικό ενεργειών (audit log)',                       'audit',       1),
('audit.export',              'Εξαγωγή καταγραφής',              NULL,                                                   'audit',       1),
('settings.view',             'Προβολή ρυθμίσεων',               NULL,                                                   'settings',    1),
('settings.edit',             'Αλλαγή ρυθμίσεων',                NULL,                                                   'settings',    1),
('sessions.manage',           'Διαχείριση συνεδριών',            'Τερματισμός συνεδριών άλλων χρηστών',                  'security',    1),
('api.access',                'Πρόσβαση API',                    'Δημιουργία προσωπικών API tokens',                     'api',         1);

-- ---------------------------------------------------------------------
-- Roles (ιεραρχία: user <- manager <- admin, user <- auditor)
-- ---------------------------------------------------------------------
INSERT INTO roles (name, label, description, color, level, is_system) VALUES
('super_admin', 'Super Admin', 'Απεριόριστη πρόσβαση σε όλο το σύστημα',          '#ef4444', 100, 1),
('admin',       'Διαχειριστής', 'Διαχείριση χρηστών, ρόλων και ρυθμίσεων',        '#f97316',  80, 1),
('manager',     'Manager',      'Διαχείριση ομάδας και χρηστών χαμηλότερης βαθμίδας', '#8b5cf6',  50, 0),
('auditor',     'Ελεγκτής',     'Μόνο ανάγνωση: χρήστες και καταγραφή ενεργειών', '#0ea5e9',  40, 0),
('user',        'Χρήστης',      'Βασικός ρόλος κάθε λογαριασμού',                 '#10b981',  10, 1);

UPDATE roles r JOIN roles p ON p.name = 'user'    SET r.parent_id = p.id WHERE r.name IN ('manager', 'auditor');
UPDATE roles r JOIN roles p ON p.name = 'manager' SET r.parent_id = p.id WHERE r.name = 'admin';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name = '*' WHERE r.name = 'super_admin';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.name IN ('dashboard.view', 'api.access')
WHERE r.name = 'user';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.name IN ('users.view', 'users.create', 'users.edit', 'users.export', 'users.assign_roles', 'roles.view', 'audit.view')
WHERE r.name = 'manager';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.name IN ('users.view', 'roles.view', 'permissions.view', 'audit.view', 'audit.export')
WHERE r.name = 'auditor';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.name IN ('users.*', 'roles.*', 'permissions.view', 'audit.export', 'settings.view', 'sessions.manage')
WHERE r.name = 'admin';

-- ---------------------------------------------------------------------
-- Settings
-- ---------------------------------------------------------------------
INSERT INTO settings (`key`, value) VALUES
('app_name',               'SoftifyOS'),
('allow_registration',     '0'),
('registration_approval',  '1'),
('default_role',           'user'),
('session_idle_minutes',   '60'),
('password_min_length',    '8'),
('login_max_attempts',     '5'),
('lockout_minutes',        '15'),
('audit_retention_days',   '365');

-- ---------------------------------------------------------------------
-- Προεπιλεγμένος Super Admin
-- ---------------------------------------------------------------------
INSERT INTO users (uuid, name, email, username, password_hash, status, job_title, must_change_password, created_at)
VALUES (UUID(), 'Διαχειριστής Συστήματος', 'admin@softify.local', 'admin',
        '$2y$10$wJgceNFHZ7XgvczgvbYSZuwAMacNeY/y6pVTKRV/r1.2n7Ag0k0HK', 'active', 'System Administrator', 1, NOW());

INSERT INTO user_roles (user_id, role_id)
SELECT u.id, r.id FROM users u JOIN roles r ON r.name = 'super_admin' WHERE u.email = 'admin@softify.local';

-- =====================================================================
--  Οργανισμοί (multi-tenant) & CRM
-- =====================================================================
INSERT INTO permissions (name, label, description, module, is_system) VALUES
('tenants.*',               'Οργανισμοί: όλα',               'Διαχείριση όλων των οργανισμών της πλατφόρμας',           'tenants', 1),
('tenants.view',            'Προβολή οργανισμών',            'Λίστα όλων των οργανισμών (επίπεδο πλατφόρμας)',          'tenants', 1),
('tenants.manage',          'Διαχείριση οργανισμών',         'Δημιουργία, αναστολή, όρια, μέλη',                        'tenants', 1),
('tenants.access_all',      'Είσοδος σε κάθε οργανισμό',     'Πρόσβαση σε οργανισμούς χωρίς να είναι μέλος',            'tenants', 1),
('org.*',                   'Οργανισμός: όλα',               'Πλήρης διαχείριση του τρέχοντος οργανισμού',              'org',     1),
('org.settings',            'Ρυθμίσεις οργανισμού',          'Στοιχεία εταιρείας, νόμισμα, αρίθμηση, ΦΠΑ',              'org',     1),
('org.members',             'Μέλη οργανισμού',               'Προσθήκη/αφαίρεση μελών και ρόλων στον οργανισμό',        'org',     1),
('org.menu',                'Διαμόρφωση μενού',              'Menu builder: σειρά, ονόματα, ομάδες και σύνδεσμοι του μενού', 'org',     1),
('crm.*',                   'CRM: όλα',                      'Κάθε δικαίωμα του CRM',                                   'crm',     1),
('crm.dashboard',           'CRM: πίνακας ελέγχου',          'Πρόσβαση στο CRM και στα KPIs',                           'crm',     1),
('crm.contacts.*',          'Επαφές: όλα',                   NULL,                                                      'crm',     1),
('crm.contacts.view',       'Προβολή επαφών',                NULL,                                                      'crm',     1),
('crm.contacts.create',     'Δημιουργία επαφών',             NULL,                                                      'crm',     1),
('crm.contacts.edit',       'Επεξεργασία επαφών',            NULL,                                                      'crm',     1),
('crm.contacts.delete',     'Διαγραφή επαφών',               NULL,                                                      'crm',     1),
('crm.contacts.export',     'Εξαγωγή επαφών',                NULL,                                                      'crm',     1),
('crm.contacts.import',     'Εισαγωγή επαφών (CSV)',         NULL,                                                      'crm',     1),
('crm.companies.*',         'Εταιρείες: όλα',                NULL,                                                      'crm',     1),
('crm.companies.view',      'Προβολή εταιρειών',             NULL,                                                      'crm',     1),
('crm.companies.create',    'Δημιουργία εταιρειών',          NULL,                                                      'crm',     1),
('crm.companies.edit',      'Επεξεργασία εταιρειών',         NULL,                                                      'crm',     1),
('crm.companies.delete',    'Διαγραφή εταιρειών',            NULL,                                                      'crm',     1),
('crm.companies.export',    'Εξαγωγή εταιρειών',             NULL,                                                      'crm',     1),
('crm.deals.*',             'Ευκαιρίες: όλα',                NULL,                                                      'crm',     1),
('crm.deals.view',          'Προβολή ευκαιριών',             'Pipeline και λίστα ευκαιριών',                            'crm',     1),
('crm.deals.create',        'Δημιουργία ευκαιριών',          NULL,                                                      'crm',     1),
('crm.deals.edit',          'Επεξεργασία ευκαιριών',         'Αλλαγή σταδίου, κέρδος/απώλεια',                          'crm',     1),
('crm.deals.delete',        'Διαγραφή ευκαιριών',            NULL,                                                      'crm',     1),
('crm.deals.export',        'Εξαγωγή ευκαιριών',             NULL,                                                      'crm',     1),
('crm.activities.*',        'Δραστηριότητες: όλα',           NULL,                                                      'crm',     1),
('crm.activities.view',     'Προβολή δραστηριοτήτων',        'Εργασίες, κλήσεις, συναντήσεις, ημερολόγιο',              'crm',     1),
('crm.activities.create',   'Δημιουργία δραστηριοτήτων',     NULL,                                                      'crm',     1),
('crm.activities.edit',     'Επεξεργασία δραστηριοτήτων',    NULL,                                                      'crm',     1),
('crm.activities.delete',   'Διαγραφή δραστηριοτήτων',       NULL,                                                      'crm',     1),
('crm.products.view',       'Προβολή προϊόντων',             NULL,                                                      'crm',     1),
('crm.products.manage',     'Διαχείριση προϊόντων',          'Τιμοκατάλογος, ΦΠΑ, κόστος',                              'crm',     1),
('crm.quotes.*',            'Προσφορές: όλα',                NULL,                                                      'crm',     1),
('crm.quotes.view',         'Προβολή προσφορών',             NULL,                                                      'crm',     1),
('crm.quotes.create',       'Δημιουργία προσφορών',          NULL,                                                      'crm',     1),
('crm.quotes.edit',         'Επεξεργασία προσφορών',         NULL,                                                      'crm',     1),
('crm.quotes.delete',       'Διαγραφή προσφορών',            NULL,                                                      'crm',     1),
('crm.invoices.*',          'Τιμολόγια: όλα',                NULL,                                                      'crm',     1),
('crm.invoices.view',       'Προβολή τιμολογίων',            NULL,                                                      'crm',     1),
('crm.invoices.create',     'Έκδοση τιμολογίων',             NULL,                                                      'crm',     1),
('crm.invoices.edit',       'Επεξεργασία τιμολογίων',        'Πληρωμές, ακύρωση',                                       'crm',     1),
('crm.invoices.delete',     'Διαγραφή τιμολογίων',           'Μόνο πρόχειρα',                                           'crm',     1),
('crm.reports.view',        'Αναφορές CRM',                  'Πωλήσεις, πρόβλεψη, απόδοση ομάδας',                      'crm',     1),
('crm.customize',           'Παραμετροποίηση CRM',           'Πεδία, pipelines, στάδια, λίστες, ομάδες',                'crm',     1),
('crm.automations.manage',  'Αυτοματισμοί',                  'Κανόνες αυτοματισμού',                                    'crm',     1),
('crm.webhooks.manage',     'Webhooks',                      'Εξερχόμενα webhooks προς τρίτα συστήματα',                'crm',     1),
('crm.scope.team',          'Ορατότητα: ομάδα',              'Βλέπει εγγραφές της ομάδας του (όχι μόνο δικές του)',     'crm',     1),
('crm.scope.all',           'Ορατότητα: όλα',                'Βλέπει όλες τις εγγραφές του οργανισμού',                 'crm',     1);

-- Ρόλοι οργανισμού (ανατίθενται ανά οργανισμό στα μέλη του)
INSERT INTO roles (name, label, description, color, level, is_system, scope) VALUES
('org_owner',     'Ιδιοκτήτης οργανισμού', 'Πλήρης έλεγχος του οργανισμού και του CRM',          '#db2777', 70, 1, 'tenant'),
('sales_manager', 'Sales Manager',         'Διαχείριση ομάδας πωλήσεων, αναφορές, ορατότητα ομάδας', '#7c3aed', 45, 0, 'tenant'),
('sales_rep',     'Πωλητής',               'Διαχείριση των δικών του πελατών και ευκαιριών',    '#2563eb', 20, 0, 'tenant'),
('crm_viewer',    'Παρατηρητής CRM',       'Μόνο ανάγνωση σε όλο το CRM',                       '#64748b', 15, 0, 'tenant');

UPDATE roles r JOIN roles p ON p.name = 'sales_rep'     SET r.parent_id = p.id WHERE r.name = 'sales_manager';
UPDATE roles r JOIN roles p ON p.name = 'sales_manager' SET r.parent_id = p.id WHERE r.name = 'org_owner';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name IN ('crm.*', 'org.*') WHERE r.name = 'org_owner';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.name IN ('crm.contacts.*', 'crm.companies.*', 'crm.deals.*', 'crm.activities.*', 'crm.quotes.*',
                'crm.invoices.view', 'crm.invoices.create', 'crm.invoices.edit', 'crm.reports.view', 'crm.scope.team')
WHERE r.name = 'sales_manager';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.name IN ('crm.dashboard', 'crm.contacts.view', 'crm.contacts.create', 'crm.contacts.edit',
                'crm.companies.view', 'crm.companies.create', 'crm.companies.edit',
                'crm.deals.view', 'crm.deals.create', 'crm.deals.edit',
                'crm.activities.*', 'crm.products.view',
                'crm.quotes.view', 'crm.quotes.create', 'crm.quotes.edit', 'crm.invoices.view')
WHERE r.name = 'sales_rep';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.name IN ('crm.dashboard', 'crm.contacts.view', 'crm.companies.view', 'crm.deals.view', 'crm.activities.view',
                'crm.products.view', 'crm.quotes.view', 'crm.invoices.view', 'crm.reports.view', 'crm.scope.all')
WHERE r.name = 'crm_viewer';

-- Ο πλατφορμικός Διαχειριστής βλέπει και διαχειρίζεται οργανισμούς
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name IN ('tenants.view', 'tenants.manage') WHERE r.name = 'admin';

INSERT INTO settings (`key`, value) VALUES ('allow_tenant_signup', '0'), ('webhooks_allow_private', '0');
