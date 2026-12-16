<?php

namespace App\Services;

use App\Models\MonitoringAgent;
use App\Models\MonitoringMachine;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Bundle installer agent per mesin, dibuat saat operator menekan tombol
 * "Pasang Agent" di halaman Monitoring Cetak.
 *
 * Batasan jujur: halaman web TIDAK bisa menjalankan instalasi di PC lain
 * (Windows menuntut aksi Administrator di PC tujuan; WinRM/RDP antar-PC
 * produksi tertutup). Yang bisa dilakukan server adalah menyiapkan paket
 * siap-jalan — script agent terbaru, config dengan Server + token segar +
 * nama printer/HotPath dari field operator — yang diunduh lalu dijalankan
 * SEKALI sebagai Administrator di PC tujuan. Setelah itu agent melapor
 * sendiri (hello/ping/event) tanpa campur tangan server.
 *
 * Setiap unduhan MEROTASI token mesin itu: token plaintext hanya ada di
 * dalam zip yang sedang diunduh (tidak disimpan, tidak dicatat log), hash
 * SHA-256-nya disimpan; agent lain untuk mesin yang sama dinonaktifkan.
 * Token lama dengan demikian langsung tidak berlaku.
 */
class MonitoringAgentBundleService
{
    /**
     * Mesin yang menerima job lewat hotfolder RIP (bukan spooler Windows).
     * FLORA selalu hotfolder. Mesin FlexiPRINT (CENTURY/RHINO): bila operator
     * mengisi HotPath, pakai hotfolder; bila kosong, tetap spooler Windows
     * (nama antrean Flexi bisa berbeda dari nama mesin).
     */
    public function hotfolderUntuk(MonitoringMachine $mesin, string $hotPath = ''): bool
    {
        if (stripos((string) $mesin->nama_mesin, 'FLORA') !== false) {
            return true;
        }

        return $mesin->software === 'flexi' && trim($hotPath) !== '';
    }

