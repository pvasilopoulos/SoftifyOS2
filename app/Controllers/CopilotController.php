<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Ai\Copilot;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Tenant;
use App\Crm\Events;
use App\Crm\Scope;
use App\Integrations\Claude;
use RuntimeException;

/** Ο βοηθός σε κάθε σελίδα (πάνελ «Ρώτα το AI») */
final class CopilotController extends Controller
{
    public function __construct()
    {
        if (!Claude::enabled()) {
            json(['ok' => false, 'error' => 'Ο AI βοηθός δεν είναι ενεργός. Ρυθμίσεις → AI βοηθός.'], 503);
        }
    }

    /** POST /ai/copilot */
    public function ask(): void
    {
        $message = mb_substr(trim((string) input('message', '')), 0, 4000);
        if ($message === '') {
            json(['ok' => false, 'error' => 'Γράψτε μια ερώτηση.'], 422);
        }
        $context = [
            'path'        => mb_substr((string) input('path', ''), 0, 255),
            'title'       => mb_substr((string) input('page_title', ''), 0, 150),
            'entity_type' => in_array(input('entity_type'), ['company', 'contact', 'deal', 'branch', 'quote', 'invoice', 'activity'], true) ? input('entity_type') : null,
            'entity_id'   => ctype_digit((string) input('entity_id', '')) ? (int) input('entity_id') : null,
        ];
        @set_time_limit(300);
        try {
            $out = Copilot::ask(((int) input('conversation_id', 0)) ?: null, $message, $context);
        } catch (RuntimeException $e) {
            json(['ok' => false, 'error' => $e->getMessage()], 502);
        }
        Audit::log('ai.copilot', 'Ερώτηση στον AI βοηθό', null, null, [
            'conversation' => $out['conversation_id'],
            'question'     => mb_strimwidth($message, 0, 300, '…'),
            'tools'        => array_values(array_unique(array_column($out['steps'], 'tool'))),
        ]);
        json(['ok' => true] + $out);
    }

    /** GET /ai/copilot/conversations */
    public function conversations(): void
    {
        json(['ok' => true, 'items' => db()->all(
            'SELECT id, title, updated_at FROM ai_conversations WHERE user_id = ? AND (tenant_id <=> ?) ORDER BY updated_at DESC LIMIT 20',
            [Auth::id(), Tenant::id()]
        )]);
    }

    /** GET /ai/copilot/{id} */
    public function show(string $id): void
    {
        try {
            $conv = Copilot::find((int) $id);
        } catch (RuntimeException $e) {
            json(['ok' => false, 'error' => $e->getMessage()], 404);
        }
        json(['ok' => true, 'id' => (int) $conv['id'], 'title' => $conv['title'], 'messages' => Copilot::transcript($conv)]);
    }

    /** POST /ai/copilot/{id}/delete */
    public function destroy(string $id): void
    {
        db()->delete('ai_conversations', 'id = ? AND user_id = ?', [(int) $id, Auth::id()]);
        json(['ok' => true]);
    }

    /** POST /ai/copilot/{id}/proposal — αποδοχή ή απόρριψη πρότασης του AI */
    public function proposal(string $id): void
    {
        try {
            $conv = Copilot::find((int) $id);
        } catch (RuntimeException $e) {
            json(['ok' => false, 'error' => $e->getMessage()], 404);
        }
        $proposals = json_decode((string) $conv['proposals'], true) ?: [];
        $pid = (string) input('proposal_id', '');
        $p = $proposals[$pid] ?? null;
        if (!$p || $p['status'] !== 'pending') {
            json(['ok' => false, 'error' => 'Η πρόταση δεν είναι πλέον διαθέσιμη.'], 409);
        }
        $result = ['ok' => true];
        if (input('do') === 'accept') {
            if (!can('crm.activities.create')) {
                json(['ok' => false, 'error' => 'Δεν έχετε δικαίωμα δημιουργίας δραστηριοτήτων.'], 403);
            }
            $tid = (int) Tenant::id();
            $links = [];
            foreach (['company_id' => 'crm_companies', 'contact_id' => 'crm_contacts', 'deal_id' => 'crm_deals'] as $k => $table) {
                if (!empty($p['links'][$k]['id'])) {
                    $row = db()->first("SELECT id, owner_id FROM {$table} WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL", [(int) $p['links'][$k]['id'], $tid]);
                    $links[$k] = $row && Scope::canSee($row['owner_id']) ? (int) $row['id'] : null;
                }
            }
            if (!empty($links['deal_id']) && empty($links['company_id'])) {
                $links['company_id'] = ((int) db()->value('SELECT company_id FROM crm_deals WHERE id = ?', [$links['deal_id']])) ?: null;
            }
            $isNote = $p['type'] === 'note';
            $row = [
                'tenant_id'   => $tid,
                'type'        => $p['type'],
                'subject'     => $p['subject'],
                'body'        => $p['body'] !== '' ? $p['body'] : null,
                'company_id'  => $links['company_id'] ?? null,
                'contact_id'  => $links['contact_id'] ?? null,
                'deal_id'     => $links['deal_id'] ?? null,
                'due_at'      => $isNote ? null : $p['due_at'],
                'priority'    => $p['priority'],
                'assigned_to' => Auth::id(),
                'done_at'     => $isNote ? now() : null,
                'created_by'  => Auth::id(),
                'created_at'  => now(),
            ];
            $aid = db()->insert('crm_activities', $row);
            Audit::log('crm.activity_created', ($isNote ? 'Σημείωση (πρόταση AI): ' : 'Δραστηριότητα (πρόταση AI): ') . $p['subject'], 'activity', $aid, ['via' => 'ai.copilot']);
            Events::emit('activity.created', 'activity', $aid, ['id' => $aid] + $row);
            $p['status'] = 'accepted';
            $p['activity_id'] = $aid;
            $result += ['message' => $isNote ? 'Η σημείωση αποθηκεύτηκε.' : 'Η δραστηριότητα δημιουργήθηκε.', 'url' => url('/crm/activities/' . $aid . '/edit')];
        } else {
            $p['status'] = 'dismissed';
            $result['message'] = 'Η πρόταση απορρίφθηκε.';
        }
        $proposals[$pid] = $p;
        db()->update('ai_conversations', ['proposals' => json_encode($proposals, JSON_UNESCAPED_UNICODE)], 'id = ?', [$conv['id']]);
        json($result);
    }
}
