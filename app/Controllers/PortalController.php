<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Files\Files;
use App\Tickets\Csat;
use App\Tickets\Kb;
use App\Tickets\Lists;
use App\Tickets\Mailboxes;
use App\Tickets\Portal;
use App\Tickets\Inbound;
use App\Tickets\Setup;
use App\Tickets\Tickets;
use RuntimeException;
use Throwable;

/**
 * Δημόσιο κέντρο υποστήριξης (/help/{org}): γνωσιακή βάση, πύλη πελατών, φόρμες ιστοσελίδας, αξιολογήσεις.
 * Δεν απαιτεί λογαριασμό χρήστη της εφαρμογής. Όλο το περιεχόμενο εμφανίζεται με escaping· τα άρθρα είναι ήδη καθαρισμένο HTML.
 */
final class PortalController extends Controller
{
    private array $tenant = [];
    private int $tid = 0;

    private function boot(string $org): void
    {
        $t = Portal::tenant($org);
        if (!$t) {
            abort(404);
        }
        $this->tenant = $t;
        $this->tid = (int) $t['id'];
        Tickets::boot();
        header('Cache-Control: no-store, private');
    }

    private function base(string $path = ''): string
    {
        return Portal::base($this->tenant) . $path;
    }

    private function customer(): ?array
    {
        return Portal::customer($this->tid);
    }

    private function settings(): array
    {
        return Setup::all($this->tid);
    }

    private function audience(): string
    {
        return $this->customer() ? 'portal' : 'public';
    }

    /** Η γνωσιακή βάση είναι ανοιχτή στον επισκέπτη; (δημόσια, ή συνδεδεμένος πελάτης) */
    private function kbOpen(): bool
    {
        return Setup::get('kb_public', $this->tid) === '1' || $this->customer() !== null;
    }

    private function portalOn(): bool
    {
        return Setup::get('portal_enabled', $this->tid) === '1';
    }

    private function page(string $view, array $data): void
    {
        $s = $this->settings();
        view('portal/' . $view, $data + [
            'org' => $this->tenant, 'base' => $this->base(), 'customer' => $this->customer(), 's' => $s,
            'kbOpen' => $this->kbOpen(), 'portalOn' => $this->portalOn(),
        ], 'layouts/portal');
    }

    private function requireCustomer(): array
    {
        if (!$this->portalOn()) {
            abort(404);
        }
        $c = $this->customer();
        if (!$c) {
            Session::set('portal_intended', $_SERVER['REQUEST_URI'] ?? '');
            redirect($this->base('/login'));
        }
        return $c;
    }

    private function tooMany(): never
    {
        abort(429, 'Πάρα πολλά αιτήματα. Δοκιμάστε ξανά σε λίγα λεπτά.');
    }

    // ================================================================== γνωσιακή βάση

    public function home(string $org): void
    {
        $this->boot($org);
        if (!$this->kbOpen() && !$this->portalOn()) {
            abort(404);
        }
        $aud = $this->audience();
        $this->page('home', [
            'title' => Setup::get('portal_title', $this->tid),
            'categories' => $this->kbOpen() ? array_values(array_filter(Kb::categories($this->tid, $aud), static fn ($c) => (int) $c['articles'] > 0)) : [],
            'popular' => $this->kbOpen() ? Kb::popular($this->tid, $aud) : [],
        ]);
    }

    public function search(string $org): void
    {
        $this->boot($org);
        if (!$this->kbOpen()) {
            redirect($this->base());
        }
        $q = mb_substr(trim((string) input('q', '')), 0, 120);
        $this->page('search', ['title' => 'Αναζήτηση', 'q' => $q, 'results' => $q !== '' ? Kb::search($this->tid, $q, $this->audience(), 30) : []]);
    }

    public function category(string $org, string $id): void
    {
        $this->boot($org);
        $cat = Kb::category((int) $id, $this->tid);
        if (!$this->kbOpen() || !$cat || !in_array($cat['visibility'], Kb::levels($this->audience()), true)) {
            abort(404);
        }
        $this->page('category', ['title' => $cat['name'], 'cat' => $cat, 'articles' => Kb::search($this->tid, '', $this->audience(), 200, (int) $cat['id'])]);
    }

