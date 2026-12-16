<?php

/*
|--------------------------------------------------------------------------
| Monitoring Cetak (agent API)
|--------------------------------------------------------------------------
|
| Endpoint /api/monitoring-cetak/agent/* dipakai agent spooler di PC
| produksi. Selama belum ada GO dari operator + owner, endpoint ini
| fail-closed (503) walau token valid. Untuk mengaktifkan:
|
|     MONITORING_CETAK_AGENT_ENABLED=true
|
| Halaman web /monitoring-cetak tidak ikut flag ini (izinnya menu SPK).
*/

return [
    'enabled' => (bool) env('MONITORING_CETAK_AGENT_ENABLED', false),

    // Event cetak lebih lama dari ini dihapus terjadwal (monitoring-cetak:bersihkan). Tanpa retensi,
    // tabel monitoring_events tumbuh tanpa batas (event per halaman/progres dari tiap mesin).
    'retensi_hari' => (int) env('MONITORING_CETAK_RETENSI_HARI', 90),

    // Mesin yang dipakai mencetak Sublime Paper (id tabel monitoring_mesins).
    // Kosong = dideteksi otomatis dari nama mesin (F7270/SUBLIME) atau mesin
    // ERP bertipe Sublime. Dipakai panel pemakaian Sublime di order jersey.
    'sublime_mesin_id' => env('MONITORING_CETAK_SUBLIME_MESIN_ID'),

    // Base URL ERP yang ditulis ke agent.config pada bundle unduhan dari
    // halaman Monitoring Cetak (tombol Pasang Agent). Kosong = diturunkan
    // dari request yang sedang melayani halaman (scheme+host+base path
    // tanpa /public). Isi eksplisit bila ERP diakses lewat hostname LAN
    // yang berbeda dari yang dipakai operator membuka halaman.
    'agent_server_url' => env('MONITORING_CETAK_AGENT_SERVER_URL'),
];
