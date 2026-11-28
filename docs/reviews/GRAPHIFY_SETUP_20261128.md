# Graphify — pemasangan dan ujicepak penelusuran kode (28 November 2026)

Branch: `feature/chat-sticky-v2`

## Latar

`graphifyy` dipasang supaya penelusuran struktur kode tidak bergantung pada grep
panjang lintas ratusan berkas. Paket npm `graphifyy@0.10.0` kini merupakan
pembungkus resmi `@sentropic/graphify`; perintah CLI tetap `graphify`.

## Yang dipasang

| Item | Lokasi / perintah | Catatan |
|---|---|---|
| Paket | `npm install graphifyy --no-save --no-package-lock --no-audit --no-fund` | `package.json` dan `package-lock.json` tidak berubah; `node_modules/` sudah diabaikan git. |
| CLI | `.\node_modules\.bin\graphify` | Versi 0.10.0; perintah `query`, `summary`, `explain`, `path`, `update`, `affected-flows`, dan lain-lain. |
| Skill OpenCode | `C:\Users\User\.config\opencode\skills\graphify\SKILL.md` | Disalin dari `node_modules/@sentropic/graphify/src/skills/skill-opencode.md`. Tidak memakai `graphify opencode install` karena perintah itu menimpa `AGENTS.md` milik owner. |
| Pengecualian INPUT | `.graphifyignore` | Menutup `.env`, kunci/sertifikat, `vendor/`, `node_modules/`, `storage/`, hasil build, cadangan SQL/zip, dan log. |
| Ignored artefak | `.gitignore` | `/.graphify/` dan `/*/.graphify/` ditambahkan supaya hasil graf tidak ikut ter-commit. |

## Graf yang dibangun

```
graphify update app --scope all --no-description --no-cluster
```

Hasil: **2,45 detik**, 284 berkas diproses, **1755 node / 1787 edge**, tersimpan di
`app\.graphify\graph.json`. Tidak ada LLM, API key, atau jaringan yang dipakai pada
pembuatan graf——ini murni AST/tree-sitter lokal (PHP termasuk).

## Uji cepat

| Perintah | Waktu | Hasil |
|---|---|---|
| `graphify query "validasi lampiran dokumen chat" --graph app\.graphify\graph.json --budget 900` | 0,43 s | Menampilkan `ChatController` beserta `.kirim()`, `.unduhBerkas()`, `.bisaBerkas()`, `.bentukBerkas()`, `.batasiUntukUser()` dengan nomor baris. |
| `graphify query "ChatBerkas" --graph ... --budget 600` | < 1 s | Menampilkan `ChatBerkas` dan `.periksa()`, `.simpan()`, `.periksaOoxml()`, `.namaTampil()`. |
| `graphify summary --graph ...` | 0,68 s | Ringkasan hub (1755 node), 5 node dengan derajat tertinggi. |

## Validasi lain

- `npm run build`: PASS (Vite 7.3.8, 484 modul).
- `phpunit --filter='ChatBerkasTest|ChatStickyNoteV2Test|MatriksRuteKeamananTest'` (DB uji port 3307): PASS, 44 tes / 204 asersi.
- `git status`: tidak ada perubahan pada `package.json` atau `package-lock.json`.
- PowerShell mencetak `NativeCommandError` untuk progres stdout/stderr dari CLI, tetapi keluaran graphify berakhir sukses dan tidak ada perintah yang gagal.

## Cara pakai selanjutnya

```powershell
.\node_modules\.bin\graphify query "pertanyaan tentang struktur kode" --graph app\.graphify\graph.json --budget 900
.\node_modules\.bin\graphify update app --scope all --no-description --no-cluster
```

Gunakan `query` untuk orientasi, lalu buka berkas hasil query dengan `read` pada
baris yang ditunjukkan. Perlu owned/updated setelah perubahan kode: jalankan
`update` ulang (beberapa detik untuk `app/`).

## Batasan

- Graf hanya mencakup `app/`; Blade, `routes/`, `tests/`, dan `docs/` belum masuk graf.
- `summary` menunjukkan 0 komunitas karena rebuild memakai `--no-cluster`; ini
  disengaja supaya cepat dan tanpa LLM.
- Artefak `app/.graphify/` lokal dan tidak dikirim ke git.
