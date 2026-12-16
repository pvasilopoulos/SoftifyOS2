-- =====================================================================
-- Τιμολόγηση (προσφορές & τιμολόγια): δικαιώματα αντίστοιχα του CRM.
-- Idempotent: τρέχει με ασφάλεια και σε υπάρχουσα βάση (php database/migrate_billing.php).
-- =====================================================================

-- Τα υπάρχοντα δικαιώματα προσφορών/τιμολογίων μεταφέρονται στην ενότητα «Τιμολόγηση»
UPDATE permissions SET module = 'billing' WHERE name LIKE 'crm.quotes.%' OR name LIKE 'crm.invoices.%';
UPDATE permissions SET description = 'Αλλαγή στοιχείων πρόχειρων τιμολογίων' WHERE name = 'crm.invoices.edit';
UPDATE permissions SET label = 'Δημιουργία τιμολογίων', description = 'Νέα πρόχειρα τιμολόγια' WHERE name = 'crm.invoices.create';

INSERT IGNORE INTO permissions (name, label, description, module, is_system) VALUES
('crm.billing.*',          'Τιμολόγηση: όλα',               'Κάθε δικαίωμα προσφορών και τιμολογίων',                         'billing', 1),
('crm.billing.customize',  'Παραμετροποίηση τιμολόγησης',   'Αρίθμηση, ΦΠΑ, μονάδες, τρόποι πληρωμής, κείμενα, κανόνες',     'billing', 1),
('crm.billing.discount',   'Έκπτωση πάνω από το όριο',      'Επιτρέπει εκπτώσεις μεγαλύτερες από το μέγιστο ποσοστό',        'billing', 1),
('crm.quotes.export',      'Εξαγωγή προσφορών',             'Λήψη CSV',                                                       'billing', 1),
('crm.quotes.send',        'Αποστολή προσφορών',            'Σήμανση ως απεσταλμένη / επαναφορά σε πρόχειρη',                 'billing', 1),
('crm.quotes.approve',     'Αποδοχή / απόρριψη προσφορών',  'Καταγραφή απάντησης πελάτη',                                     'billing', 1),
('crm.quotes.convert',     'Μετατροπή σε τιμολόγιο',        'Δημιουργία τιμολογίου από προσφορά (απαιτεί και δημιουργία τιμολογίων)', 'billing', 1),
('crm.invoices.export',    'Εξαγωγή τιμολογίων',            'Λήψη CSV',                                                       'billing', 1),
('crm.invoices.issue',     'Έκδοση τιμολογίων',             'Οριστικοποίηση πρόχειρου τιμολογίου',                            'billing', 1),
('crm.invoices.cancel',    'Ακύρωση τιμολογίων',            'Ακύρωση εκδοθέντος τιμολογίου',                                  'billing', 1),
('crm.invoices.payments',  'Καταχώριση πληρωμών',           'Εισπράξεις και εξόφληση τιμολογίων',                             'billing', 1);

-- Συμβατότητα: όποιος είχε το παλιό δικαίωμα αποκτά τα νέα που το αντικαθιστούν
-- (ρόλοι και ατομικά δικαιώματα χρηστών, με το ίδιο allow/deny)
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, np.id
FROM role_permissions rp
JOIN permissions op ON op.id = rp.permission_id
JOIN permissions np ON (op.name, np.name) IN (
    ('crm.quotes.view', 'crm.quotes.export'), ('crm.invoices.view', 'crm.invoices.export'),
    ('crm.quotes.edit', 'crm.quotes.send'), ('crm.quotes.edit', 'crm.quotes.approve'),
    ('crm.invoices.create', 'crm.quotes.convert'),
    ('crm.invoices.edit', 'crm.invoices.issue'), ('crm.invoices.edit', 'crm.invoices.cancel'), ('crm.invoices.edit', 'crm.invoices.payments'),
    ('crm.customize', 'crm.billing.customize')
);

INSERT IGNORE INTO user_permissions (user_id, permission_id, effect, reason, granted_by, expires_at, created_at)
SELECT up.user_id, np.id, up.effect, up.reason, up.granted_by, up.expires_at, NOW()
FROM user_permissions up
JOIN permissions op ON op.id = up.permission_id
JOIN permissions np ON (op.name, np.name) IN (
    ('crm.quotes.view', 'crm.quotes.export'), ('crm.invoices.view', 'crm.invoices.export'),
    ('crm.quotes.edit', 'crm.quotes.send'), ('crm.quotes.edit', 'crm.quotes.approve'),
    ('crm.invoices.create', 'crm.quotes.convert'),
    ('crm.invoices.edit', 'crm.invoices.issue'), ('crm.invoices.edit', 'crm.invoices.cancel'), ('crm.invoices.edit', 'crm.invoices.payments'),
    ('crm.customize', 'crm.billing.customize')
);

-- Δικά σας πεδία και σε προσφορές / τιμολόγια
ALTER TABLE crm_custom_fields MODIFY entity ENUM('contact','company','deal','branch','space','quote','invoice') NOT NULL;
