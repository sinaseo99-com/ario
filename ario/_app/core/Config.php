<?php
declare(strict_types=1);
namespace Ario;

final class Config
{
    private static ?array $data = null;

    public static function path(): string { return ARIO_STORAGE . '/config.php'; }
    public static function exists(): bool { return is_file(self::path()); }

    public static function all(): array
    {
        if (self::$data === null) {
            self::$data = self::exists() ? (require self::path()) : [];
        }
        return self::$data;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    /** فایل پیکربندی به صورت PHP نوشته می‌شود تا حتی با خطای سرور، محتوایش چاپ نشود. */
    public static function write(array $data): void
    {
        $body = "<?php\n// تولیدشده توسط نصب‌کننده آریو. این فایل خصوصی است و نباید در وب باز شود.\nreturn " . var_export($data, true) . ";\n";
        $tmp = self::path() . '.tmp';
        if (file_put_contents($tmp, $body, LOCK_EX) === false) throw new \RuntimeException('نوشتن config ممکن نیست');
        @chmod($tmp, 0640);
        rename($tmp, self::path());
        self::$data = $data;
    }
}
