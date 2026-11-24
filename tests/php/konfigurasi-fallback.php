<?php

/**
 * Gate mandiri untuk pengaman 500 akibat konfigurasi DB yang tidak termuat.
 *
 * Skenario 1-2 meniru kondisi yang terbukti di laravel.log 24 Nov 2026:
 * env DB_* tidak ada / masih nilai bawaan, sehingga driver sesi dan cache
 * `database` memakai koneksi mysql -> root tanpa password -> database laravel.
 * Skenario 3-4 memastikan environment yang sehat tidak berubah perilakunya.
 *
 * Dijalankan sebagai proses PHP terpisah supaya fungsi env() bisa distub
 * tanpa menyentuh container Laravel, database, atau berkas .env.
 */

if (! function_exists('env')) {
    function env(string $kunci, mixed $bawaan = null): mixed
    {
        global $ENV_PALSU;

        return array_key_exists($kunci, $ENV_PALSU) ? $ENV_PALSU[$kunci] : $bawaan;
    }
}

if (! function_exists('storage_path')) {
    function storage_path(string $path = ''): string
    {
        return '/tmp/storage/' . ltrim($path, '/');
    }
}

if (! class_exists('Illuminate\Support\Str')) {
    eval('namespace Illuminate\Support; class Str {
        public static function slug($nilai): string
        {
            return strtolower(trim(preg_replace("/[^A-Za-z0-9]+/", "-", (string) $nilai), "-"));
        }
    }');
}

$root = dirname(__DIR__, 2);
$gagal = [];

function periksa(string $nama, mixed $aktual, mixed $diharapkan, array &$gagal): void
{
    $oke = $aktual === $diharapkan;
    printf(
        "[%s] %-48s aktual=%s diharapkan=%s\n",
        $oke ? 'PASS' : 'FAIL',
        $nama,
        var_export($aktual, true),
        var_export($diharapkan, true)
    );

    if (! $oke) {
        $gagal[] = $nama;
    }
}

$skema = [
    'env DB kosong' => [
        'env' => [],
        'sesi' => 'file',
        'cache' => 'file',
    ],
    'env DB nilai bawaan laravel/root' => [
        'env' => ['DB_DATABASE' => 'laravel', 'DB_USERNAME' => 'root'],
        'sesi' => 'file',
        'cache' => 'file',
    ],
    'env DB benar, driver tidak ditentukan' => [
        'env' => ['DB_DATABASE' => 'grafikaorionv2', 'DB_USERNAME' => 'grafikaorionv2'],
        'sesi' => 'database',
        'cache' => 'database',
    ],
    'env DB benar, driver eksplisit' => [
        'env' => [
            'DB_DATABASE' => 'grafikaorionv2',
            'DB_USERNAME' => 'grafikaorionv2',
            'SESSION_DRIVER' => 'array',
            'CACHE_STORE' => 'array',
        ],
        'sesi' => 'array',
        'cache' => 'array',
    ],
];

foreach ($skema as $nama => $kasus) {
    $ENV_PALSU = $kasus['env'];

    $sesi = include $root . '/config/session.php';
    $cache = include $root . '/config/cache.php';

    periksa($nama . ' - session.driver', $sesi['driver'], $kasus['sesi'], $gagal);
    periksa($nama . ' - cache.default', $cache['default'], $kasus['cache'], $gagal);
}

if ($gagal !== []) {
    echo 'HASIL: FAIL (' . implode(', ', $gagal) . ")\n";
    exit(1);
}

echo "HASIL: PASS\n";