    public function article(string $org, string $slug): void
    {
        $this->boot($org);
        $a = $this->kbOpen() ? Kb::article($slug, $this->tid, $this->audience()) : null;
        if (!$a) {
            abort(404);
        }
        Kb::viewed($a);
        $this->page('article', ['title' => $a['title'], 'a' => $a, 'related' => Kb::related($a, $this->audience()), 'vote' => Kb::myVote((int) $a['id'])]);
    }

    public function vote(string $org, string $slug): void
    {
        $this->boot($org);
        $a = $this->kbOpen() ? Kb::article($slug, $this->tid, $this->audience()) : null;
        if (!$a) {
            abort(404);
        }
        if (Portal::throttle('kbvote:' . Portal::ipKey(), 30, 3600)) {
            Kb::vote($a, input('helpful') === '1');
        }
        redirect($this->base('/a/' . rawurlencode((string) $a['slug'])) . '#feedback');
    }

    // ================================================================== σύνδεση πελάτη

    public function login(string $org): void
    {
        $this->boot($org);
        if (!$this->portalOn()) {
            abort(404);
        }
        if ($this->customer()) {
            redirect($this->base('/tickets'));
        }
        $this->page('login', ['title' => 'Σύνδεση', 'sent' => input('sent') === '1']);
    }

