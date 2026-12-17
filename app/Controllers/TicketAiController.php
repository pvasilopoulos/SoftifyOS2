<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Tickets\Ai;
use App\Tickets\Tickets;
use RuntimeException;

/**
 * SoftiAI στη σελίδα του ticket (κλήσεις AJAX): σύνοψη, προτεινόμενη απάντηση, ταξινόμηση, ερώτηση στη γνώση.
 * Τίποτα δεν αλλάζει / στέλνεται από εδώ: οι προτάσεις εφαρμόζονται από τον χρήστη με τα κανονικά endpoints.
 */
final class TicketAiController extends CrmController
{
    private function ticket(string $id): array
    {
        if (!Ai::enabled()) {
            json(['error' => 'Το SoftiAI δεν είναι ενεργό για τα tickets (Ρυθμίσεις → Tickets → SoftiAI).'], 503);
        }
        if (!can('ai.use')) {
            json(['error' => 'Δεν έχετε δικαίωμα χρήσης του SoftiAI.'], 403);
        }
        $t = ctype_digit($id) ? Tickets::find((int) $id) : null;
        if (!$t) {
            json(['error' => 'Το ticket δεν βρέθηκε ή δεν έχετε πρόσβαση.'], 404);
        }
        return $t;
    }

    private function run(callable $fn): array
    {
        try {
            return $fn();
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 502);
        }
    }

    public function summary(string $id): void
    {
        $t = $this->ticket($id);
        $out = $this->run(fn () => Ai::summary($t, input('refresh') === '1'));
        if (!$out['cached']) {
            Audit::log('ai.ticket_summary', 'AI σύνοψη ticket ' . $t['number'], 'ticket', (int) $t['id']);
        }
        json(['ok' => true] + $out + ['sentiment_label' => Ai::SENTIMENTS[$out['sentiment']] ?? null]);
    }

    public function reply(string $id): void
    {
        $t = $this->ticket($id);
        if (!can('tickets.reply')) {
            json(['error' => 'Δεν έχετε δικαίωμα απάντησης.'], 403);
        }
        $out = $this->run(fn () => Ai::reply($t, trim((string) input('instruction', '')), (string) input('tone', '')));
        Audit::log('ai.ticket_reply', 'AI πρόταση απάντησης ticket ' . $t['number'], 'ticket', (int) $t['id']);
        json(['ok' => true] + $out);
    }

    public function classify(string $id): void
    {
        $t = $this->ticket($id);
        $out = $this->run(fn () => Ai::classify($t));
        $changes = Ai::changes($t, $out); // μόνο όσα διαφέρουν από τα τρέχοντα
        if ($out['sentiment']) {
            db()->update('tickets', ['sentiment' => $out['sentiment']] + ($t['language'] ? [] : array_filter(['language' => $out['language']])), 'id = ?', [$t['id']]);
        }
        json(['ok' => true, 'changes' => $changes, 'reason' => $out['reason'], 'sentiment' => $out['sentiment'], 'sentiment_label' => $out['labels']['sentiment'], 'language' => $out['language']]);
    }

    public function ask(string $id): void
    {
        $t = $this->ticket($id);
        $out = $this->run(fn () => Ai::ask($t, (string) input('question', '')));
        Audit::log('ai.ticket_ask', 'AI ερώτηση στη γνώση (ticket ' . $t['number'] . ')', 'ticket', (int) $t['id']);
        json(['ok' => true] + $out);
    }
}
