<?php

$expiration = env('SANCTUM_TOKEN_EXPIRATION');

return [
    // Masa berlaku token dalam menit sejak dibuat (saat masuk).
    // Kosong, 0, atau tidak valid = 720 menit (12 jam). Isi "none" untuk mematikan kedaluwarsa (tidak disarankan).
    'expiration' => $expiration === 'none'
        ? null
        : (is_numeric($expiration) && (int) $expiration > 0 ? (int) $expiration : 720),
];