    public function sendLink(string $org): void
    {
        $this->boot($org);
        if (!$this->portalOn()) {
            abort(404);
        }
        $email = mb_strtolower(trim((string) input('email', '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            Session::flash('_errors', ['email' => 'Συμπληρώστε ένα έγκυρο email.']);
            Session::flash('_old', ['email' => $email]);
            redirect($this->base('/login'));
        }
        if (!Portal::throttle('plogin:' . Portal::ipKey(), 10, 900)) {
            $this->tooMany();
        }
        Portal::requestLink($email, $this->tenant);
        redirect($this->base('/login?sent=1'));
    }

    /** Σελίδα επιβεβαίωσης: ο σύνδεσμος εξαργυρώνεται μόνο με το κουμπί (οι έλεγχοι συνδέσμων των email κάνουν GET) */
    public function auth(string $org, string $token): void
    {
        $this->boot($org);
        if (!$this->portalOn()) {
            abort(404);
        }
        $ok = (bool) preg_match('/^[A-Za-z0-9_-]{40,60}$/', $token)
            && db()->value('SELECT 1 FROM ticket_portal_tokens WHERE token_hash = ? AND tenant_id = ? AND used_at IS NULL AND expires_at >= ?', [hash('sha256', $token), $this->tid, now()]);
        $this->page('auth', ['title' => 'Σύνδεση', 'token' => $token, 'valid' => $ok]);
    }

    public function confirmAuth(string $org, string $token): void
    {
        $this->boot($org);
        if (!$this->portalOn()) {
            abort(404);
        }
        if (!Portal::throttle('pauth:' . Portal::ipKey(), 20, 900)) {
            $this->tooMany();
        }
        $email = Portal::consume($token, $this->tid);
        if (!$email) {
            Session::flash('portal_error', 'Ο σύνδεσμος δεν ισχύει ή έχει ήδη χρησιμοποιηθεί. Ζητήστε νέο.');
            redirect($this->base('/login'));
        }
        Portal::login($email, $this->tid);
        $to = (string) Session::pull('portal_intended', '');
        $prefix = \App\Core\App::$basePath . $this->base('/');
        header('Location: ' . (str_starts_with($to, $prefix) ? $to : url($this->base('/tickets'))));
        exit;
    }

    public function logout(string $org): void
    {
        $this->boot($org);
        Portal::logout($this->tid);
        redirect($this->base());
    }

    // ================================================================== αιτήματα πελάτη

    public function tickets(string $org): void
    {
        $this->boot($org);
        $c = $this->requireCustomer();
        $filter = input('f') === 'closed' ? 'closed' : 'open';
        $this->page('tickets', ['title' => 'Τα αιτήματά μου', 'rows' => Portal::tickets($c, $this->tid, $filter), 'filter' => $filter]);
    }

    private function pseudo(?int $dept = null, ?int $type = null): array
    {
        return ['tenant_id' => $this->tid, 'department_id' => $dept ?: ((int) Setup::get('default_department', $this->tid) ?: Lists::defaultId('departments')),
            'type_id' => $type ?: Lists::defaultId('types'), 'priority_id' => Lists::defaultId('priorities'), 'category_id' => null, 'status_id' => Lists::statusFor('new'),
            'channel' => 'portal'];
    }

    public function newTicket(string $org): void
    {
        $this->boot($org);
        $this->requireCustomer();
        if (Setup::get('portal_new_tickets', $this->tid) !== '1') {
            abort(404);
        }
        $pseudo = $this->pseudo();
        $this->page('new', ['title' => 'Νέο αίτημα', 'categories' => Portal::categories($this->tid),
            'fieldRows' => Portal::fieldRows($pseudo, (array) old('cf', [])), 'attachments' => Setup::get('portal_attachments', $this->tid) === '1']);
    }

    public function storeTicket(string $org): void
    {
        $this->boot($org);
        $c = $this->requireCustomer();
        if (Setup::get('portal_new_tickets', $this->tid) !== '1') {
            abort(404);
        }
        $subject = mb_substr(trim((string) input('subject', '')), 0, 200);
        $message = trim((string) ($_POST['message'] ?? ''));
        $cat = (int) input('category_id', 0);
        $errors = [];
        if ($subject === '') {
            $errors['subject'] = 'Συμπληρώστε το θέμα.';
        }
        if ($message === '') {
            $errors['message'] = 'Περιγράψτε το αίτημά σας.';
        }
        if ($cat && !in_array($cat, array_map('intval', array_column(Portal::categories($this->tid), 'id')), true)) {
            $cat = 0;
        }
        $pseudo = $this->pseudo() + [];
        $pseudo['category_id'] = $cat ?: null;
        [$vals, $fe] = Portal::fieldValues($pseudo, (array) ($_POST['cf'] ?? []));
        $errors += $fe;
        if ($errors) {
            Session::flash('_errors', $errors);
            Session::flash('_old', ['subject' => $subject, 'message' => $message, 'category_id' => (string) $cat, 'cf' => (array) ($_POST['cf'] ?? [])]);
            redirect($this->base('/tickets/new'));
        }
        if (!Portal::throttle('pnew:' . $this->tid . ':' . $c['email'], 10, 3600)) {
            $this->tooMany();
        }
        try {
            $files = Setup::get('portal_attachments', $this->tid) === '1' ? Portal::uploads() : [];
            $id = Tickets::asSystem(fn () => Tickets::create([
                'subject' => $subject, 'channel' => 'portal', 'requester_email' => $c['email'], 'requester_name' => $c['name'] ?: null,
                'contact_id' => $c['contact_id'], 'category_id' => $cat ?: null, 'fields' => $vals,
            ], ['kind' => 'customer', 'html' => Portal::textHtml($message), 'from_email' => $c['email'], 'from_name' => $c['name'] ?: null, 'via' => 'portal', 'files' => $files]));
        } catch (RuntimeException $e) {
            Session::flash('_errors', ['files' => $e->getMessage()]);
            Session::flash('_old', ['subject' => $subject, 'message' => $message, 'category_id' => (string) $cat]);
            redirect($this->base('/tickets/new'));
        }
        $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$id]);
        $this->autoReply($t);
        Session::flash('portal_ok', 'Το αίτημά σας καταχωρίστηκε με αριθμό ' . $t['number'] . '.');
        redirect($this->base('/tickets/' . rawurlencode((string) $t['number'])));
    }

    private function autoReply(array $t): void
    {
        try {
            Inbound::autoReply($t);
        } catch (Throwable $e) {
            Tickets::log($e);
        }
    }

    private function myTicket(string $number): array
    {
        $c = $this->requireCustomer();
        $t = Portal::ticket($c, $this->tid, $number);
        if (!$t) {
            abort(404, 'Το αίτημα δεν βρέθηκε.');
        }
        return $t;
    }

