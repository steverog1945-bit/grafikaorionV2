# Dokumentasi Orion Grafika

Semua dokumen Markdown proyek disimpan di folder ini. Root repo hanya
menyisakan tiga berkas konvensi: `README.md`, `AGENTS.md`, dan `CLAUDE.md`.

| Folder | Isi |
| --- | --- |
| `docs/` | Panduan operasional, acuan produksi, dan template (`PANDUAN_*`, `ACUAN_*`, `API_*`). |
| `docs/reviews/` | Laporan audit, review, dan verifikasi bertanggal (mis. `AUDIT_*_2026xxxx.md`). |
| `docs/audit/` | Audit menyeluruh aplikasi, keamanan, fitur, dan PWA. |
| `docs/landing-page-builder/` | Laporan checkpoint Landing Page Builder, runbook rollback, dan proposal sandbox. |
| `docs/arsip/` | Laporan/summary lama yang sudah selesai dan disimpan sebagai arsip. |
| `docs/draft-input/` | Berkas input draf (bukan dokumentasi final). |

## Catatan pemindahan (11 Des 2026)

34 berkas `.md` dari root dipindahkan ke `docs/audit/` (4), `docs/landing-page-builder/`
(21), dan `docs/arsip/` (9) memakai `git mv`. Isi setiap berkas **tidak diubah**:
SHA-256 dan ukuran byte sebelum/sesudah pemindahan identik, dan diff Git tercatat
sebagai rename 100%. Pemindahan ini hanya menyentuh dokumentasi, sehingga tidak
memengaruhi route, view, aset, build Vite, maupun basis data aplikasi.

Referensi antar-dokumen di dalam berkas tetap ditulis dengan nama berkas saja
(tanpa path), jadi tautan lama masih bisa dicari lewat pencarian nama. Jika sebuah
dokumen menyebut path root lama, path itu sudah tidak berlaku; gunakan lokasi baru
di tabel atas.
