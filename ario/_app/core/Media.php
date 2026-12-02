<?php
declare(strict_types=1);
namespace Ario;

/** آپلود امن تصویر: نوع واقعی با finfo، ابعاد، حجم، نام تصادفی، عدم وجود کد PHP، و عدم اجرا در uploads. */
final class Media
{
    private const MAX_BYTES = 6 * 1048576;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** @return list<int> شناسه رسانه‌های ذخیره‌شده */
    public static function saveUploads(string $field): array
    {
        if (empty($_FILES[$field])) return [];
        $f = $_FILES[$field];
        $names = is_array($f['name']) ? $f['name'] : [$f['name']];
        $ids = [];
        foreach ($names as $i => $_) {
            $err = is_array($f['error']) ? $f['error'][$i] : $f['error'];
            if ($err === UPLOAD_ERR_NO_FILE) continue;
            $tmp = is_array($f['tmp_name']) ? $f['tmp_name'][$i] : $f['tmp_name'];
            $size = is_array($f['size']) ? $f['size'][$i] : $f['size'];
            $orig = is_array($f['name']) ? $f['name'][$i] : $f['name'];
            if ($err !== UPLOAD_ERR_OK) throw new \RuntimeException('آپلود «' . $orig . '» ناموفق بود (کد ' . $err . ').');
            if (!is_uploaded_file($tmp)) throw new \RuntimeException('فایل آپلودشده معتبر نیست.');
            if ($size > self::MAX_BYTES) throw new \RuntimeException('حجم «' . $orig . '» بیش از ۶ مگابایت است.');
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if (!isset(self::TYPES[$mime])) throw new \RuntimeException('فقط JPG، PNG و WebP مجاز است.');
            $info = @getimagesize($tmp);
            if (!$info || $info[0] < 16 || $info[1] < 16 || $info[0] > 8000 || $info[1] > 8000) throw new \RuntimeException('ابعاد یا ساختار تصویر معتبر نیست.');
            $head = (string)file_get_contents($tmp, false, null, 0, 65536);
            if (preg_match('/<\?(php|=)|<script/i', $head)) throw new \RuntimeException('فایل شامل کد اجرایی است و رد شد.');
            $sub = gmdate('Y/m');
            $dir = ARIO_ROOT . '/uploads/' . $sub;
            if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new \RuntimeException('پوشه uploads قابل نوشتن نیست.');
            $name = bin2hex(random_bytes(10)) . '.' . self::TYPES[$mime];
            if (!move_uploaded_file($tmp, $dir . '/' . $name)) throw new \RuntimeException('ذخیره فایل ناموفق بود.');
            @chmod($dir . '/' . $name, 0644);
            $ids[] = DB::insert('media', ['path' => $sub . '/' . $name, 'storage' => 'uploads', 'mime' => $mime, 'width' => $info[0], 'height' => $info[1],
                'alt' => '', 'sha256' => hash_file('sha256', $dir . '/' . $name), 'source_hash' => sha1('upload:' . bin2hex(random_bytes(8))), 'created_at' => DB::now()]);
        }
        return $ids;
    }
}