    public function show(string $org, string $number): void
    {
        $this->boot($org);
        $t = $this->myTicket($number);
        $survey = db()->first('SELECT * FROM ticket_surveys WHERE ticket_id = ? AND sent_at IS NOT NULL', [$t['id']]);
        $surveyUrl = $survey && !Csat::expired($survey) ? $this->base('/survey/' . Csat::token($survey)) : null;
        // υπεύθυνοι που βλέπει ο πελάτης: μόνο ονόματα, κατά τη ρύθμιση της πύλης
        $show = Setup::get('portal_assignees', $this->tid);
        $handlers = $show === 'none' ? [] : array_column(\App\Tickets\Assignees::users((int) $t['id']), 'name');
        $handlers = $show === 'primary' ? array_slice($handlers, 0, 1) : $handlers;
        $this->page('ticket', [
            'handlers' => $handlers,
            'title' => $t['number'] . ' · ' . $t['subject'], 't' => $t, 'messages' => Portal::messages($t),
            'status' => Lists::one('statuses', $t['status_id']), 'canReply' => $t['status_category'] !== 'closed',
            'canClose' => Setup::get('portal_close', $this->tid) === '1' && Lists::isOpenCategory((string) $t['status_category']),
            'survey' => $survey, 'surveyUrl' => $surveyUrl, 'attachments' => Setup::get('portal_attachments', $this->tid) === '1',
        ]);
    }

    public function reply(string $org, string $number): void
    {
        $this->boot($org);
        $t = $this->myTicket($number);
        $c = $this->customer();
        $back = $this->base('/tickets/' . rawurlencode((string) $t['number']));
        $message = trim((string) ($_POST['message'] ?? ''));
        if ($message === '') {
            Session::flash('_errors', ['message' => 'Γράψτε το μήνυμά σας.']);
            redirect($back);
        }
        if ($t['status_category'] === 'closed') {
            Session::flash('portal_error', 'Το αίτημα έχει κλείσει. Ανοίξτε νέο αίτημα.');
            redirect($back);
        }
        if (!Portal::throttle('preply:' . $this->tid . ':' . $c['email'], 30, 3600)) {
            $this->tooMany();
        }
        try {
            $files = Setup::get('portal_attachments', $this->tid) === '1' ? Portal::uploads() : [];
            Tickets::asSystem(fn () => Tickets::addMessage((int) $t['id'], 'customer', Portal::textHtml($message), [
                'from_email' => $c['email'], 'from_name' => $c['name'] ?: null, 'contact_id' => $c['contact_id'], 'via' => 'portal', 'files' => $files,
            ]));
        } catch (RuntimeException $e) {
            Session::flash('_errors', ['files' => $e->getMessage()]);
            Session::flash('_old', ['message' => $message]);
            redirect($back);
        }
        Session::flash('portal_ok', 'Το μήνυμά σας στάλθηκε.');
        redirect($back . '#last');
    }

    public function close(string $org, string $number): void
    {
        $this->boot($org);
        $t = $this->myTicket($number);
        if (Setup::get('portal_close', $this->tid) === '1' && Lists::isOpenCategory((string) $t['status_category']) && ($sid = Lists::statusFor('solved'))) {
            Tickets::asSystem(static function () use ($t, $sid): void {
                Tickets::update($t, ['status_id' => $sid], null, false, true);
                Tickets::event((int) $t['id'], 'portal_closed');
            });
            Session::flash('portal_ok', 'Το αίτημα σημειώθηκε ως επιλυμένο. Ευχαριστούμε!');
        }
        redirect($this->base('/tickets/' . rawurlencode((string) $t['number'])));
    }

    public function file(string $org, string $id): void
    {
        $this->boot($org);
        $c = $this->requireCustomer();
        $f = Portal::file($c, $this->tid, (int) $id);
        if (!$f) {
            abort(404, 'Το αρχείο δεν βρέθηκε.');
        }
        Files::send((string) $f['path'], (string) $f['name'], (string) $f['mime'], false);
    }

    // ================================================================== φόρμα ιστοσελίδας

