<?php
/** ابزار توسعه: بسته به‌روزرسانی امضاشده. php tools/build-update.php <پوشه-فایل‌ها> <نسخه> <خروجی.zip> [کلید-خصوصی] ؛ پوشه فایل‌ها همان مسیرهای نسبی درخت سایت است. */
[$_, $dir, $ver, $out] = $argv; $keyFile = $argv[4] ?? (getenv('ARIO_UPDATE_KEY') ?: getenv('HOME') . '/ario-keys/update-secret.b64');
$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) if ($f->isFile()) $files[ltrim(substr($f->getPathname(), strlen(rtrim($dir, '/'))), '/')] = hash_file('sha256', $f->getPathname());
$manifest = json_encode(['version' => $ver, 'min_from' => '0.1.0-phase1', 'php_min' => '8.1.0', 'files' => $files], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$sig = sodium_crypto_sign_detached($manifest, base64_decode(trim(file_get_contents($keyFile))));
@unlink($out); $z = new ZipArchive(); $z->open($out, ZipArchive::CREATE);
$z->addFromString('manifest.json', $manifest); if (!getenv('ARIO_NOSIG')) $z->addFromString('manifest.sig', base64_encode($sig));
foreach ($files as $p => $_h) { if (getenv('ARIO_TAMPER')) $z->addFromString('files/' . $p, file_get_contents(rtrim($dir, '/') . '/' . $p) . ' '); else $z->addFile(rtrim($dir, '/') . '/' . $p, 'files/' . $p); }
$z->close(); echo "ساخته شد: $out (" . count($files) . " فایل)\n";
