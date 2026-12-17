<?php
declare(strict_types=1);

namespace App\Ai;

/**
 * Ψεύτικες απαντήσεις του βοηθού για τοπική ανάπτυξη (ai.fake). Μιμείται το Messages API:
 * στην ερώτηση ζητά ένα εργαλείο με βάση λέξεις-κλειδιά και στο αποτέλεσμα γράφει απάντηση από τα πραγματικά δεδομένα.
 */
final class CopilotFake
{
    public static function respond(array $messages, array $context, bool $web = false): array
    {
        $last = end($messages);
        if (is_string($last['content'])) {
            $q = mb_strtolower((string) preg_replace('#^<context>.*?</context>\s*#su', '', $last['content']));
            if ($web && array_filter(['διαδίκτυ', 'ίντερνετ', 'internet', 'web', 'google', 'online', 'νέα για', 'ειδήσεις'], static fn ($w) => str_contains($q, $w))) {
                return self::webSearch(trim($q));
            }
            [$tool, $input] = self::pick($q, $context);
            return [
                'stop_reason' => 'tool_use',
                'usage'       => ['input_tokens' => 0, 'output_tokens' => 0],
                'content'     => [
                    ['type' => 'text', 'text' => 'Ψάχνω στα δεδομένα…'],
                    ['type' => 'tool_use', 'id' => 'toolu_fake_' . bin2hex(random_bytes(4)), 'name' => $tool, 'input' => $input],
                ],
            ];
        }
        // Αποτέλεσμα εργαλείου → απάντηση
        $result = $last['content'][0] ?? [];
        $prev = $messages[count($messages) - 2]['content'] ?? [];
        $use = array_values(array_filter((array) $prev, static fn ($b) => ($b['type'] ?? '') === 'tool_use'))[0] ?? [];
        $data = json_decode((string) ($result['content'] ?? ''), true);
        return [
            'stop_reason' => 'end_turn',
            'usage'       => ['input_tokens' => 0, 'output_tokens' => 0],
            'content'     => [['type' => 'text', 'text' => self::write((string) ($use['name'] ?? ''), is_array($data) ? $data : [], !empty($result['is_error']) ? (string) $result['content'] : null)]],
        ];
    }

    /** Μίμηση αναζήτησης στο διαδίκτυο (σε μία απάντηση, όπως τα εργαλεία του server), χωρίς δίκτυο */
    private static function webSearch(string $q): array
    {
        $id = 'srvtoolu_fake_' . bin2hex(random_bytes(4));
        $r1 = ['url' => 'https://example.com/nea/softify-demo', 'title' => 'Δοκιμαστικό άρθρο ειδήσεων'];
        $r2 = ['url' => 'https://example.org/odigos', 'title' => 'Δοκιμαστικός οδηγός'];
        $cite = static fn (array $r) => ['type' => 'web_search_result_location', 'url' => $r['url'], 'title' => $r['title'], 'cited_text' => '…', 'encrypted_index' => 'fake'];
        return [
            'stop_reason' => 'end_turn',
            'usage'       => ['input_tokens' => 0, 'output_tokens' => 0],
            'content'     => [
                ['type' => 'text', 'text' => 'Ψάχνω στο διαδίκτυο…'],
                ['type' => 'server_tool_use', 'id' => $id, 'name' => 'web_search', 'input' => ['query' => mb_strimwidth($q, 0, 80, '')]],
                ['type' => 'web_search_tool_result', 'tool_use_id' => $id, 'content' => [
                    ['type' => 'web_search_result', 'url' => $r1['url'], 'title' => $r1['title'], 'encrypted_content' => 'fake', 'page_age' => null],
                    ['type' => 'web_search_result', 'url' => $r2['url'], 'title' => $r2['title'], 'encrypted_content' => 'fake', 'page_age' => null],
                ]],
                ['type' => 'text', 'text' => "*(Δοκιμαστική απάντηση — ψεύτικη λειτουργία AI)*\n\nΒρήκα δύο σχετικές σελίδες. Σύμφωνα με την πρώτη, "],
                ['type' => 'text', 'text' => 'το θέμα συζητείται αυτή την εβδομάδα', 'citations' => [$cite($r1)]],
                ['type' => 'text', 'text' => ', ενώ η δεύτερη εξηγεί '],
                ['type' => 'text', 'text' => 'τα βασικά βήματα', 'citations' => [$cite($r2)]],
                ['type' => 'text', 'text' => ".\n\n- Πηγή: [example.com](https://example.com/nea/softify-demo)"],
            ],
        ];
    }