    private function formFor(string $key): array
    {
        $f = Portal::form($key);
        if (!$f || (int) $f['tenant_id'] !== $this->tid) {
            abort(404);
        }
        // Ενσωμάτωση μόνο στους ιστότοπους της λίστας· αλλιώς ισχύει το X-Frame-Options: DENY της εφαρμογής
        if ($origins = Portal::frameOrigins($f)) {
            header_remove('X-Frame-Options');
            header("Content-Security-Policy: frame-ancestors 'self' " . implode(' ', $origins));
        }
        return $f;
    }

    private function formPage(array $f, array $data = []): void
    {
        $pseudo = $this->pseudo($f['department_id'] ? (int) $f['department_id'] : null, $f['type_id'] ? (int) $f['type_id'] : null);
        view('portal/form', $data + [
            'title' => $f['title'] ?: $f['name'], 'form' => $f, 'org' => $this->tenant, 'base' => $this->base(), 'token' => Portal::formToken($f),
            'categories' => (int) $f['ask_category'] ? Portal::categories($this->tid, (int) $pseudo['department_id']) : [],
            'fieldRows' => (int) $f['custom_fields'] ? Portal::fieldRows($pseudo, (array) ($data['old']['cf'] ?? [])) : [],
            'embed' => input('embed') === '1', 'old' => $data['old'] ?? [], 'errors' => $data['errors'] ?? [], 'done' => $data['done'] ?? false,
        ], 'layouts/portal_embed');
    }

    public function form(string $org, string $key): void
    {
        $this->boot($org);
        $this->formPage($this->formFor($key));
    }

