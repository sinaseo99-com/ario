<?php
/** ابزار توسعه: جفت‌کلید ed25519 برای امضای بسته به‌روزرسانی. کلید عمومی در ario/_app/seed/update-pubkey.b64؛ کلید خصوصی خارج از مخزن بماند. */
$kp = sodium_crypto_sign_keypair();
$dir = $argv[1] ?? (getenv('HOME') . '/ario-keys'); @mkdir($dir, 0700, true);
file_put_contents($dir . '/update-secret.b64', base64_encode(sodium_crypto_sign_secretkey($kp)));
file_put_contents(__DIR__ . '/../ario/_app/seed/update-pubkey.b64', base64_encode(sodium_crypto_sign_publickey($kp)) . "\n");
echo "کلید خصوصی: $dir/update-secret.b64 (در Git نگذارید)\n";
