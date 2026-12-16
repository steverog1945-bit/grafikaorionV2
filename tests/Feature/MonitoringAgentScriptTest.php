<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Penjaga regresi statis script PowerShell agent Monitoring Cetak.
 *
 * Bug yang pernah lolos (audit 15 Des 2026): installer Win7 crash di
 * $PSScriptRoot pada PS2.0, hotfolder crash di Get-ChildItem -File,
 * hello gagal sekali mematikan agent permanen, dan progress tidak pernah
 * dikirim sehingga dashboard membeku di 0%.
 */
class MonitoringAgentScriptTest extends TestCase
{
    private function isi(string $file): string
    {
        $path = base_path('tools/monitoring-agent/' . $file);
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    public function test_installer_tidak_memakai_psscriptroot_untuk_path(): void
    {
        foreach (['install-agent.ps1', 'install-agent-win7.ps1', 'install-hotfolder-agent.ps1'] as $f) {
            $isi = $this->isi($f);
            $this->assertStringNotContainsString('Join-Path $PSScriptRoot', $isi, $f);
            $this->assertStringContainsString('Split-Path -Parent $MyInvocation.MyCommand.Path', $isi, $f);
        }
    }

    public function test_hotfolder_tidak_memakai_parameter_file_ps3(): void
    {
        $isi = $this->isi('OrionHotfolderAgent.ps1');
        $this->assertStringNotContainsString('Get-ChildItem -Path $hotPath -File', $isi);
        $this->assertStringContainsString('-not $_.PSIsContainer', $isi);
    }

    public function test_spooler_mengirim_progress_dari_pagesprinted(): void
    {
        $isi = $this->isi('OrionMonitorAgent.ps1');
        $this->assertStringContainsString('PagesPrinted', $isi);
        $this->assertStringContainsString('"event":"progress"', $isi);
        $this->assertStringContainsString('$jobIdOut', $isi);
        $this->assertStringContainsString('"event":"error"', $isi);
        // Array kosong wajib return utuh (return ,$jobs): return biasa
        // ter-unwrap menjadi $null sehingga completed tidak pernah terdeteksi
        // saat antrean spooler benar-benar kosong.
        $this->assertStringContainsString('return ,$jobs', $isi);
        $this->assertStringContainsString('client_event_id', $isi);
    }

    public function test_post_json_mengembalikan_bool_di_kedua_agent(): void
    {
        foreach (['OrionMonitorAgent.ps1', 'OrionHotfolderAgent.ps1'] as $f) {
            $isi = $this->isi($f);
            $this->assertStringContainsString('return $false', $isi, $f);
            $this->assertStringContainsString('return ($status -ge 200 -and $status -lt 300)', $isi, $f);
        }
    }

    public function test_hello_dengan_retry_tanpa_exit(): void
    {
        foreach (['OrionMonitorAgent.ps1', 'OrionHotfolderAgent.ps1'] as $f) {
            $isi = $this->isi($f);
            $this->assertStringContainsString('while (-not $helloOk)', $isi, $f);
            $this->assertStringContainsString('hello gagal, retry 30d', $isi, $f);
        }
    }

    /** Mode satu-klik: ketiga installer membaca agent.config lewat -ConfigFile. */
    public function test_installer_mendukung_configfile_satu_klik(): void
    {
        foreach (['install-agent.ps1', 'install-agent-win7.ps1', 'install-hotfolder-agent.ps1'] as $f) {
            $isi = $this->isi($f);
            $this->assertStringContainsString('[string]$ConfigFile = \'\'', $isi, $f);
            $this->assertStringContainsString("if (\$ConfigFile)", $isi, $f);
            $this->assertStringContainsString("\$PSBoundParameters.ContainsKey('Token')", $isi, $f);
            $this->assertStringContainsString('PASANG-AGENT.cmd', $isi, $f);
        }
        $this->assertStringContainsString("\$PSBoundParameters.ContainsKey('HotPath')", $this->isi('install-hotfolder-agent.ps1'));
    }

    public function test_installer_memeriksa_schtasks_dan_hello_ok(): void
    {
        foreach (['install-agent.ps1', 'install-agent-win7.ps1', 'install-hotfolder-agent.ps1'] as $f) {
            $isi = $this->isi($f);
            $this->assertStringContainsString('$LASTEXITCODE', $isi, $f);
            $this->assertStringContainsString('Hello OK', $isi, $f);
            $this->assertStringContainsString('schtasks /end', $isi, $f);
            // Pemasangan pertama: task belum ada sehingga schtasks /end gagal.
            // Tanpa pembungkus cmd, stderr menjadi NativeCommandError dan
            // $ErrorActionPreference='Stop' mematikan installer sebelum task dibuat.
            $this->assertDoesNotMatchRegularExpression('/^schtasks \/end \/tn \$TaskName/m', $isi, "$f: schtasks /end mentah akan mematikan installer saat task belum ada");
            $this->assertStringContainsString('cmd /c "schtasks /end /tn `"$TaskName`" >nul 2>&1"', $isi, $f);
        }
        $this->assertStringContainsString('cmd /c "schtasks /delete /tn `"$TaskName`" /f >nul 2>&1"', $this->isi('uninstall-agent.ps1'));
    }

    public function test_installer_hotfolder_ada_dan_menulis_hotpath(): void
    {
        $isi = $this->isi('install-hotfolder-agent.ps1');
        $this->assertStringContainsString('HotPath=', $isi);
        $this->assertStringContainsString('OrionHotfolderAgent.ps1', $isi);
        $this->assertStringContainsString('agent.hotfolder.config', $isi);
    }

    /**
     * Satu PC boleh men-drive beberapa mesin: task/config/log per mesin.
     * Installer juga menyimpan transkrip error dan hanya menghapus task
     * default lama yang menunjuk printer yang sama (mesin yang sama).
     */
    public function test_installer_memakai_log_per_mesin_dan_transkrip_error(): void
    {
        foreach (['install-agent.ps1', 'install-agent-win7.ps1', 'install-hotfolder-agent.ps1'] as $f) {
            $isi = $this->isi($f);
            $this->assertStringContainsString('[string]$LogName', $isi, $f);
            $this->assertStringContainsString('LogName=$LogName', $isi, $f);
            $this->assertStringContainsString('install-agent.log', $isi, $f);
            $this->assertStringContainsString('Start-Transcript', $isi, $f);
            $this->assertStringContainsString('BacaPrinterConfig', $isi, $f);
            $this->assertStringContainsString('OrionMonitorAgent-Hotfolder', $isi, $f);
        }
    }

    /**
     * Error merah panjang (CategoryInfo/FullyQualifiedErrorId) membuat operator
     * bingung; installer juga tidak boleh memakai parameter PowerShell 3+
     * (-Tail) karena PC Windows 7 menjalankan PowerShell 2.0.
     */
    public function test_installer_ramah_ps20_dan_pesan_error_singkat(): void
    {
        foreach (['install-agent.ps1', 'install-agent-win7.ps1', 'install-hotfolder-agent.ps1'] as $f) {
            $isi = $this->isi($f);
            $this->assertDoesNotMatchRegularExpression('/Get-Content[^\r\n]*-Tail/', $isi, $f . ' memakai parameter PS3+ -Tail');
            $this->assertStringContainsString('Select-Object -Last 30', $isi, $f);
            $this->assertStringContainsString('trap {', $isi, $f);
            $this->assertStringContainsString("'[ERROR] '", $isi, $f);
            $this->assertStringContainsString('$_.Exception.Message', $isi, $f);
            $this->assertStringContainsString('exit 1', $isi, $f);
            $this->assertStringContainsString('Start-Transcript -Path $logInstalasi | Out-Null', $isi, $f);
        }
    }

    public function test_agent_memakai_nama_log_dari_config(): void
    {
        foreach (['OrionMonitorAgent.ps1', 'OrionHotfolderAgent.ps1'] as $f) {
            $isi = $this->isi($f);
            $this->assertStringContainsString("ContainsKey('LogName')", $isi, $f);
            $this->assertStringContainsString('$script:LogFile', $isi, $f);
        }
        $this->assertStringContainsString('queue LAIN', $this->isi('OrionMonitorAgent.ps1'), 'agent mencatat job yang tidak cocok printer config');
    }

    /**
     * Satu PC banyak printer: satu query WMI per poll, pencocokan nama
     * persis (StartsWith OrdinalIgnoreCase, bukan wildcard -like yang bisa
     * salah tafsir karakter khusus). Job di queue lain dicatat saat muncul
     * dan hilang supaya "SIAGA tapi tidak ada progress" bisa didiagnosis.
     */
    public function test_agent_satu_query_wmi_dan_log_transisi_queue_lain(): void
    {
        $isi = $this->isi('OrionMonitorAgent.ps1');
        $this->assertStringContainsString('function Get-SemuaPrintJob', $isi);
        $this->assertStringContainsString('function Get-PrintJobs($semua, [string]$PrinterName)', $isi);
        $this->assertStringContainsString('.StartsWith($PrinterName, [System.StringComparison]::OrdinalIgnoreCase)', $isi);
        $this->assertStringContainsString('Get-PrintJobs $semuaJob $printer', $isi);
        $this->assertDoesNotMatchRegularExpression('/Get-PrintJobs \$(?!semua)/', $isi);
        $this->assertStringContainsString('job di queue LAIN muncul', $isi);
        $this->assertStringContainsString('job di queue LAIN selesai/hilang', $isi);
        $this->assertStringContainsString('query Win32_PrintJob gagal', $isi);
        $this->assertMatchesRegularExpression('/SELECT \* FROM Win32_PrintJob/', $isi);
        $this->assertSame(1, substr_count($isi, "FROM Win32_PrintJob"), 'query semua job cukup sekali per poll');
    }

    public function test_pantau_cetak_alat_diagnosa_progress_tanpa_token(): void
    {
        $this->assertFileExists(base_path('tools/monitoring-agent/PANTAU-CETAK.cmd'));
        $this->assertFileExists(base_path('tools/monitoring-agent/pantau-cetak.ps1'));
        $ps = $this->isi('pantau-cetak.ps1');
        $this->assertStringContainsString('Win32_PrintJob', $ps);
        $this->assertStringContainsString('MUNCUL', $ps);
        $this->assertStringContainsString('HILANG', $ps);
        $this->assertStringContainsString('PROGRES', $ps);
        $this->assertStringContainsString('Select-Object -Last 15', $ps);
        $this->assertStringContainsString('TIDAK ADA job spooler', $ps);
        $this->assertStringNotContainsString('X-Agent-Token', $ps);
        $this->assertDoesNotMatchRegularExpression('/Get-Content[^\r\n]*-Tail/', $ps);
        $cmd = $this->isi('PANTAU-CETAK.cmd');
        $this->assertStringContainsString('pantau-cetak.ps1', $cmd);
        $this->assertStringContainsString('pause', $cmd);
    }

    /**
     * Get-WmiObject tidak ada di PowerShell 7; operator juga sering
     * menempelkannya di Command Prompt. Installer memakai Get-Printer lebih
     * dulu, dan ada LIHAT-PRINTER.cmd satu klik di bundle.
     */
    public function test_installer_tidak_bergantung_pada_get_wmiobject_saja(): void
    {
        foreach (['install-agent.ps1', 'install-agent-win7.ps1'] as $f) {
            $isi = $this->isi($f);
            $this->assertStringContainsString('function Get-DaftarPrinter', $isi, $f);
            $this->assertStringContainsString('Get-Printer', $isi, $f);
            $this->assertStringContainsString('Get-WmiObject -Class Win32_Printer', $isi, $f);
            $this->assertStringContainsString('LIHAT-PRINTER.cmd', $isi, $f);
        }
        $this->assertFileExists(base_path('tools/monitoring-agent/LIHAT-PRINTER.cmd'));
    }

    public function test_uninstall_mendukung_keepconfig(): void
    {
        $isi = $this->isi('uninstall-agent.ps1');
        $this->assertStringContainsString('[switch]$KeepConfig', $isi);
        $this->assertStringContainsString('schtasks /end', $isi);
    }
}
