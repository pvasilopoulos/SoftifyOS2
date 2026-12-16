<?php
declare(strict_types=1);

namespace App\Integrations;

use App\Core\Crypto;
use App\Core\Tenant;
use RuntimeException;
use Throwable;

/**
 * Κλήσεις στο Claude (Anthropic Messages API) με απευθείας HTTP — το έργο δεν χρησιμοποιεί Composer.
 *
 * Κάθε κλήση ζητά δομημένη απάντηση JSON (output_config.format) με δικό της σχήμα, ώστε ο κώδικας
 * να διαβάζει πεδία και όχι ελεύθερο κείμενο. Το κλειδί API αποθηκεύεται κρυπτογραφημένο στις ρυθμίσεις.
 * Τοπικά, με config ai.fake = true, επιστρέφονται ψεύτικες απαντήσεις χωρίς δίκτυο (για ανάπτυξη UI).
 */
final class Claude
{
    public const API = 'https://api.anthropic.com/v1/messages';
    public const VERSION = '2026-10-21';
    public const FALLBACK_BETA = 'server-side-fallback-2026-07-01';
    public const BINDING_BETA = 'thinking-binding-controls-2026-08-01';

    public const MODELS = [
        'claude-opus-5-5'   => 'Claude Opus 5.5 — η καλύτερη ποιότητα (προτείνεται)',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5 — ταχύτερο, φθηνότερο',
        'claude-haiku-5-5'  => 'Claude Haiku 5.5 — το ταχύτερο, πολύ φθηνό',
    ];
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    public static function fake(): bool
    {
        return config('app.env') === 'local' && (bool) config('ai.fake', false);
    }

    public static function apiKey(): string
    {
        return (string) (Crypto::decrypt((string) setting('ai_api_key', '')) ?? '');
    }

    public static function model(): string
    {
        $m = (string) setting('ai_model', self::DEFAULT_MODEL);
        return isset(self::MODELS[$m]) ? $m : self::DEFAULT_MODEL;
    }

    /** Ενεργός: ενεργοποιημένος από τις ρυθμίσεις και με κλειδί (ή ψεύτικη λειτουργία τοπικά) */
    public static function enabled(): bool
    {
        return self::fake() || (setting('ai_enabled', '0') === '1' && self::apiKey() !== '');
    }

    public static function available(): bool
    {
        return self::enabled() && can('ai.use');
    }

    /**
     * Μία κλήση με δομημένη έξοδο. Επιστρέφει τον πίνακα που ταιριάζει στο $schema.
     *
     * @param string $feature  όνομα λειτουργίας για την καταγραφή χρήσης (και τις ψεύτικες απαντήσεις)
     * @param string $effort   low | medium | high
     */
    public static function json(string $feature, string $system, string $user, array $schema, string $effort = 'medium', ?array $entity = null): array
    {
        $started = microtime(true);
        $model = self::model();
        $usage = ['input_tokens' => 0, 'output_tokens' => 0];
        try {
            if (self::fake()) {
                $out = ClaudeFake::respond($feature, $user);
                usleep(400000);
            } else {
                [$out, $usage, $model] = self::call($model, $system, $user, $schema, $effort);
            }
            self::log($feature, $model, 'ok', $usage, $started, null, $entity);
            return $out;
        } catch (Throwable $e) {
            self::log($feature, $model, 'error', $usage, $started, $e->getMessage(), $entity);
            throw $e instanceof RuntimeException ? $e : new RuntimeException('Σφάλμα AI: ' . $e->getMessage(), 0, $e);
        }
    }

