# Perbaikan CI: audit dependensi & Actions v5

Tanggal: 11 Desember 2026
Branch kerja: `feat/fls280-finishing-v2`
Commit: `58100f39`
Status: PASS — workflow run #63 di GitHub Actions selesai **Success**, seluruh job
hijau (Dependency audit, Unit PHP 8.2 & 8.3, Frontend build, Feature tests).

## Gejala

Seluruh workflow run terbaru di GitHub Actions berstatus **failed**. Dari
pemeriksaan log run #58, #59, #60, #61, dan #62:

- Satu-satunya error: job **Dependency audit** keluar dengan kode 1.
- Lima warning sisanya: `Node.js 20 is deprecated` karena `actions/checkout@v4`
  dan `actions/setup-node@v4`.
- Job lain (Unit tests PHP 8.2/8.3, Frontend build, Feature tests) lulus.

## Akar masalah

`composer audit` pada `feat/fls280-finishing-v2` menemukan **13 advisory pada 3
paket**:

| Paket | Versi lama | Perbaikan minimal |
| --- | --- | --- |
| `laravel/framework` | v12.74.0 | >= 12.77.0 |
| `nesbot/carbon` | 3.15.1 | > 3.15.1 |
| `guzzlehttp/guzzle` | 7.17.0 | >= 7.17.4 |

Advisory berasal dari rilis keamanan 1–9 Desember 2026, bukan dari perubahan
kode aplikasi. `npm audit --audit-level=high` bersih (0 kerentanan).

Sebagai pembanding, lock `main` yang lebih tua masih membawa `symfony/yaml`
v7.4.1 dengan advisory terpisah (`CVE-2026-109413`); di branch fitur paket itu
sudah v7.4.24 dan hanya perlu patch ke v7.4.26.

## Perubahan

Pada `feat/fls280-finishing-v2` (commit `58100f39`):

- `composer.lock` diperbarui terarah: `laravel/framework` v12.77.0,
  `nesbot/carbon` 3.15.2, `guzzlehttp/guzzle` 7.18.0, `symfony/*` v7.4.26.
  Tidak ada paket yang dihapus; hanya patch/minor (52 baris versi berubah).
- `.github/workflows/ci.yml` dan `mobile-pwa-build.yml`:
  `actions/checkout@v4` → `@v5`, `actions/setup-node@v4` → `@v5`
  (menghilangkan peringatan Node 20).

`composer audit` setelah update: **No security vulnerability advisories found**
(exit 0). Dua paket `dragon-code/*` tetap dilaporkan *abandoned* tetapi tidak
menggagalkan audit (`config.audit.abandoned = report`); keduanya dependensi
tidak langsung `laravel-lang/*` dan tidak bisa dihapus tanpa mengganti paket
bahasa.

## Verifikasi

- `composer audit` (worktree terisolasi): PASS, exit 0.
- `phpunit --testsuite Unit`: 76 tes, 277 asersi, PASS.
- Suite penuh sintetis (`percetakan_erp_audit_fix_testing`, port 3307):
  **1711 passed, 116 skipped, 0 failed, 8080 assertions** — identik dengan
  baseline sebelum update, jadi kenaikan versi tidak mengubah perilaku.
- `npm run build`: PASS.
- YAML workflow divalidasi dengan parser Symfony YAML: PASS.
- CI run [#63](https://github.com/steverog1945-bit/percetakan-app/actions/runs/48703837693)
  (commit `58100f39`, event push, branch `feat/fls280-finishing-v2`): **Success**,
  total 7m 29s — Frontend build 18s, Dependency audit 25s, Feature tests
  (MySQL 8) 7m 25s, matrix Unit 2 job selesai. Sebelum perbaikan, run #62 pada
  commit `8feef644` gagal di job Dependency audit.

## Catatan penting untuk `main`

`main` **belum memiliki `.github/workflows/ci.yml`** dan suite Feature-nya
memang merah: pada worktree bersih `origin/main` dengan lock lama dan aset Vite
dibangun, `UmpanBalikVisibilityTest` gagal 3 dari 5 tes. Jadi workflow tidak
dipindahkan ke `main` lewat PR dokumentasi ini; gate CI akan masuk bersama
merge branch fitur. `public/build` tidak di-commit, sehingga job Feature di
branch fitur memakai `withoutVite()` pada `tests/TestCase.php`.
