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
    /** Mesin yang menerima job lewat hotfolder RIP (bukan spooler Windows). */
    public function hotfolderUntuk(MonitoringMachine $mesin): bool
    {
        return stripos((string) $mesin->nama_mesin, 'FLORA') !== false;
    }

    /**
     * Buat zip bundle untuk satu mesin monitoring.
     *
     * @return string path file zip di temp (pemanggil wajib menghapusnya;
     *                controller memakai deleteFileAfterSend)
     */
    public function buatZip(MonitoringMachine $mesin, string $printer, string $hotPath, string $serverUrl): string
    {
        $hotfolder = $this->hotfolderUntuk($mesin);
        $token = $this->tokenBaruAktifkan($mesin);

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
        $barisConfig[] = 'PollSeconds=' . ($hotfolder ? '3' : '2');
        $barisConfig[] = 'HeartbeatSeconds=30';
        $config = implode("\r\n", $barisConfig) . "\r\n";

        $zipPath = tempnam(sys_get_temp_dir(), 'agent-bundle-') . '.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Tidak bisa membuat file zip bundle agent.');
        }

        $dirScript = base_path('tools/monitoring-agent');
        $daftarScript = $hotfolder
            ? ['OrionHotfolderAgent.ps1', 'install-hotfolder-agent.ps1', 'uninstall-agent.ps1', 'README.md']
            : ['OrionMonitorAgent.ps1', 'install-agent.ps1', 'install-agent-win7.ps1', 'uninstall-agent.ps1', 'README.md'];

        foreach ($daftarScript as $nama) {
            $sumber = $dirScript . DIRECTORY_SEPARATOR . $nama;
            if (is_file($sumber)) {
                $zip->addFile($sumber, $nama);
            }
        }
        $zip->addFromString('agent.config', $config);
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

    private function teksCaraPasang(MonitoringMachine $mesin, bool $hotfolder, string $printer, string $hotPath, string $serverUrl): string
    {
        $langkahInstaller = $hotfolder
            ? "Di folder ini, PowerShell sebagai Administrator:\r\n"
              . "  .\\install-hotfolder-agent.ps1 -Token <token dari agent.config> -HotPath '" . $hotPath . "' -Printers '" . $printer . "'\r\n"
              . "  (HotPath di atas HARUS folder hotfolder RIP yang sebenarnya di PC ini.)"
            : "Di folder ini, PowerShell sebagai Administrator:\r\n"
              . "  .\\install-agent-win7.ps1 -Token <token dari agent.config> -Printers '" . $printer . "'\r\n"
              . "  Bila nama printer config tidak persis sama dengan Win32_Printer, installer akan menolak dengan daftar yang tersedia.";

        return implode("\r\n", [
            'ORION MONITOR AGENT — ' . strtoupper((string) $mesin->nama_mesin) . ' (' . ($hotfolder ? 'HOTFOLDER RIP' : 'SPOOLER WINDOWS') . ')',
            '',
            'Bundle ini berisi token agent BARU untuk mesin ini. Token lama (bila ada) langsung tidak berlaku. Jangan tempel token ke chat/email; hapus folder bundle ini setelah agent terpasang.',
            '',
            'LANGKAH DI PC ' . strtoupper((string) $mesin->nama_mesin) . ' (PowerShell Administrator):',
            '1) Cek koneksi ke server ERP: buka ' . rtrim($serverUrl, '/') . ' di browser — halaman login harus muncul.',
            '2) ' . ($hotfolder
                ? 'Pastikan HotPath pada agent.config adalah folder hotfolder RIP yang sebenarnya di PC ini.'
                : 'Cek nama printer persis: Get-WmiObject Win32_Printer | Select Name,DriverName,PortName lalu samakan dengan baris Printers= di agent.config.'),
            '3) ' . $langkahInstaller,
            '4) Verifikasi: log %ProgramData%\\OrionMonitor\\' . ($hotfolder ? 'hotfolder-agent.log' : 'agent.log') . ' berisi "Hello OK - token tervalidasi server."',
            '5) Buka halaman Monitoring Cetak ERP — kartu mesin ini harus SIAGA, lalu CETAK saat job berjalan.',
            '6) Hapus folder bundle ini (berisi token) dari PC ini.',
            '',
            'Catatan: Windows mewajibkan instalasi dijalankan sebagai Administrator di PC ini sendiri — tidak bisa didorong dari server/browser.',
        ]) . "\r\n";
    }
}