    private static function pick(string $q, array $ctx): array
    {
        $has = static fn (string ...$w) => (bool) array_filter($w, static fn ($x) => str_contains($q, $x));
        $email = ($ctx['entity_type'] ?? '') === 'email' && !empty($ctx['entity_id']) ? (string) $ctx['entity_id'] : null;
        return match (true) {
            $has('απάντησ', 'απαντησ', 'γράψε email', 'στείλε email') => ['propose_email', $email
                ? ['reply_to_id' => $email, 'body' => "Καλησπέρα σας,\n\nΣας ευχαριστούμε για το μήνυμά σας. Θα επανέλθουμε σύντομα.\n\nΜε εκτίμηση"]
                : ['to' => 'info@protypo-iatriko.gr', 'subject' => 'Ενημέρωση (ψεύτικη πρόταση)', 'body' => "Καλησπέρα σας,\n\nΣας στέλνουμε την ενημέρωση που ζητήσατε.\n\nΜε εκτίμηση"]],
            $has('κλείσε συνάντηση', 'κλείσε ραντεβού', 'όρισε συνάντηση', 'προγραμμάτισε') => ['propose_event', [
                'subject' => 'Συνάντηση (ψεύτικη πρόταση)', 'start' => date('Y-m-d', strtotime('+1 weekday')) . 'T12:00', 'attendees' => 'info@protypo-iatriko.gr', 'teams' => true,
            ]],
            ($ctx['entity_type'] ?? '') === 'company' && !empty($ctx['entity_id']) && $has('βάλε', 'άλλαξε', 'αλλαξε', 'ενημέρωσε', 'διόρθωσε') => ['propose_company_update', [
                'company_id' => (int) $ctx['entity_id'],
                'changes'    => preg_match('/\b(\d{9})\b/u', $q, $m) ? ['vat_number' => $m[1]] : ['phone' => '210 1234567'],
            ]],
            ($ctx['entity_type'] ?? '') === 'contact' && !empty($ctx['entity_id']) && $has('βάλε', 'άλλαξε', 'αλλαξε', 'ενημέρωσε', 'διόρθωσε') => ['propose_contact_update', [
                'contact_id' => (int) $ctx['entity_id'],
                'changes'    => preg_match('/[\w.+-]+@[\w-]+\.[\w.]+/u', $q, $m) ? ['email' => $m[0]] : ['job_title' => 'Διευθυντής πωλήσεων', 'lifecycle' => 'customer'],
            ]],
            $has('ελεύθερ', 'διαθέσιμ', 'κενό') => ['find_free_slots', ['days' => 5, 'duration_minutes' => 60]],
            $email !== null && $has('email', 'μέιλ', 'mail', 'σύνοψ', 'αυτό') => ['read_email', ['id' => $email]],
            $has('email', 'μέιλ', 'mail', 'αδιάβαστ', 'εισερχ') => ['search_emails', ['unread_only' => $has('αδιάβαστ'), 'limit' => 8]],
            $has('ημερολόγ', 'συνάντησ', 'ραντεβού', 'εβδομάδα') => ['list_calendar', ['days' => 7]],
            $has('υπενθύμ', 'θύμισέ', 'θυμισε', 'φτιάξε εργασία', 'σημείωσ') => ['propose_activity', [
                'type' => $has('σημείωσ') ? 'note' : 'task', 'subject' => 'Επικοινωνία για την προσφορά (ψεύτικη πρόταση)',
                'due_at' => date('Y-m-d', strtotime('+1 day')) . 'T10:00', 'priority' => 'normal',
            ] + (($ctx['entity_type'] ?? '') === 'company' ? ['company_id' => (int) $ctx['entity_id']] : [])],
            $has('καταγραφ', 'ποιος άλλαξε', 'ποιος αλλαξε', 'ποιος έκανε', 'συνδέθηκ', 'ιστορικ') => ['search_audit_log', ['days' => 7, 'limit' => 10]
                + (($ctx['entity_type'] ?? '') && ($ctx['entity_id'] ?? '') ? ['entity_type' => $ctx['entity_type'], 'entity_id' => (string) $ctx['entity_id']] : [])],
            $has('τιμολόγ', 'τιμολογ', 'ληξιπρόθεσμ', 'απλήρωτ') => ['search_documents', ['type' => 'invoice', 'overdue_only' => $has('ληξιπρ', 'απλήρωτ'), 'limit' => 10]],
            $has('προσφορ') => ['search_documents', ['type' => 'quote', 'limit' => 10]],
            $has('πωλήσ', 'πωλησ', 'νούμερ', 'μήνα', 'τζίρο', 'pipeline') => ['sales_overview', ['period' => 'month']],
            $has('ευκαιρ', 'deal') => ['search_deals', ['status' => 'open', 'sort' => 'amount', 'limit' => 10]],
            $has('δραστηρ', 'σήμερα', 'εκκρεμ', 'καθυστερ') => ['list_activities', ['when' => $has('καθυστερ') ? 'overdue' : 'all_open', 'mine' => true, 'limit' => 10]],
            $has('επαφ') => ['search_contacts', ['limit' => 10]],
            ($ctx['entity_type'] ?? '') === 'company' && !empty($ctx['entity_id']) => ['get_company', ['id' => (int) $ctx['entity_id']]],
            ($ctx['entity_type'] ?? '') === 'deal' && !empty($ctx['entity_id']) => ['get_deal', ['id' => (int) $ctx['entity_id']]],
            default => ['search_companies', ['sort' => 'open_value', 'limit' => 8]],
        };
    }