    /**
     * Buat zip bundle untuk satu mesin monitoring.
     *
     * @return string path file zip di temp (pemanggil wajib menghapusnya;
     *                controller memakai deleteFileAfterSend)
     */
    public function buatZip(MonitoringMachine $mesin, string $printer, string $hotPath, string $serverUrl): string
    {
        $hotfolder = $this->hotfolderUntuk($mesin, $hotPath);
        $token = $this->tokenBaruAktifkan($mesin);
        $identitas = $this->identitasAgent($mesin, $hotfolder);

        $printerBersih = $this->bersihkanNilai($printer);
        if ($printerBersih === '') {
            $printerBersih = $hotfolder
                ? strtoupper((string) $mesin->nama_mesin)
                : 'GANTI_NAMA_PRINTER_WMI_PERSIS';
        }
        $hotPathBersih = $this->bersihkanNilai($hotPath);
        if ($hotPathBersih === '') {
            $hotPathBersih = 'C:\GANTI_HOTPATH_RIP_SEBENARNYA';
        }

        $barisConfig = [
            'Server=' . rtrim($serverUrl, '/'),
            'Token=' . $token,
            'Printers=' . $printerBersih,
        ];
        if ($hotfolder) {
            $barisConfig[] = 'HotPath=' . $hotPathBersih;
            $barisConfig[] = 'SettleSeconds=15';
        }
        $barisConfig[] = 'AgentPath=/api/monitoring-cetak/agent';
        $barisConfig[] = 'PollSeconds=' . ($hotfolder ? '3' : '1');
        $barisConfig[] = 'HeartbeatSeconds=30';
        $barisConfig[] = 'LogName=' . $identitas['log'];
        $config = implode("\r\n", $barisConfig) . "\r\n";

        $zipPath = tempnam(sys_get_temp_dir(), 'agent-bundle-') . '.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Tidak bisa membuat file zip bundle agent.');
        }

        $dirScript = base_path('tools/monitoring-agent');
        $daftarScript = $hotfolder
            ? ['OrionHotfolderAgent.ps1', 'install-hotfolder-agent.ps1', 'uninstall-agent.ps1', 'README.md', 'LIHAT-PRINTER.cmd', 'DIAGNOSA-MESIN.cmd', 'diagnosa-mesin.ps1', 'PANTAU-CETAK.cmd', 'pantau-cetak.ps1']
            : ['OrionMonitorAgent.ps1', 'install-agent.ps1', 'install-agent-win7.ps1', 'uninstall-agent.ps1', 'README.md', 'LIHAT-PRINTER.cmd', 'DIAGNOSA-MESIN.cmd', 'diagnosa-mesin.ps1', 'PANTAU-CETAK.cmd', 'pantau-cetak.ps1'];

        foreach ($daftarScript as $nama) {
            $sumber = $dirScript . DIRECTORY_SEPARATOR . $nama;
            if (is_file($sumber)) {
                $zip->addFile($sumber, $nama);
            }
        }
        $zip->addFromString('agent.config', $config);
        $zip->addFromString('PASANG-AGENT.cmd', $this->teksPasangCmd($mesin, $hotfolder));
        $zip->addFromString('CARA-PASANG.txt', $this->teksCaraPasang($mesin, $hotfolder, $printerBersih, $hotPathBersih, $serverUrl));
        $zip->close();

        return $zipPath;
    }

    /** Nama file unduhan untuk satu mesin. */
    public function namaFile(MonitoringMachine $mesin): string
    {
        $slug = Str::slug((string) $mesin->nama_mesin);

        return 'agent-' . ($slug !== '' ? $slug : 'mesin-' . $mesin->id) . '.zip';
    }

    /**
     * Terbitkan token baru untuk mesin ini dan aktifkan agent-nya.
     * Agent lain untuk mesin yang sama dinonaktifkan (satu mesin = satu
     * agent/token aktif), supaya kartu status tidak membaca agent mati.
     *
     * @return string token plaintext (hanya untuk zip unduhan ini)
     */
    private function tokenBaruAktifkan(MonitoringMachine $mesin): string
    {
        $plain = bin2hex(random_bytes(32));

        $target = MonitoringAgent::where('monitoring_mesin_id', $mesin->id)
            ->orderByDesc('id')
            ->first();

        if ($target) {
            $target->forceFill([
                'token_hash' => hash('sha256', $plain),
                'aktif' => true,
            ])->save();
        } else {
            $nama = 'PC-' . strtoupper(Str::slug((string) $mesin->nama_mesin));
            $target = MonitoringAgent::create([
                'monitoring_mesin_id' => $mesin->id,
                'nama' => Str::limit($nama, 100, ''),
                'token_hash' => hash('sha256', $plain),
                'aktif' => true,
            ]);
        }

        MonitoringAgent::where('monitoring_mesin_id', $mesin->id)
            ->where('id', '!=', $target->id)
            ->where('aktif', true)
            ->update(['aktif' => false]);

        return $plain;
    }

    /** Satu baris config: buang CR/LF supaya nilai tidak bisa menyuntik key lain. */
    private function bersihkanNilai(string $nilai): string
    {
        return trim((string) preg_replace('/[\r\n]+/', ' ', $nilai));
    }

    /**
     * Identitas unik agent untuk satu mesin. Satu PC bisa men-drive beberapa
     * mesin (mis. .17: INDOOR + KONICA + ROLAND); bila task/config/log
     * memakai nama default yang sama, pemasangan mesin kedua menghentikan
     * agent mesin pertama (task /end + config tertimpa) sehingga kartu
     * sempat SIAGA lalu OFFLINE beberapa menit kemudian.
     *
     * @return array{task: string, config: string, log: string}
     */
    private function identitasAgent(MonitoringMachine $mesin, bool $hotfolder): array
    {
        $id = (int) $mesin->id;

        return [
            'task' => ($hotfolder ? 'OrionHotfolderAgent-' : 'OrionMonitorAgent-') . $id,
            'config' => ($hotfolder ? 'agent-' . $id . '.hotfolder.config' : 'agent-' . $id . '.config'),
            'log' => ($hotfolder ? 'hotfolder-agent-' . $id . '.log' : 'agent-' . $id . '.log'),
        ];
    }

    /**
     * Launcher satu-klik untuk PC tujuan: klik dua kali -> minta izin
     * Administrator (UAC) -> pasang dari agent.config di folder ini -> jendela
     * berhenti menampilkan hasil (tidak hilang sendiri). Tanpa mengetik perintah.
     */
    private function teksPasangCmd(MonitoringMachine $mesin, bool $hotfolder): string
    {
        $nama = trim((string) preg_replace('/[^A-Za-z0-9 ._-]/', ' ', (string) $mesin->nama_mesin));
        if ($nama === '') {
            $nama = 'MESIN ' . $mesin->id;
        }
        $installer = $hotfolder ? 'install-hotfolder-agent.ps1' : 'install-agent-win7.ps1';
        $identitas = $this->identitasAgent($mesin, $hotfolder);

        return implode("\r\n", [
            '@echo off',
            'setlocal',
            'title Pasang Agent - ' . $nama,
            'cd /d "%~dp0"',
            '',
            'rem Sudah Administrator? Bila belum, minta izin UAC lalu jalankan ulang file ini.',
            'fltmc >nul 2>&1',
            'if errorlevel 1 (',
            '    echo Meminta izin Administrator - klik YES pada jendela UAC...',
            '    powershell -NoProfile -ExecutionPolicy Bypass -Command "Start-Process -FilePath \'%~f0\' -Verb RunAs"',
            '    exit /b',
            ')',
            '',
            'echo === Pasang Agent ORION - ' . $nama . ' ===',
            'powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0' . $installer . '" -ConfigFile "%~dp0agent.config" -TaskName "' . $identitas['task'] . '" -ConfigName "' . $identitas['config'] . '" -LogName "' . $identitas['log'] . '" %*',
            'set "EC=%ERRORLEVEL%"',
            'echo.',
            'if "%EC%"=="0" (',
            '    echo [OK] Agent terpasang. Kartu ' . $nama . ' di halaman Monitoring Cetak akan berubah SIAGA.',
            '    echo Task Windows: ' . $identitas['task'] . ' ^| Log: %ProgramData%\\OrionMonitor\\' . $identitas['log'],
            ') else (',
            '    echo [GAGAL] Kode %EC%. Baca pesan di atas, perbaiki agent.config, lalu klik dua kali PASANG-AGENT.cmd lagi.',
            '    echo Detail error tersimpan di: %ProgramData%\\OrionMonitor\\install-agent.log',
            ')',
            'echo.',
            'pause',
            'endlocal',
            '',
        ]);
    }

    private function teksCaraPasang(MonitoringMachine $mesin, bool $hotfolder, string $printer, string $hotPath, string $serverUrl): string
    {
        $nama = strtoupper((string) $mesin->nama_mesin);
        $installer = $hotfolder ? 'install-hotfolder-agent.ps1' : 'install-agent-win7.ps1';
        $identitas = $this->identitasAgent($mesin, $hotfolder);
        $manual = $hotfolder
            ? '.\\install-hotfolder-agent.ps1 -ConfigFile .\\agent.config'
            : '.\\install-agent-win7.ps1 -ConfigFile .\\agent.config';

        return implode("\r\n", [
            'ORION MONITOR AGENT — ' . $nama . ' (' . ($hotfolder ? 'HOTFOLDER RIP' : 'SPOOLER WINDOWS') . ')',
            '',
            'Bundle ini berisi token agent BARU untuk mesin ini. Token lama (bila ada) langsung tidak berlaku. Jangan tempel token ke chat/email; hapus folder bundle ini setelah agent terpasang.',
            '',
            'CARA PALING MUDAH DI PC ' . $nama . ' (tanpa ketik perintah):',
            '1) Ekstrak seluruh isi zip ini ke satu folder (klik kanan zip > Extract All). Jangan jalankan dari dalam zip.',
            '2) Klik dua kali PASANG-AGENT.cmd lalu klik Yes pada jendela izin Administrator (UAC).',
            '   Jendela akan menampilkan proses dan berhenti dengan [OK] atau [GAGAL] — tidak langsung hilang.',
            '   Server, token, dan nama printer' . ($hotfolder ? '/HotPath' : '') . ' sudah dibaca otomatis dari agent.config di folder ini.',
            '3) Verifikasi: log %ProgramData%\\OrionMonitor\\' . $identitas['log'] . ' berisi "Hello OK - token tervalidasi server."',
            '4) Buka halaman Monitoring Cetak ERP — kartu mesin ini harus SIAGA, lalu CETAK saat job berjalan.',
            '5) Hapus folder bundle ini (berisi token) dari PC ini.',
            '',
            'SATU PC BANYAK MESIN: tidak masalah. Setiap mesin memakai Scheduled Task, file config, dan log sendiri (' . $identitas['task'] . '), jadi memasang mesin kedua TIDAK mematikan agent mesin pertama. Pasang semua bundle mesin yang di-drive PC ini, satu per satu.',
            '',
            'Bila [GAGAL]: pesan di jendela menyebut nama printer yang tersedia di PC ini. Jalankan LIHAT-PRINTER.cmd di folder ini untuk melihat nama PERSIS, lalu perbaiki baris '
                . ($hotfolder ? 'HotPath=' : 'Printers=') . ' di agent.config dengan Notepad (atau unduh ulang bundle dari halaman dengan isian yang benar), lalu klik dua kali PASANG-AGENT.cmd lagi.',
            'Detail teknis error tersimpan di %ProgramData%\\OrionMonitor\\install-agent.log — kirim file itu bila butuh bantuan.',
            'Belum tahu nama printer? LIHAT-PRINTER.cmd (klik dua kali) menampilkan daftar nama persis. Get-WmiObject adalah perintah PowerShell, bukan Command Prompt.',
            '',
            'Bila kartu SIAGA tetapi saat mencetak TIDAK ada progress: klik dua kali PANTAU-CETAK.cmd, lalu SEGERA cetak 1 file; tunggu 2 menit dan kirim pantau-cetak-<NAMAPC>.txt + %ProgramData%\\OrionMonitor\\agent-<id>.log (15 baris terakhir) ke operator ERP. Alat ini merekam nama antrean job setiap detik tanpa token.',
            'Cek koneksi ke server ERP: buka ' . rtrim($serverUrl, '/') . ' di browser — halaman login harus muncul.',
            ($hotfolder
                ? 'HotPath di agent.config: ' . $hotPath . ' — HARUS folder hotfolder RIP yang sebenarnya di PC ini.'
                : 'Nama printer di agent.config: ' . $printer . ' — harus persis sama dengan Get-WmiObject Win32_Printer.'),
            '',
            'Alternatif manual (PowerShell Administrator di folder ini):',
            '  ' . $manual . '   (script: ' . $installer . ')',
            '',
            'Catatan: Windows mewajibkan instalasi dijalankan sebagai Administrator di PC ini sendiri — tidak bisa didorong dari server/browser.',
        ]) . "\r\n";
    }
}