    /** @return array{0: array, 1: array, 2: string} */
    private static function call(string $model, string $system, string $user, array $schema, string $effort): array
    {
        $res = self::request([
            'model'         => $model,
            'max_tokens'    => 16000,
            'system'        => $system,
            'messages'      => [['role' => 'user', 'content' => $user]],
            'output_config' => [
                'effort' => $effort,
                'format' => ['type' => 'json_schema', 'schema' => $schema],
            ],
        ]);
        $usage = self::usage($res);
        $stop = (string) ($res['stop_reason'] ?? '');
        if ($stop === 'refusal') {
            throw new RuntimeException('Το AI αρνήθηκε να απαντήσει σε αυτό το αίτημα.');
        }
        if ($stop === 'max_tokens') {
            throw new RuntimeException('Η απάντηση του AI κόπηκε. Δοκιμάστε με λιγότερο κείμενο.');
        }
        $text = '';
        foreach ((array) ($res['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= (string) $block['text'];
            }
        }
        $out = json_decode($text, true);
        if (!is_array($out)) {
            throw new RuntimeException('Μη αναμενόμενη απάντηση από το AI.');
        }
        return [$out, $usage, (string) ($res['model'] ?? $model)];
    }

    /** @return array{input_tokens: int, output_tokens: int} */
    public static function usage(array $res): array
    {
        return [
            'input_tokens'  => (int) ($res['usage']['input_tokens'] ?? 0) + (int) ($res['usage']['cache_read_input_tokens'] ?? 0) + (int) ($res['usage']['cache_creation_input_tokens'] ?? 0),
            'output_tokens' => (int) ($res['usage']['output_tokens'] ?? 0),
        ];
    }

    /**
     * Ένα αίτημα στο Messages API (χωρίς επεξεργασία της απάντησης). Χρησιμοποιείται και από τον βοηθό με εργαλεία.
     * Προσθέτει την εφεδρεία μοντέλου σε περίπτωση άρνησης (όχι για Haiku).
     */
    public static function request(array $body, int $timeout = 120): array
    {
        $key = self::apiKey();
        if ($key === '') {
            throw new RuntimeException('Δεν έχει οριστεί κλειδί API για το SoftiAI.');
        }
        $model = (string) $body['model'];
        $headers = [
            'Content-Type: application/json',
            'x-api-key: ' . $key,
            'anthropic-version: ' . self::VERSION,
        ];
        // Αν οι φίλτρα ασφαλείας αρνηθούν το αίτημα, ο server το ξανατρέχει σε άλλο μοντέλο (όχι για Haiku)
        $betas = [];
        if ($model !== 'claude-haiku-5-5') {
            $body['fallbacks'] = 'default';
            $betas[] = self::FALLBACK_BETA;
        }
        if (isset($body['thinking']['block_binding'])) {
            $betas[] = self::BINDING_BETA;
        }
        if ($betas) {
            $headers[] = 'anthropic-beta: ' . implode(',', $betas);
        }

        $ch = curl_init(self::API);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('Δεν υπάρχει σύνδεση με την υπηρεσία AI: ' . $err);
        }
        $res = json_decode((string) $raw, true);
        if ($status >= 400 || !is_array($res)) {
            $msg = (string) ($res['error']['message'] ?? ('HTTP ' . $status));
            throw new RuntimeException(match (true) {
                $status === 401 => 'Το κλειδί API δεν είναι έγκυρο.',
                $status === 429 => 'Πολλά αιτήματα AI αυτή τη στιγμή. Δοκιμάστε ξανά σε λίγο.',
                $status === 529 || $status >= 500 => 'Η υπηρεσία AI δεν είναι διαθέσιμη προσωρινά.',
                default => 'Σφάλμα υπηρεσίας AI: ' . mb_substr($msg, 0, 200),
            });
        }
        return $res;
    }

    public static function log(string $feature, string $model, string $status, array $usage, float $started, ?string $error, ?array $entity): void
    {
        try {
            db()->insert('ai_requests', [
                'tenant_id'     => Tenant::id(),
                'user_id'       => \App\Core\Auth::id(),
                'feature'       => $feature,
                'entity_type'   => $entity[0] ?? null,
                'entity_id'     => isset($entity[1]) ? mb_substr((string) $entity[1], 0, 190) : null,
                'model'         => self::fake() ? 'fake' : $model,
                'status'        => $status,
                'input_tokens'  => $usage['input_tokens'] ?? 0,
                'output_tokens' => $usage['output_tokens'] ?? 0,
                'duration_ms'   => (int) ((microtime(true) - $started) * 1000),
                'error'         => $error !== null ? mb_substr($error, 0, 500) : null,
                'created_at'    => now(),
            ]);
        } catch (Throwable) {
            // η καταγραφή χρήσης δεν πρέπει να χαλά τη λειτουργία
        }
    }
}
