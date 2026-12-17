<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    public function get(string $pattern, array $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    public function post(string $pattern, array $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    public function patch(string $pattern, array $handler, array $middleware = []): void
    {
        $this->add('PATCH', $pattern, $handler, $middleware);
    }

    public function delete(string $pattern, array $handler, array $middleware = []): void
    {
        $this->add('DELETE', $pattern, $handler, $middleware);
    }

    public function add(string $method, string $pattern, array $handler, array $middleware = []): void
    {
        $pattern = '/' . trim($pattern, '/');
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#u';
        $this->routes[] = compact('method', 'pattern', 'regex', 'handler', 'middleware');
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
        $base = App::$basePath;
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        if (str_starts_with($path, '/index.php')) {
            $path = substr($path, strlen('/index.php'));
        }
        $path = '/' . trim($path, '/');
        $method = strtoupper($method);
        $methodMismatch = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            if ($route['method'] !== $method) {
                $methodMismatch = true;
                continue;
            }

            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            $isApi = str_starts_with($path, '/api/');

            if ($isApi) {
                $this->authenticateApi();
            }
            // JSON body → $_POST (για API clients)
            if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)
                && str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
                $decoded = json_decode((string) file_get_contents('php://input'), true);
                if (is_array($decoded)) {
                    $_POST = $decoded;
                }
            }
            // CSRF για κάθε μέθοδο που αλλάζει δεδομένα (εκτός Bearer token)
            // (οι δημόσιες φόρμες για ενσωμάτωση σε άλλους ιστότοπους, «nocsrf», ελέγχουν δικό τους υπογεγραμμένο token)
            if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) && !Auth::viaToken() && !in_array('nocsrf', $route['middleware'], true) && !Csrf::verify()) {
                abort(419, 'Η σελίδα έληξε. Ανανεώστε και δοκιμάστε ξανά.');
            }

            $this->runMiddleware($route['middleware'], $path);

            [$class, $action] = $route['handler'];
            (new $class())->$action(...array_values($params));
            return;
        }

        abort($methodMismatch ? 405 : 404);
    }

    private function authenticateApi(): void
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/^Bearer\s+(\S+)$/i', $header, $m)) {
            if (!Auth::loginWithToken($m[1])) {
                json(['error' => 'Μη έγκυρο ή ληγμένο token'], 401);
            }
        }
    }

    /** Συντήρηση, περιορισμοί πρόσβασης (IP / ωράριο) και υποχρεωτικό 2FA μετά την περίοδο χάριτος */
    private function enforcePolicies(array $user, string $path): void
    {
        $uid = (int) $user['id'];
        $deny = static function (string $message, int $status) use ($path): never {
            Auth::logout();
            if (is_ajax() || str_starts_with($path, '/api/')) {
                json(['error' => $message], $status);
            }
            Session::flash('login_error', $message);
            redirect('/login');
        };
        if (SecurityPolicy::maintenance() && !SecurityPolicy::bypassesMaintenance($uid)) {
            $deny('Η εφαρμογή είναι σε συντήρηση. Δοκιμάστε ξανά σε λίγο.', 503);
        }
        if ($reason = SecurityPolicy::accessDenied($uid)) {
            Audit::log('auth.restricted', 'Τέλος συνεδρίας λόγω πολιτικής πρόσβασης', 'user', $uid, ['ip' => request_ip(), 'reason' => $reason]);
            $deny($reason, 403);
        }
        $deadline = SecurityPolicy::twoFactorDeadline($user);
        if ($deadline !== null && $deadline <= time() && !str_starts_with($path, '/profile') && $path !== '/logout') {
            if (is_ajax() || str_starts_with($path, '/api/')) {
                json(['error' => 'Απαιτείται ενεργοποίηση ελέγχου δύο βημάτων (2FA).'], 403);
            }
            Session::toast('warning', 'Ο ρόλος σας απαιτεί έλεγχο δύο βημάτων (2FA). Ενεργοποιήστε τον για να συνεχίσετε.');
            redirect('/profile#security');
        }
    }

    private function runMiddleware(array $middleware, string $path): void
    {
        foreach ($middleware as $mw) {
            [$name, $arg] = array_pad(explode(':', $mw, 2), 2, null);

            switch ($name) {
                case 'guest':
                    if (Auth::check()) {
                        redirect('/');
                    }
                    break;

                case 'auth':
                    $user = Auth::user();
                    if (!$user) {
                        if (is_ajax() || str_starts_with($path, '/api/')) {
                            json(['error' => 'Απαιτείται σύνδεση'], 401);
                        }
                        Session::set('intended', $_SERVER['REQUEST_URI'] ?? '/');
                        redirect('/login');
                    }
                    // Υποχρεωτική αλλαγή κωδικού
                    if ((int) $user['must_change_password'] === 1
                        && !Session::get('impersonator_id')
                        && !str_starts_with($path, '/profile')
                        && $path !== '/logout'
                        && !Auth::viaToken()
                    ) {
                        Session::toast('warning', 'Πρέπει να αλλάξετε τον κωδικό σας πριν συνεχίσετε.');
                        redirect('/profile#security');
                    }
                    // Πολιτικές ασφαλείας (όχι για API tokens και προσομοίωση χρήστη)
                    if (!Auth::viaToken() && !Session::get('impersonator_id')) {
                        $this->enforcePolicies($user, $path);
                    }
                    break;

                case 'tenant':
                    // Απαιτείται ενεργός οργανισμός (multi-tenant ενότητες)
                    if (!Tenant::current()) {
                        if (is_ajax() || str_starts_with($path, '/api/')) {
                            json(['error' => 'Δεν έχει επιλεγεί οργανισμός (header X-Tenant ή token οργανισμού)'], 409);
                        }
                        redirect('/organizations');
                    }
                    if ($module = Modules::blockedPath($path)) {
                        $label = Modules::ALL[$module][0];
                        if (is_ajax() || str_starts_with($path, '/api/')) {
                            json(['error' => "Η ενότητα «{$label}» είναι απενεργοποιημένη στον οργανισμό."], 404);
                        }
                        abort(404, "Η ενότητα «{$label}» είναι απενεργοποιημένη στον οργανισμό.");
                    }
                    break;

                case 'can':
                    // can:a,b → αρκεί ένα από τα δικαιώματα
                    $user = Auth::user();
                    if (!$user || !Gate::any((int) $user['id'], explode(',', (string) $arg))) {
                        Audit::log('security.forbidden', 'Άρνηση πρόσβασης: ' . $path, null, null, ['required' => explode(',', (string) $arg)]);
                        abort(403);
                    }
                    break;
            }
        }
    }
}
