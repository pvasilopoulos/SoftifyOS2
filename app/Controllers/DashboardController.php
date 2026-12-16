<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Gate;
use App\Dashboard\Layouts;
use App\Dashboard\Widgets;

/**
 * Αρχική οθόνη με widgets. Η διάταξη ορίζεται ανά χρήστη, ρόλο ή οργανισμό (Layouts::resolve).
 * ?edit=user | role:<id> | org ανοίγει την επεξεργασία της αντίστοιχης διάταξης.
 */
final class DashboardController extends Controller
{
    public function index(): void
    {
        $uid = $this->userId();
        $resolved = Gate::resolve($uid);
        $current = Layouts::resolve($uid);
        $manage = Layouts::canManage();

        $edit = null;
        $widgets = $current['widgets'];
        $raw = (string) input('edit', '');
        if ($raw !== '') {
            [$scope, $sid] = $this->parseScope($raw, $current['role_id']);
            if ($scope === 'user' && !$current['locked']) {
                $edit = ['scope' => 'user', 'id' => $uid, 'exists' => $current['has_own']];
            } elseif ($scope !== 'user' && $manage && ($scope === 'org' || isset(Gate::allRoles()[$sid]))) {
                $row = Layouts::get($scope, $sid);
                $fallback = $scope === 'role' ? Layouts::get('org', 0) : null;
                $widgets = $row['widgets'] ?? $fallback['widgets'] ?? Layouts::defaults();
                $edit = ['scope' => $scope, 'id' => $sid, 'exists' => (bool) $row, 'locked' => (bool) ($row['locked'] ?? false)];
            }
        }

        $roles = [];
        if ($manage) {
            foreach (Gate::allRoles() as $r) {
                $roles[] = ['id' => (int) $r['id'], 'label' => $r['label'], 'level' => (int) $r['level']];
            }
            usort($roles, static fn ($a, $b) => $b['level'] <=> $a['level']);
        }

        view('dashboard/index', [
            'title'    => 'Πίνακας ελέγχου',
            'resolved' => $resolved,
            'current'  => $current,
            'widgets'  => $widgets,
            'edit'     => $edit,
            'manage'   => $manage,
            'roles'    => $roles,
            'overview' => $manage ? Layouts::overview() : [],
            'library'  => $edit ? $this->library($edit['scope']) : [],
        ]);
    }

    /** Αποθήκευση διάταξης */
    public function save(): void
    {
        [$scope, $sid] = $this->target();
        $widgets = Layouts::sanitize($_POST['widgets'] ?? []);
        Layouts::save($scope, $sid, $widgets, !empty($_POST['locked']));
        if ($scope !== 'user') {
            Audit::log('dashboard.layout_saved', 'Διάταξη αρχικής: ' . $this->scopeLabel($scope, $sid) . ' (' . count($widgets) . ' widgets)', 'dashboard', $sid ?: null);
        }
        json(['ok' => true, 'message' => 'Η διάταξη αποθηκεύτηκε · ' . $this->scopeLabel($scope, $sid)]);
    }

    /** Επαναφορά: διαγραφή της διάταξης ώστε να ισχύει η επόμενη στη σειρά */
    public function reset(): void
    {
        [$scope, $sid] = $this->target();
        Layouts::reset($scope, $sid);
        if ($scope !== 'user') {
            Audit::log('dashboard.layout_reset', 'Επαναφορά διάταξης αρχικής: ' . $this->scopeLabel($scope, $sid), 'dashboard', $sid ?: null);
        }
        json(['ok' => true, 'message' => 'Έγινε επαναφορά']);
    }

    /** Προεπισκόπηση ενός widget (για προσθήκη/ρυθμίσεις χωρίς ανανέωση) */
    public function widget(): void
    {
        $key = (string) ($_POST['key'] ?? '');
        if (!Widgets::exists($key)) {
            json(['error' => 'Άγνωστο widget'], 422);
        }
        $w = ['key' => $key, 'settings' => Widgets::cleanSettings($key, $_POST['settings'] ?? [])];
        json(['html' => Widgets::render($w), 'title' => Widgets::title($w), 'settings' => $w['settings']]);
    }

    // ------------------------------------------------------------------

    private function parseScope(string $raw, ?int $roleId): array
    {
        if ($raw === 'org') {
            return ['org', 0];
        }
        if (preg_match('/^role:(\d+)$/', $raw, $m)) {
            return ['role', (int) $m[1]];
        }
        if ($raw === 'role' && $roleId) {
            return ['role', $roleId];
        }
        return ['user', $this->userId()];
    }

    /** Ποια διάταξη αλλάζει το αίτημα, με έλεγχο δικαιωμάτων */
    private function target(): array
    {
        $scope = (string) ($_POST['scope'] ?? 'user');
        $uid = $this->userId();
        if ($scope === 'user') {
            if (Layouts::resolve($uid)['locked']) {
                json(['error' => 'Η διάταξη είναι κλειδωμένη από τον διαχειριστή.'], 403);
            }
            return ['user', $uid];
        }
        if (!Layouts::canManage()) {
            json(['error' => 'Δεν έχετε δικαίωμα να αλλάξετε διατάξεις ρόλων ή οργανισμού.'], 403);
        }
        if ($scope === 'org') {
            return ['org', 0];
        }
        $sid = (int) ($_POST['scope_id'] ?? 0);
        if ($scope !== 'role' || !isset(Gate::allRoles()[$sid])) {
            json(['error' => 'Άγνωστος ρόλος'], 422);
        }
        return ['role', $sid];
    }

    private function scopeLabel(string $scope, int $sid): string
    {
        return match ($scope) {
            'org'   => 'Όλος ο οργανισμός',
            'role'  => 'Ρόλος «' . (Gate::allRoles()[$sid]['label'] ?? $sid) . '»',
            default => 'Μόνο για μένα',
        };
    }

    /** Βιβλιοθήκη: για ρόλο/οργανισμό όλα τα widgets (κάθε χρήστης θα δει όσα του επιτρέπονται) */
    private function library(string $scope): array
    {
        $own = Widgets::library();
        if ($scope === 'user') {
            return $own;
        }
        $out = [];
        foreach (Widgets::ALL as $k => $w) {
            $out[$k] = $own[$k] ?? ['label' => $w[0], 'description' => $w[1], 'icon' => $w[2], 'svg' => icon($w[2], 15), 'category' => $w[4], 'size' => $w[5], 'settings' => Widgets::schema($k), 'restricted' => true];
            $out[$k]['perms'] = $w[3];
        }
        return $out;
    }
}