    public function submitForm(string $org, string $key): void
    {
        $this->boot($org);
        $f = $this->formFor($key);
        $old = ['name' => mb_substr(trim((string) input('name', '')), 0, 190), 'email' => mb_strtolower(mb_substr(trim((string) input('email', '')), 0, 190)),
            'phone' => mb_substr(trim((string) input('phone', '')), 0, 40), 'company' => mb_substr(trim((string) input('company', '')), 0, 190),
            'subject' => mb_substr(trim((string) input('subject', '')), 0, 200), 'message' => mb_substr(trim((string) ($_POST['message'] ?? '')), 0, 20000),
            'category_id' => (string) (int) input('category_id', 0), 'cf' => (array) ($_POST['cf'] ?? [])];
        // Anti-spam: κρυφό πεδίο, υπογεγραμμένο token με ελάχιστο χρόνο συμπλήρωσης, όρια ανά IP
        $spam = trim((string) ($_POST['website'] ?? '')) !== '' ? 'honeypot' : Portal::checkFormToken($f, (string) ($_POST['_ft'] ?? ''));
        if ($spam !== null) {
            if ($spam === 'fast' || $spam === 'expired') {
                $this->formPage($f, ['old' => $old, 'errors' => ['_form' => $spam === 'fast' ? 'Η φόρμα υποβλήθηκε πολύ γρήγορα. Δοκιμάστε ξανά.' : 'Η φόρμα έληξε. Δοκιμάστε ξανά.']]);
                return;
            }
            // honeypot / πλαστό token: «επιτυχία» χωρίς καταχώριση
            $this->formPage($f, ['done' => true]);
            return;
        }
        if (!Portal::throttle('pform:' . Portal::ipKey(), 5, 600) || !Portal::throttle('pformd:' . Portal::ipKey(), 30, 86400)) {
            $this->tooMany();
        }
        $errors = [];
        if ($old['name'] === '') {
            $errors['name'] = 'Συμπληρώστε το όνομά σας.';
        }
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Συμπληρώστε ένα έγκυρο email.';
        }
        if ($old['subject'] === '') {
            $errors['subject'] = 'Συμπληρώστε το θέμα.';
        }
        if ($old['message'] === '') {
            $errors['message'] = 'Γράψτε το μήνυμά σας.';
        }
        $pseudo = $this->pseudo($f['department_id'] ? (int) $f['department_id'] : null, $f['type_id'] ? (int) $f['type_id'] : null);
        $cat = (int) $old['category_id'];
        if (!(int) $f['ask_category'] || ($cat && !in_array($cat, array_map('intval', array_column(Portal::categories($this->tid, (int) $pseudo['department_id']), 'id')), true))) {
            $cat = 0;
        }
        $pseudo['category_id'] = $cat ?: null;
        $vals = [];
        if ((int) $f['custom_fields']) {
            [$vals, $fe] = Portal::fieldValues($pseudo, $old['cf']);
            $errors += $fe;
        }
        if ($errors) {
            $_SESSION['_flash']['_errors'] = $errors; // για τα πρόσθετα πεδία (partial) στο ίδιο αίτημα
            $this->formPage($f, ['old' => $old, 'errors' => $errors]);
            return;
        }
        if (Mailboxes::blocked($old['email'], $this->tid)) {
            $this->formPage($f, ['done' => true]);
            return;
        }
        $lines = [];
        if ((int) $f['ask_phone'] && $old['phone'] !== '') {
            $lines[] = 'Τηλέφωνο: ' . $old['phone'];
        }
        if ((int) $f['ask_company'] && $old['company'] !== '') {
            $lines[] = 'Εταιρεία: ' . $old['company'];
        }
        $html = Portal::textHtml($old['message']) . ($lines ? '<p><small>' . implode('<br>', array_map('e', $lines)) . '</small></p>' : '');
        $id = Tickets::asSystem(fn () => Tickets::create([
            'subject' => $old['subject'], 'channel' => 'web', 'requester_email' => $old['email'], 'requester_name' => $old['name'],
            'department_id' => $f['department_id'] ?: null, 'type_id' => $f['type_id'] ?: null, 'priority_id' => $f['priority_id'] ?: null,
            'category_id' => $cat ?: null, 'fields' => $vals,
        ], ['kind' => 'customer', 'html' => $html, 'from_email' => $old['email'], 'from_name' => $old['name'], 'via' => 'form:' . $f['id']]));
        db()->query('UPDATE ticket_forms SET submissions = submissions + 1 WHERE id = ?', [$f['id']]);
        $this->autoReply(db()->first('SELECT * FROM tickets WHERE id = ?', [$id]));
        $this->formPage($f, ['done' => true]);
    }

    // ================================================================== αξιολόγηση

    private function surveyFor(string $token): array
    {
        $s = Csat::find($token, $this->tid);
        if (!$s) {
            abort(404, 'Ο σύνδεσμος αξιολόγησης δεν ισχύει.');
        }
        return $s;
    }

    public function survey(string $org, string $token): void
    {
        $this->boot($org);
        $s = $this->surveyFor($token);
        $t = db()->first('SELECT number, subject FROM tickets WHERE id = ?', [$s['ticket_id']]);
        $pre = (int) input('s', 0);
        $this->page('survey', ['title' => 'Αξιολόγηση', 's' => $s, 't' => $t, 'token' => $token, 'expired' => Csat::expired($s),
            'scale' => Setup::get('csat_scale', $this->tid), 'withComment' => Setup::get('csat_comment', $this->tid) === '1',
            'pre' => $pre >= 1 && $pre <= 5 ? $pre : (int) $s['score'], 'thanks' => input('thanks') === '1']);
    }

    public function answerSurvey(string $org, string $token): void
    {
        $this->boot($org);
        $s = $this->surveyFor($token);
        if (Csat::expired($s)) {
            redirect($this->base('/survey/' . $token));
        }
        if (!Portal::throttle('psurvey:' . Portal::ipKey(), 20, 3600)) {
            $this->tooMany();
        }
        $score = (int) input('score', 0);
        if ($score < 1 || $score > 5 || (Setup::get('csat_scale', $this->tid) === '2' && !in_array($score, [1, 5], true))) {
            Session::flash('_errors', ['score' => 'Επιλέξτε βαθμολογία.']);
            redirect($this->base('/survey/' . $token));
        }
        Csat::answer($s, $score, Setup::get('csat_comment', $this->tid) === '1' ? (string) ($_POST['comment'] ?? '') : '');
        redirect($this->base('/survey/' . $token . '?thanks=1'));
    }
}
