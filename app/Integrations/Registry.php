<?php
declare(strict_types=1);

namespace App\Integrations;

use App\Core\Crypto;
use App\Core\Tenant;
use App\Crm\Lists;
use DOMDocument;
use DOMXPath;
use RuntimeException;

/**
 * Άντληση στοιχείων επιχειρήσεων από τα δημόσια μητρώα, ανά οργανισμό:
 *  - ΑΑΔΕ: υπηρεσία «Αναζήτηση βασικών στοιχείων μητρώου» (RgWsPublic2, SOAP 1.2, κωδικοί ειδικής χρήσης)
 *  - ΓΕΜΗ: Open Data API του Business Portal (JSON, header api_key)
 *
 * Τα στοιχεία επιστρέφονται ενοποιημένα με τα ονόματα στηλών του crm_companies.
 * Σε «δοκιμαστική λειτουργία» δεν γίνεται καμία κλήση: επιστρέφονται ψεύτικα στοιχεία, σημειωμένα ως τέτοια.
 */
final class Registry
{
    public const AADE_URL = 'https://www1.gsis.gr/wsaade/RgWsPublic2/RgWsPublic2';
    public const GEMI_URL = 'https://opendata-api.businessportal.gr/api/opendata/v1';

    public const SOURCES = ['aade' => 'ΑΑΔΕ', 'gemi' => 'ΓΕΜΗ'];

    /** Πεδία πελάτη που μπορούν να ενημερωθούν από τα μητρώα: στήλη => ετικέτα */
    public const FIELDS = [
        'name'            => 'Επωνυμία',
        'trade_name'      => 'Διακριτικός τίτλος',
        'tax_office'      => 'ΔΟΥ',
        'gemi_number'     => 'Αρ. ΓΕΜΗ',
        'legal_form'      => 'Νομική μορφή',
        'kad_code'        => 'Κύριος ΚΑΔ',
        'kad_descr'       => 'Περιγραφή ΚΑΔ',
        'registry_status' => 'Κατάσταση μητρώου',
        'registry_active' => 'Ενεργή επιχείρηση',
        'start_date'      => 'Ημ. έναρξης / σύστασης',
        'stop_date'       => 'Ημ. διακοπής',
        'address'         => 'Διεύθυνση',
        'postal_code'     => 'ΤΚ',
        'city'            => 'Πόλη',
        'region_id'       => 'Νομός',
        'email'           => 'Email',
        'website'         => 'Website',
    ];

    /** Πεδία που προτείνονται τσεκαρισμένα στη μαζική ενημέρωση */
    public const DEFAULT_FIELDS = [
        'tax_office', 'gemi_number', 'legal_form', 'kad_code', 'kad_descr', 'registry_status', 'registry_active',
        'start_date', 'stop_date', 'address', 'postal_code', 'city', 'region_id',
    ];

    // ------------------------------------------------------------------ ρυθμίσεις

    public static function setting(string $key): string
    {
        return (string) Tenant::setting($key, '');
    }

    public static function secret(string $key): string
    {
        return (string) Crypto::decrypt(self::setting($key));
    }

    public static function testMode(): bool
    {
        return self::setting('registry_test_mode') === '1';
    }

    public static function aadeConfigured(): bool
    {
        return self::testMode() || (self::setting('registry_aade_user') !== '' && self::secret('registry_aade_pass') !== '');
    }

    public static function gemiConfigured(): bool
    {
        return self::testMode() || self::secret('registry_gemi_key') !== '';
    }

    /** Οι πηγές που είναι ρυθμισμένες */
    public static function available(): array
    {
        // Ανενεργή ενότητα στον οργανισμό → καμία πηγή (κρύβονται κουμπιά και άντληση στη φόρμα)
        if (!\App\Core\Modules::enabled('registry')) {
            return [];
        }
        return array_filter(['aade' => self::aadeConfigured(), 'gemi' => self::gemiConfigured()]);
    }

    // ------------------------------------------------------------------ ΑΦΜ

    /** Έλεγχος ψηφίου ελέγχου ελληνικού ΑΦΜ */
    public static function validAfm(string $afm): bool
    {
        if (!preg_match('/^\d{9}$/', $afm) || $afm === '000000000') {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 8; $i++) {
            $sum += (int) $afm[$i] * (2 ** (8 - $i));
        }
        return ($sum % 11) % 10 === (int) $afm[8];
    }