    private static function write(string $tool, array $d, ?string $error): string
    {
        if ($error !== null || isset($d['error'])) {
            return 'Δεν μπόρεσα να βρω τα στοιχεία: ' . ($d['error'] ?? $error);
        }
        $eur = static fn ($v) => number_format((float) $v, 2, ',', '.') . ' €';
        $lines = ['*(Δοκιμαστική απάντηση — ψεύτικη λειτουργία AI)*', ''];
        switch ($tool) {
            case 'propose_activity':
                return "Ετοίμασα την εργασία. Πατήστε **Δημιουργία** στην κάρτα για να αποθηκευτεί.";
            case 'propose_company_update':
            case 'propose_contact_update':
                return "Ετοίμασα την αλλαγή. Ελέγξτε το «πριν → μετά» και πατήστε **Αποθήκευση** στην κάρτα."
                    . (!empty($d['warnings']) ? "\n\n" . implode("\n", array_map(static fn ($w) => '- ⚠ ' . $w, $d['warnings'])) : '');
            case 'propose_email':
                return "Ετοίμασα το email. Ελέγξτε ή διορθώστε το κείμενο και πατήστε **Αποστολή** στην κάρτα.";
            case 'propose_event':
                return "Ετοίμασα τη συνάντηση. Πατήστε **Προσθήκη στο ημερολόγιο** στην κάρτα για να δημιουργηθεί στο Outlook.";
            case 'search_emails':
                $lines[] = "Βρήκα **{$d['count']}** email:";
                foreach ($d['emails'] ?? [] as $m) {
                    $who = isset($m['crm']) ? ' · CRM: [' . ($m['crm']['contact'] ?? $m['crm']['company']) . '](' . $m['crm']['url'] . ')' : '';
                    $lines[] = '- ' . (!empty($m['unread']) ? '**●** ' : '') . "[{$m['subject']}]({$m['url']}) — " . preg_replace('/\s*<.*$/', '', $m['from']) . " · {$m['date']}{$who}";
                }
                break;
            case 'read_email':
                $lines[] = "**[{$d['subject']}]({$d['url']})**";
                $lines[] = "Από: {$d['from']} · {$d['date']}";
                $lines[] = '';
                $lines[] = 'Σύνοψη: ' . mb_strimwidth((string) preg_replace('/\s+/u', ' ', (string) ($d['body'] ?? '')), 0, 240, '…');
                if (!empty($d['attachments'])) {
                    $lines[] = '- Συνημμένα: ' . implode(', ', $d['attachments']);
                }
                break;
            case 'list_calendar':
                $lines[] = "Από {$d['from']} έως {$d['to']}: **{$d['count']}** συναντήσεις.";
                foreach (array_slice($d['events'] ?? [], 0, 10) as $e) {
                    $lines[] = '- ' . date('D d/m H:i', strtotime($e['start'])) . " · [{$e['subject']}]({$e['url']})" . (!empty($e['location']) ? " · {$e['location']}" : '');
                }
                break;
            case 'find_free_slots':
                $lines[] = 'Ελεύθερα διαστήματα για ' . $d['duration_minutes'] . ' λεπτά:';
                foreach (array_slice($d['free_slots'] ?? [], 0, 8) as $s) {
                    $lines[] = "- {$s['day']} {$s['date']}: {$s['free_from']}–{$s['free_until']}";
                }
                break;
            case 'get_company':
                $c = $d['company'] ?? [];
                $lines[] = "**[{$c['name']}]({$c['url']})** · " . ($c['city'] ?? '—');
                $lines[] = '- Επαφές: ' . count($d['contacts'] ?? []);
                $lines[] = '- Ευκαιρίες: ' . count($d['deals'] ?? []);
                $lines[] = '- Πρόσφατες δραστηριότητες: ' . count($d['activities'] ?? []);
                break;
            case 'get_deal':
                $x = $d['deal'] ?? [];
                $lines[] = "**[{$x['title']}]({$x['url']})** — " . ($x['stage'] ?? '') . ', ' . $eur($x['amount'] ?? 0);
                break;
            case 'sales_overview':
                $lines[] = '**Ανοιχτό pipeline ανά στάδιο:**';
                foreach ($d['open_pipeline_by_stage'] ?? [] as $s) {
                    $lines[] = "- {$s['stage']}: {$s['deals']} ευκαιρίες, " . $eur($s['amount']);
                }
                if (isset($d['invoices'])) {
                    $lines[] = '';
                    $lines[] = 'Τιμολογήθηκαν ' . $eur($d['invoices']['invoiced']) . ', εισπράχθηκαν ' . $eur($d['invoices']['collected']) . '.';
                }
                break;
            case 'search_audit_log':
                $lines[] = "Βρήκα **{$d['total']}** ενέργειες. Οι πιο πρόσφατες:";
                foreach (array_slice($d['events'] ?? [], 0, 6) as $e) {
                    $lines[] = '- ' . date('d/m H:i', strtotime($e['created_at'])) . ' · ' . ($e['user'] ?? 'σύστημα') . ' · ' . ($e['description'] ?? $e['action']);
                }
                break;
            default:
                $list = $d['companies'] ?? $d['deals'] ?? $d['contacts'] ?? $d['activities'] ?? $d['documents'] ?? [];
                $lines[] = 'Βρήκα **' . ($d['total'] ?? count($list)) . '** αποτελέσματα:';
                foreach (array_slice($list, 0, 8) as $r) {
                    $name = $r['name'] ?? $r['title'] ?? $r['subject'] ?? $r['number'] ?? trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
                    $extra = isset($r['amount']) ? ' — ' . $eur($r['amount']) : (isset($r['open_value']) ? ' — ανοιχτά ' . $eur($r['open_value']) : (isset($r['total']) ? ' — ' . $eur($r['total']) : ''));
                    $lines[] = "- [{$name}]({$r['url']}){$extra}";
                }
        }
        return implode("\n", $lines);
    }
}
