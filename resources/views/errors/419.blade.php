@extends('errors.master', [
    'kode'  => '419',
    'judul' => 'Sesi Berakhir',
    'pesan' => 'Token halaman ini sudah tidak berlaku - biasanya karena sesi diperbarui (mis. masuk kembali di tab atau jendela lain), atau terlalu lama tidak aktif. Muat ulang halaman yang tadi Anda kerjakan, lalu kirim ulang isian Anda.',
    'detail' => 'Kode kesalahan HTTP 419 — Page Expired',
    'iconStyle' => '--icon-bg: color-mix(in srgb, var(--color-amber-600) 8%, transparent); --icon-line: color-mix(in srgb, var(--color-amber-600) 18%, transparent);',
    'ikon' => '<svg viewBox="0 0 24 24" fill="none" stroke="var(--color-amber-700)" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Sesi berakhir"><circle cx="12" cy="12" r="9"/><path d="M12 7v5.5l3.5 2"/></svg>',
    'pintasan' => [
        ['href' => url('/masuk'), 'teks' => 'Masuk Kembali', 'varian' => 'primer'],
    ],
])