    /** ΑΦΜ από ελεύθερο κείμενο: κρατά τα ψηφία, αφαιρεί πρόθεμα EL/GR */
    public static function cleanAfm(?string $v): string
    {
        $v = strtoupper(trim((string) $v));
        $v = preg_replace('/^(EL|GR)/', '', $v);
        return preg_replace('/\D/', '', (string) $v);
    }

    // ------------------------------------------------------------------ άντληση

    /**
     * Στοιχεία από τις πηγές που δίνονται, ενοποιημένα. Η ΑΑΔΕ έχει προτεραιότητα στα φορολογικά στοιχεία,
     * το ΓΕΜΗ συμπληρώνει ό,τι λείπει (και δίνει πάντα Αρ. ΓΕΜΗ, email, website).
     * @return array{values: array<string, mixed>, info: array, errors: array<string, string>, test: bool}
     */
    public static function lookup(string $afm, array $sources, ?string $gemiNumber = null): array
    {
        $afm = self::cleanAfm($afm);
        $values = [];
        $info = [];
        $errors = [];
        $got = [];
        foreach (['aade', 'gemi'] as $src) {
            if (!in_array($src, $sources, true)) {
                continue;
            }
            try {
                $r = $src === 'aade' ? self::aade($afm) : self::gemi($afm, $gemiNumber);
                $got[$src] = $r['values'];
                $info[$src] = $r['info'];
            } catch (RuntimeException $e) {
                $errors[$src] = $e->getMessage();
            }
        }
        if (isset($got['aade'])) {
            $values = $got['aade'];
        }
        if (isset($got['gemi'])) {
            foreach ($got['gemi'] as $k => $v) {
                $authoritative = in_array($k, ['gemi_number', 'email', 'website'], true);
                if ($v !== null && $v !== '' && ($authoritative || !isset($values[$k]) || $values[$k] === '' || $values[$k] === null)) {
                    $values[$k] = $v;
                }
            }
        }
        return ['values' => $values, 'info' => $info, 'errors' => $errors, 'test' => self::testMode()];
    }

