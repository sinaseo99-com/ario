<?php
declare(strict_types=1);
namespace Ario;

final class Auth
{
    public const PERMS = [
        'admin'  => ['*'],
        'editor' => ['products', 'brands', 'blocks', 'media', 'articles', 'authors', 'comments', 'pages.edit', 'pages.create', 'pages.publish', 'design.page', 'forms.view', 'inquiries.view'],
        'sales'  => ['inquiries', 'inquiries.view', 'inquiries.assign', 'content.view'],
    ];
    private static ?array $user = null;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        $dir = ARIO_STORAGE . '/sessions';
        if (is_dir($dir) && is_writable($dir)) session_save_path($dir);   // مسیر اختصاصی؛ tmp مشترک هاست استفاده نمی‌شود
        session_name((string)Config::get('cookie_name', 'ARIOSESS'));
        session_set_cookie_params(['lifetime' => 0, 'path' => Base::prefix() . '/', 'secure' => Http::isHttps(), 'httponly' => true, 'samesite' => 'Lax']);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', '28800');
        session_start();
    }
    public static function user(): ?array
    {
        if (self::$user !== null) return self::$user ?: null;
        self::start();
        $id = $_SESSION['uid'] ?? null;
        self::$user = [];
        if ($id) {   // بی‌کاری ۲ ساعت، عمر مطلق ۱۲ ساعت، و اتصال به مرورگر (جلوگیری از سوءاستفادهٔ نشست دزدیده‌شده)
            $now = time(); $ua = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
            if ($now - (int)($_SESSION['last'] ?? $now) > 7200 || $now - (int)($_SESSION['born'] ?? $now) > 43200) { $_SESSION = []; $id = null; }
            elseif (!hash_equals((string)($_SESSION['ua'] ?? $ua), $ua)) $id = null;   // مرورگر متفاوت: رد می‌شود، ولی نشست صاحب اصلی پاک نمی‌شود
            else $_SESSION['last'] = $now;
        }
        if ($id) {
            $u = DB::one('SELECT id, username, display_name, role, active FROM {p}users WHERE id = ?', [$id]);
            if ($u && (int)$u['active'] === 1) self::$user = $u;
        }
        return self::$user ?: null;
    }
    public static function can(string $perm): bool
    {
        $u = self::user();
        return $u ? self::roleCan((string)$u['role'], $perm) : false;
    }
    public static function roleCan(string $role, string $perm): bool
    {
        $set = self::PERMS[$role] ?? [];
        return in_array('*', $set, true) || in_array($perm, $set, true) || in_array(explode('.', $perm)[0], $set, true);
    }
    public static function attempt(string $username, string $password): array
    {
        $ip = Http::ipHash(); $uh = sha1(mb_strtolower($username));
        $recent = (int)DB::val('SELECT COUNT(*) FROM {p}login_attempts WHERE (ip_hash = ? OR username_hash = ?) AND created_at > ?', [$ip, $uh, gmdate('Y-m-d H:i:s', time() - 900)]);
        if ($recent >= 8) return [false, 'تلاش‌های ناموفق زیاد بود. چند دقیقه بعد دوباره امتحان کنید.'];
        $u = DB::one('SELECT * FROM {p}users WHERE username = ? AND active = 1', [$username]);
        $hash = $u['pass_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuAbCdEfGhIjKlMnOpQrStUvWxYzAbCdE'; // زمان‌سنجی یکسان
        $ok = password_verify($password, $hash) && $u;
        if (!$ok) {
            DB::insert('login_attempts', ['ip_hash' => $ip, 'username_hash' => $uh, 'created_at' => DB::now()]);
            return [false, 'نام کاربری یا گذرواژه درست نیست.'];
        }
        if (password_needs_rehash($u['pass_hash'], PASSWORD_DEFAULT)) DB::update('users', ['pass_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
        self::start();
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id']; $_SESSION['born'] = $_SESSION['last'] = time(); $_SESSION['ua'] = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
        DB::update('users', ['last_login_at' => DB::now()], 'id = ?', [$u['id']]);
        DB::exec('DELETE FROM {p}login_attempts WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
        self::$user = null;
        self::audit('login', 'user', (string)$u['id']);
        return [true, ''];
    }
    public static function logout(): void
    {
        self::start();
        self::audit('logout', 'user', (string)($_SESSION['uid'] ?? ''));
        $_SESSION = [];
        if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']); }
        session_destroy();
        self::$user = null;
    }
    /** ثبت رویداد مدیریتی؛ detail نباید موبایل یا رمز داشته باشد */
    public static function audit(string $action, string $entity = '', string $id = '', string $detail = ''): void
    {
        try {
            $u = self::$user ?: null;
            DB::insert('audit_log', ['user_id' => $u['id'] ?? ($_SESSION['uid'] ?? null), 'action' => $action, 'entity' => $entity, 'entity_id' => $id,
                'ip_hash' => Http::ipHash(), 'detail' => mb_substr($detail, 0, 500), 'created_at' => DB::now()]);
        } catch (\Throwable) {}
    }
}
