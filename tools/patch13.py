root = '/home/user/ario-cms/'
# build: wp-content/uploads خالی ولی محافظت‌شده
p = root + 'tools/build-package.sh'
s = open(p, encoding='utf-8').read()
s = s.replace("--exclude 'uploads/*' \\", "--exclude 'uploads/*' --exclude 'wp-content/uploads/*' \\")
s = s.replace('mkdir -p "$STAGE/uploads"; cp ario/uploads/.htaccess ario/uploads/index.html "$STAGE/uploads/"', 'mkdir -p "$STAGE/uploads" "$STAGE/wp-content/uploads"; cp ario/uploads/.htaccess ario/uploads/index.html "$STAGE/uploads/"; cp ario/wp-content/uploads/.htaccess ario/wp-content/uploads/index.html "$STAGE/wp-content/uploads/"')
open(p, 'w', encoding='utf-8').write(s)
p = root + '.gitignore'
s = open(p, encoding='utf-8').read()
s += "ario/wp-content/uploads/*\n!ario/wp-content/uploads/.htaccess\n!ario/wp-content/uploads/index.html\n"
open(p, 'w', encoding='utf-8').write(s)
# Backup: هر دو پوشه رسانه
p = root + 'ario/_app/core/Backup.php'
s = open(p, encoding='utf-8').read()
old = s[s.index("            $n = 0; $up = ARIO_ROOT . '/uploads';"):s.index("            if (!$zip->close())")]
new = """            $n = 0;
            foreach (['uploads', 'wp-content/uploads'] as $rel) {
                $up = ARIO_ROOT . '/' . $rel;
                if (is_dir($up)) foreach (new \\RecursiveIteratorIterator(new \\RecursiveDirectoryIterator($up, \\FilesystemIterator::SKIP_DOTS)) as $f) {
                    if ($f->isFile() && !in_array($f->getFilename(), ['.htaccess', 'index.html'], true)) { $zip->addFile($f->getPathname(), $rel . '/' . ltrim(substr($f->getPathname(), strlen($up)), '/')); $n++; }
                }
            }
"""
s = s.replace(old, new)
old = s[s.index("        $up = ARIO_ROOT . '/uploads'; $files = 0;"):s.index("        $z->close();\n        Cache::bump();")]
new = """        $files = 0;
        for ($i = 0; $i < $z->numFiles; $i++) {
            $name = (string)$z->getNameIndex($i);
            if (str_ends_with($name, '/') || str_contains($name, '..')) continue;
            if (!str_starts_with($name, 'uploads/') && !str_starts_with($name, 'wp-content/uploads/')) continue;
            $dest = ARIO_ROOT . '/' . $name; @mkdir(dirname($dest), 0755, true);
            if (preg_match('/\\.(php[0-9]?|phtml|phar|htaccess)$/i', $dest)) continue;     // هرگز اجرایی بازیابی نمی‌شود
            file_put_contents($dest, (string)$z->getFromIndex($i)); $files++;
        }
"""
s = s.replace(old, new)
open(p, 'w', encoding='utf-8').write(s)
print('ok')