    /** ΑΑΔΕ RgWsPublic2: βασικά στοιχεία μητρώου για έναν ΑΦΜ */
    public static function aade(string $afm): array
    {
        if (!self::validAfm($afm)) {
            throw new RuntimeException('Μη έγκυρος ΑΦΜ.');
        }
        if (self::testMode()) {
            return self::fakeAade($afm);
        }
        $user = self::setting('registry_aade_user');
        $pass = self::secret('registry_aade_pass');
        if ($user === '' || $pass === '') {
            throw new RuntimeException('Δεν έχουν οριστεί οι κωδικοί ειδικής χρήσης της ΑΑΔΕ.');
        }
        $caller = self::cleanAfm(self::setting('registry_aade_caller_afm'));
        $x = static fn (string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<env:Envelope xmlns:env="http://www.w3.org/2003/05/soap-envelope" xmlns:ns1="http://rgwspublic2/RgWsPublic2Service" xmlns:ns2="http://rgwspublic2/RgWsPublic2"'
            . ' xmlns:ns3="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd">'
            . '<env:Header><ns3:Security><ns3:UsernameToken>'
            . '<ns3:Username>' . $x($user) . '</ns3:Username><ns3:Password>' . $x($pass) . '</ns3:Password>'
            . '</ns3:UsernameToken></ns3:Security></env:Header>'
            . '<env:Body><ns1:rgWsPublic2AfmMethod><ns1:INPUT_REC>'
            . '<ns2:afm_called_by>' . $x($caller) . '</ns2:afm_called_by>'
            . '<ns2:afm_called_for>' . $x($afm) . '</ns2:afm_called_for>'
            . '</ns1:INPUT_REC></ns1:rgWsPublic2AfmMethod></env:Body></env:Envelope>';
        [$status, $body] = self::http('POST', self::AADE_URL, [
            'Content-Type: application/soap+xml; charset=utf-8; action="http://rgwspublic2/RgWsPublic2Service:rgWsPublic2AfmMethod"',
        ], $xml, 'ΑΑΔΕ');
        return self::parseAade($body, $status);
    }

    /** Ανάλυση απάντησης RgWsPublic2 (SOAP) */
    public static function parseAade(string $body, int $status = 200): array
    {
        $doc = new DOMDocument();
        if (!@$doc->loadXML($body, LIBXML_NONET)) {
            throw new RuntimeException('Μη αναμενόμενη απάντηση από την ΑΑΔΕ (HTTP ' . $status . ').');
        }
        $xp = new DOMXPath($doc);
        $get = static function (string $name, $ctx = null) use ($xp): string {
            $n = $ctx ? $xp->query('.//*[local-name()="' . $name . '"]', $ctx) : $xp->query('//*[local-name()="' . $name . '"]');
            return $n && $n->length ? trim((string) $n->item(0)->textContent) : '';
        };
        $fault = $xp->query('//*[local-name()="Fault"]//*[local-name()="Text" or local-name()="faultstring"]');
        if ($fault && $fault->length) {
            throw new RuntimeException('ΑΑΔΕ: ' . trim($fault->item(0)->textContent));
        }
        $root = $xp->query('//*[local-name()="rg_ws_public2_result_rtType"]')->item(0) ?? $doc->documentElement;
        $errCode = $get('error_code', $root);
        if ($errCode !== '') {
            throw new RuntimeException('ΑΑΔΕ: ' . ($get('error_descr', $root) ?: $errCode));
        }
        $basic = $xp->query('.//*[local-name()="basic_rec"]', $root)->item(0);
        if (!$basic || $get('afm', $basic) === '') {
            throw new RuntimeException('Η ΑΑΔΕ δεν επέστρεψε στοιχεία για αυτόν τον ΑΦΜ.');
        }
        $b = static fn (string $k) => $get($k, $basic);
        $acts = [];
        foreach ($xp->query('.//*[local-name()="firm_act_tab"]/*[local-name()="item"]', $root) ?: [] as $it) {
            $acts[] = [
                'code' => $get('firm_act_code', $it), 'descr' => $get('firm_act_descr', $it),
                'kind' => $get('firm_act_kind', $it), 'kind_descr' => $get('firm_act_kind_descr', $it),
            ];
        }
        return self::fromAade([
            'afm' => $b('afm'), 'doy_descr' => $b('doy_descr'), 'onomasia' => $b('onomasia'), 'commer_title' => $b('commer_title'),
            'legal_status_descr' => $b('legal_status_descr'), 'postal_address' => $b('postal_address'), 'postal_address_no' => $b('postal_address_no'),
            'postal_zip_code' => $b('postal_zip_code'), 'postal_area_description' => $b('postal_area_description'),
            'regist_date' => $b('regist_date'), 'stop_date' => $b('stop_date'), 'deactivation_flag' => $b('deactivation_flag'),
            'deactivation_flag_descr' => $b('deactivation_flag_descr'), 'firm_flag_descr' => $b('firm_flag_descr'),
            'normal_vat_system_flag' => $b('normal_vat_system_flag'),
        ], $acts);
    }

    /** Μετατροπή εγγραφής ΑΑΔΕ σε πεδία πελάτη */
    private static function fromAade(array $r, array $acts): array
    {
        $main = null;
        foreach ($acts as $a) {
            if ($a['kind'] === '1' || mb_stripos($a['kind_descr'], 'ΚΥΡΙΑ') !== false) {
                $main = $a;
                break;
            }
        }
        $main ??= $acts[0] ?? null;
        $active = $r['deactivation_flag'] === '1' && $r['stop_date'] === '' && mb_stripos($r['firm_flag_descr'], 'ΠΡΩΗΝ') === false;
        $status = trim(implode(' · ', array_filter([$r['deactivation_flag_descr'], $r['firm_flag_descr']])));
        return [
            'values' => array_filter([
                'name'            => self::title($r['onomasia']),
                'trade_name'      => self::title($r['commer_title']),
                'tax_office'      => self::title($r['doy_descr']),
                'legal_form'      => $r['legal_status_descr'],
                'kad_code'        => $main ? self::kad((string) $main['code']) : null,
                'kad_descr'       => $main ? self::sentence($main['descr']) : null,
                'registry_status' => $status !== '' ? self::sentence($status) : null,
                'registry_active' => $active ? 1 : 0,
                'start_date'      => self::date($r['regist_date']),
                'stop_date'       => self::date($r['stop_date']),
                'address'         => self::title(trim($r['postal_address'] . ' ' . $r['postal_address_no'])),
                'postal_code'     => preg_replace('/\D/', '', $r['postal_zip_code']) ?: null,
                'city'            => self::title($r['postal_area_description']),
            ], static fn ($v) => $v !== null && $v !== ''),
            'info' => ['activities' => $acts, 'vat_system' => $r['normal_vat_system_flag']],
        ];
    }

    /** ΓΕΜΗ Open Data: αναζήτηση με ΑΦΜ (ή Αρ. ΓΕΜΗ) και πλήρη στοιχεία της επιχείρησης */
    public static function gemi(string $afm, ?string $gemiNumber = null): array
    {
        $gemiNumber = preg_replace('/\D/', '', (string) $gemiNumber);
        if ($afm !== '' && !self::validAfm($afm) && $gemiNumber === '') {
            throw new RuntimeException('Μη έγκυρος ΑΦΜ.');
        }
        if (self::testMode()) {
            return self::fakeGemi($afm, $gemiNumber);
        }
        $key = self::secret('registry_gemi_key');
        if ($key === '') {
            throw new RuntimeException('Δεν έχει οριστεί το api_key του ΓΕΜΗ.');
        }
        if ($gemiNumber === '') {
            $found = self::gemiGet('/companies?' . http_build_query(['afm' => $afm, 'resultsSize' => 5]), $key);
            $list = $found['searchResults'] ?? [];
            if (!$list) {
                throw new RuntimeException('Δεν βρέθηκε επιχείρηση στο ΓΕΜΗ με αυτόν τον ΑΦΜ.');
            }
            // Προτιμάται η έδρα (όχι υποκατάστημα) και η ενεργή εγγραφή
            usort($list, static fn ($a, $b) => [(int) !empty($a['isBranch'])] <=> [(int) !empty($b['isBranch'])]);
            $gemiNumber = (string) ($list[0]['arGemi'] ?? '');
        }
        $co = self::gemiGet('/companies/' . rawurlencode($gemiNumber), $key);
        return self::fromGemi($co);
    }

    private static function gemiGet(string $path, string $key): array
    {
        [$status, $body] = self::http('GET', self::GEMI_URL . $path, ['Accept: application/json', 'api_key: ' . $key], null, 'ΓΕΜΗ');
        $data = json_decode($body, true);
        if ($status === 404) {
            throw new RuntimeException('Δεν βρέθηκε επιχείρηση στο ΓΕΜΗ.');
        }
        if ($status === 401 || $status === 403) {
            throw new RuntimeException('Το ΓΕΜΗ απέρριψε το api_key (HTTP ' . $status . ').');
        }
        if ($status === 429 || $status === 503) {
            throw new RuntimeException('Το ΓΕΜΗ είναι προσωρινά υπερφορτωμένο· δοκιμάστε ξανά σε λίγο.');
        }
        if ($status >= 400 || !is_array($data)) {
            $msg = is_array($data) && isset($data[0]['message']) ? (string) $data[0]['message'] : 'HTTP ' . $status;
            throw new RuntimeException('ΓΕΜΗ: ' . $msg);
        }
        return $data;
    }

    /** Μετατροπή εγγραφής ΓΕΜΗ σε πεδία πελάτη */
    private static function fromGemi(array $c): array
    {
        $acts = [];
        $main = null;
        foreach ((array) ($c['activities'] ?? []) as $a) {
            if (!empty($a['dtTo'])) {
                continue;
            }
            $row = ['code' => (string) ($a['activity']['id'] ?? ''), 'descr' => (string) ($a['activity']['descr'] ?? ''), 'kind_descr' => (string) ($a['type'] ?? '')];
            $acts[] = $row;
            if (!$main && mb_stripos($row['kind_descr'], 'κύρια') !== false) {
                $main = $row;
            }
        }
        $main ??= $acts[0] ?? null;
        $persons = [];
        foreach ((array) ($c['persons'] ?? []) as $p) {
            if (empty($p['dtTo'])) {
                $persons[] = ['name' => (string) ($p['personName'] ?: ($p['businessName'] ?? '')), 'role' => (string) ($p['role'] ?? '')];
            }
        }
        $statusDescr = (string) ($c['status']['descr'] ?? '');
        $active = $statusDescr === '' ? null : (int) (mb_stripos($statusDescr, 'ενεργ') !== false && mb_stripos($statusDescr, 'ανενεργ') === false);
        $prefecture = (string) ($c['prefecture']['descr'] ?? '');
        $website = trim((string) ($c['url'] ?? ''));
        if ($website !== '' && !preg_match('#^https?://#i', $website)) {
            $website = 'https://' . $website;
        }
        return [
            'values' => array_filter([
                'name'            => (string) ($c['coNameEl'] ?? ''),
                'trade_name'      => (string) (($c['coTitlesEl'] ?? [])[0] ?? ''),
                'gemi_number'     => isset($c['arGemi']) ? (string) $c['arGemi'] : null,
                'legal_form'      => (string) ($c['legalType']['descr'] ?? ''),
                'kad_code'        => $main ? self::kad($main['code']) : null,
                'kad_descr'       => $main ? self::sentence($main['descr']) : null,
                'registry_status' => $statusDescr,
                'registry_active' => $active,
                'start_date'      => self::date((string) ($c['incorporationDate'] ?? '')),
                'address'         => self::title(trim(($c['street'] ?? '') . ' ' . ($c['streetNumber'] ?? ''))),
                'postal_code'     => preg_replace('/\D/', '', (string) ($c['zipCode'] ?? '')) ?: null,
                'city'            => self::title((string) (($c['city'] ?? '') ?: preg_replace('/^(ΔΗΜΟΣ|Δήμος)\s+/u', '', (string) ($c['municipality']['descr'] ?? '')))),
                'region_id'       => $prefecture !== '' ? self::regionId($prefecture) : null,
                'email'           => strtolower(trim((string) ($c['email'] ?? ''))),
                'website'         => $website,
            ], static fn ($v) => $v !== null && $v !== ''),
            'info' => ['activities' => $acts, 'persons' => $persons, 'gemi_office' => (string) ($c['gemiOffice']['descr'] ?? '')],
        ];
    }

    // ------------------------------------------------------------------ σύγκριση & εφαρμογή

    /**
     * Διαφορές ανάμεσα στον πελάτη και στα στοιχεία του μητρώου.
     * @param string $mode fill = μόνο κενά πεδία · overwrite = κάθε διαφορετική τιμή
     * @return array<string, array{label:string, old:mixed, new:mixed, apply:bool}>
     */
    public static function diff(array $company, array $values, array $fields, string $mode = 'overwrite'): array
    {
        $out = [];
        foreach ($fields as $f) {
            if (!isset(self::FIELDS[$f]) || !array_key_exists($f, $values)) {
                continue;
            }
            $old = $company[$f] ?? null;
            $new = $values[$f];
            if (self::same($old, $new)) {
                continue;
            }
            $empty = $old === null || $old === '';
            $out[$f] = ['label' => self::FIELDS[$f], 'old' => $old, 'new' => $new, 'apply' => $mode === 'overwrite' || $empty];
        }
        return $out;
    }

    private static function same(mixed $a, mixed $b): bool
    {
        $n = static fn ($v) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $v)));
        return $n($a) === $n($b);
    }

    /** Εφαρμογή επιλεγμένων αλλαγών στον πελάτη (και σήμανση ώρας συγχρονισμού) */
    public static function apply(int $companyId, array $changes): void
    {
        $data = ['registry_synced_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')];
        foreach ($changes as $f => $v) {
            if (isset(self::FIELDS[$f])) {
                $data[$f] = $v === '' ? null : $v;
            }
        }
        db()->update('crm_companies', $data, 'id = ? AND tenant_id = ?', [$companyId, Tenant::id()]);
    }

    /** Τιμή για εμφάνιση (νομός, ναι/όχι, ημερομηνίες) */
    public static function show(string $field, mixed $v): string
    {
        if ($v === null || $v === '') {
            return '—';
        }
        return match ($field) {
            'region_id'       => (string) (Lists::label((int) $v) ?: '—'),
            'registry_active' => (int) $v ? 'Ναι' : 'Όχι',
            'start_date', 'stop_date' => (string) format_date((string) $v, 'd/m/Y'),
            default           => (string) $v,
        };
    }

    // ------------------------------------------------------------------ βοηθητικά

    /** Νομός ΓΕΜΗ («ΝΟΜΟΣ ΑΤΤΙΚΗΣ», «Ν. Αττικής», «ΑΤΤΙΚΗΣ») → τιμή της λίστας «Νομοί» */
    public static function regionId(string $descr): ?int
    {
        $norm = static function (string $s): string {
            $s = mb_strtolower(trim($s));
            $s = strtr($s, ['ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ϊ' => 'ι', 'ΐ' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ϋ' => 'υ', 'ΰ' => 'υ', 'ώ' => 'ω', 'ς' => 'σ']);
            $s = preg_replace('/^(νομοσ|νομαρχια|ν\.|περιφερειακη ενοτητα|π\.ε\.)\s*/u', '', $s);
            return trim((string) $s);
        };
        $target = $norm($descr);
        if ($target === '') {
            return null;
        }
        foreach (Lists::get('region') as $r) {
            $l = $norm((string) $r['label']);
            // «Αττική» ~ «αττικησ»: σύγκριση χωρίς την κατάληξη γενικής
            if ($l === $target || rtrim($l, 'ησ') === rtrim($target, 'ησ') || str_starts_with($target, mb_substr($l, 0, max(4, mb_strlen($l) - 2)))) {
                return (int) $r['id'];
            }
        }
        return null;
    }

    /** Κείμενο μητρώου: κρατιέται όπως το δίνει η πηγή (τα κεφαλαία της ΑΑΔΕ δεν έχουν τόνους, άρα δεν «μαντεύουμε» πεζά) */
    private static function title(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    private static function sentence(string $s): string
    {
        return self::title($s);
    }

    /** ΚΑΔ 56101101 → 56.10.11.01 */
    private static function kad(string $code): string
    {
        $d = preg_replace('/\D/', '', $code);
        return strlen($d) === 8 ? implode('.', str_split($d, 2)) : $code;
    }

    private static function date(string $s): ?string
    {
        $s = trim($s);
        if ($s === '') {
            return null;
        }
        $t = strtotime(substr($s, 0, 10));
        return $t ? date('Y-m-d', $t) : null;
    }

    private static function http(string $method, string $url, array $headers, ?string $body, string $who): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        if (PHP_OS_FAMILY === 'Windows' && !ini_get('curl.cainfo') && defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('Δεν ήταν δυνατή η επικοινωνία με ' . $who . ': ' . $error);
        }
        return [$status, (string) $raw];
    }

    // ------------------------------------------------------------------ δοκιμαστική λειτουργία

    /** Ψεύτικα στοιχεία ΑΑΔΕ (σταθερά ανά ΑΦΜ) — μόνο για δοκιμές χωρίς κωδικούς */
    private static function fakeAade(string $afm): array
    {
        $n = (int) substr($afm, -3);
        $cities = [['ΑΘΗΝΑ', '10552', 'Δ.Ο.Υ. Α΄ ΑΘΗΝΩΝ'], ['ΘΕΣΣΑΛΟΝΙΚΗ', '54624', 'Δ.Ο.Υ. Α΄ ΘΕΣΣΑΛΟΝΙΚΗΣ'], ['ΠΑΤΡΑ', '26221', 'Δ.Ο.Υ. Α΄ ΠΑΤΡΩΝ'], ['ΗΡΑΚΛΕΙΟ', '71202', 'Δ.Ο.Υ. ΗΡΑΚΛΕΙΟΥ']];
        $c = $cities[$n % 4];
        return self::fromAade([
            'afm' => $afm, 'doy_descr' => $c[2], 'onomasia' => 'ΔΟΚΙΜΑΣΤΙΚΗ ΕΠΙΧΕΙΡΗΣΗ ' . $afm . ' ΑΕ', 'commer_title' => 'ΔΟΚΙΜΗ ' . ($n % 50),
            'legal_status_descr' => 'ΑΕ', 'postal_address' => 'ΟΔΟΣ ΔΟΚΙΜΗΣ', 'postal_address_no' => (string) (1 + $n % 120),
            'postal_zip_code' => $c[1], 'postal_area_description' => $c[0], 'regist_date' => sprintf('20%02d-0%d-15', 5 + $n % 18, 1 + $n % 9),
            'stop_date' => $n % 17 === 0 ? '2025-06-30' : '', 'deactivation_flag' => $n % 17 === 0 ? '2' : '1',
            'deactivation_flag_descr' => $n % 17 === 0 ? 'ΑΠΕΝΕΡΓΟΠΟΙΗΜΕΝΟΣ ΑΦΜ' : 'ΕΝΕΡΓΟΣ ΑΦΜ',
            'firm_flag_descr' => $n % 17 === 0 ? 'ΠΡΩΗΝ ΕΠΙΤΗΔΕΥΜΑΤΙΑΣ' : 'ΕΠΙΤΗΔΕΥΜΑΤΙΑΣ', 'normal_vat_system_flag' => 'Y',
        ], [
            ['code' => '62010000', 'descr' => 'ΔΡΑΣΤΗΡΙΟΤΗΤΕΣ ΠΡΟΓΡΑΜΜΑΤΙΣΜΟΥ Η/Υ', 'kind' => '1', 'kind_descr' => 'ΚΥΡΙΑ'],
            ['code' => '62020000', 'descr' => 'ΠΑΡΟΧΗ ΣΥΜΒΟΥΛΩΝ ΣΧΕΤΙΚΑ ΜΕ ΤΗΝ ΤΕΧΝΟΛΟΓΙΑ ΤΩΝ ΥΠΟΛΟΓΙΣΤΩΝ', 'kind' => '2', 'kind_descr' => 'ΔΕΥΤΕΡΕΥΟΥΣΑ'],
        ]);
    }

    /** Ψεύτικα στοιχεία ΓΕΜΗ (σταθερά ανά ΑΦΜ) — μόνο για δοκιμές χωρίς api_key */
    private static function fakeGemi(string $afm, string $gemiNumber): array
    {
        $n = (int) substr($afm ?: $gemiNumber, -3);
        $pref = ['ΑΤΤΙΚΗΣ', 'ΘΕΣΣΑΛΟΝΙΚΗΣ', 'ΑΧΑΪΑΣ', 'ΗΡΑΚΛΕΙΟΥ'][$n % 4];
        return self::fromGemi([
            'arGemi' => $gemiNumber !== '' ? (int) $gemiNumber : 100000000 + (int) substr($afm, 0, 6) * 10 + 0,
            'afm' => $afm, 'coNameEl' => 'ΔΟΚΙΜΑΣΤΙΚΗ ΕΠΙΧΕΙΡΗΣΗ ' . $afm . ' ΑΝΩΝΥΜΗ ΕΤΑΙΡΕΙΑ', 'coTitlesEl' => ['ΔΟΚΙΜΗ ' . ($n % 50)],
            'legalType' => ['id' => 1, 'descr' => 'Ανώνυμη Εταιρεία'], 'status' => ['id' => 1, 'descr' => $n % 17 === 0 ? 'Λυθείσα' : 'Ενεργή'],
            'prefecture' => ['id' => 1, 'descr' => $pref], 'municipality' => ['id' => 1, 'descr' => 'ΔΗΜΟΣ ΔΟΚΙΜΗΣ'],
            'street' => 'Οδός Δοκιμής', 'streetNumber' => (string) (1 + $n % 120), 'zipCode' => '10552',
            'email' => 'info@dokimi' . $n . '.gr', 'url' => 'www.dokimi' . $n . '.gr',
            'incorporationDate' => sprintf('20%02d-0%d-10', 5 + $n % 18, 1 + $n % 9),
            'gemiOffice' => ['id' => 1, 'descr' => 'ΕΜΠΟΡΙΚΟ ΚΑΙ ΒΙΟΜΗΧΑΝΙΚΟ ΕΠΙΜΕΛΗΤΗΡΙΟ (δοκιμή)'],
            'activities' => [['activity' => ['id' => '62010000', 'descr' => 'Δραστηριότητες προγραμματισμού ηλεκτρονικών υπολογιστών'], 'type' => 'Κύρια']],
            'persons' => [['personName' => 'Δοκιμαστικός Εκπρόσωπος', 'role' => 'Διευθύνων Σύμβουλος']],
        ]);
    }
}
