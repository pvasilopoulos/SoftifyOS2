<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Crypto;
use App\Core\Session;
use App\Core\Settings;
use App\Integrations\Claude;

/** Ρυθμίσεις του SoftiAI: κλειδί API (κρυπτογραφημένο), μοντέλο, ενεργοποίηση, χρήση */
final class AiSettingsController extends Controller
{
    public function index(): void
    {
        $usage = db()->first(
            "SELECT COUNT(*) n, COALESCE(SUM(input_tokens), 0) inp, COALESCE(SUM(output_tokens), 0) outp,
                    SUM(status = 'error') errors, COUNT(DISTINCT user_id) users
             FROM ai_requests WHERE created_at >= NOW() - INTERVAL 30 DAY"
        );
        view('settings/ai', [
            'title'    => 'SoftiAI',
            'enabled'  => setting('ai_enabled', '0') === '1',
            'model'    => Claude::model(),
            'web'      => \App\Ai\Copilot::webEnabled(),
            'hasKey'   => Claude::apiKey() !== '',
            'fake'     => Claude::fake(),
            'usage'    => $usage,
            'byFeature' => db()->all("SELECT feature, COUNT(*) n, SUM(status = 'error') errors, ROUND(AVG(duration_ms)) ms FROM ai_requests WHERE created_at >= NOW() - INTERVAL 30 DAY GROUP BY feature ORDER BY n DESC"),
            'lastError' => db()->first("SELECT error, created_at FROM ai_requests WHERE status = 'error' ORDER BY id DESC LIMIT 1"),
            'readonly' => !can('settings.edit'),
        ]);
    }

    public function save(): void
    {
        $enabled = !empty($_POST['ai_enabled']) ? '1' : '0';
        $model = (string) ($_POST['ai_model'] ?? Claude::DEFAULT_MODEL);
        if (!isset(Claude::MODELS[$model])) {
            $model = Claude::DEFAULT_MODEL;
        }
        $web = !empty($_POST['ai_web_search']) ? '1' : '0';
        $before = ['ai_enabled' => setting('ai_enabled', '0'), 'ai_model' => Claude::model(), 'ai_web_search' => setting('ai_web_search', '1')];
        $after = ['ai_enabled' => $enabled, 'ai_model' => $model, 'ai_web_search' => $web];
        foreach ($after as $k => $v) {
            Settings::set($k, $v);
        }
        $changes = Audit::diff($before, $after, array_keys($after));

        // Το κλειδί αλλάζει μόνο όταν δοθεί νέο, αποθηκεύεται κρυπτογραφημένο και δεν εμφανίζεται ποτέ ξανά
        $key = trim((string) ($_POST['ai_api_key'] ?? ''));
        if (!empty($_POST['ai_api_key_clear'])) {
            Settings::set('ai_api_key', '');
            $changes['ai_api_key'] = ['from' => '••••', 'to' => '—'];
        } elseif ($key !== '') {
            if (!preg_match('/^sk-ant-[A-Za-z0-9_\-]{20,}$/', $key)) {
                Session::flash('_errors', ['ai_api_key' => 'Το κλειδί API του Anthropic ξεκινά με sk-ant-.']);
                redirect('/settings/ai');
            }
            Settings::set('ai_api_key', Crypto::encrypt($key));
            $changes['ai_api_key'] = ['from' => '••••', 'to' => '•••• (νέο)'];
        }
        if ($changes) {
            Audit::log('settings.ai', 'Αλλαγή ρυθμίσεων SoftiAI', 'settings', null, $changes);
        }
        if ($enabled === '1' && Claude::apiKey() === '' && !Claude::fake()) {
            Session::toast('warning', 'Το SoftiAI θα λειτουργήσει μόλις αποθηκευτεί κλειδί API.');
        } else {
            Session::toast('success', $changes ? 'Οι ρυθμίσεις AI αποθηκεύτηκαν.' : 'Δεν υπήρχαν αλλαγές.');
        }
        redirect('/settings/ai');
    }
}
