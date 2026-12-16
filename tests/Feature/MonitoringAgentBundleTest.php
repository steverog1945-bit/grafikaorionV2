<?php

namespace Tests\Feature;

use App\Models\MonitoringAgent;
use App\Models\MonitoringMachine;
use App\Models\Role;
use App\Models\User;
use App\Services\MonitoringAgentBundleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

/**
 * Tombol "Pasang Agent" di halaman Monitoring Cetak: unduh bundle installer
 * per mesin. Token baru setiap unduhan; config terisi dari field operator.
 */
class MonitoringAgentBundleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $kasir;

    private MonitoringMachine $mesinEpson;

    private MonitoringMachine $mesinFlora;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Administrator'])->id_role,
        ]);
        $this->kasir = User::factory()->create([
            'id_role' => Role::factory()->create(['nama_role' => 'Kasir'])->id_role,
        ]);
        DB::table('menus')->insertOrIgnore(['id_menu' => 22, 'nama_menu' => 'SPK', 'url_link' => 'spk', 'parent_id' => 0]);

        $erpEpson = DB::table('mesin')->insertGetId(['nama_mesin' => 'EPSON S80670', 'tipe_mesin' => 'Eco-solvent']);
        $erpFlora = DB::table('mesin')->insertGetId(['nama_mesin' => 'FLORA OUTDOOR', 'tipe_mesin' => 'Solvent']);

        $this->mesinEpson = MonitoringMachine::create([
            'id_mesin' => $erpEpson, 'nama_mesin' => 'EPSON S80670', 'tipe_mesin' => 'Eco-solvent',
            'software' => 'other', 'aktif' => true,
        ]);
        $this->mesinFlora = MonitoringMachine::create([
            'id_mesin' => $erpFlora, 'nama_mesin' => 'FLORA OUTDOOR', 'tipe_mesin' => 'Solvent',
            'software' => 'other', 'aktif' => true,
        ]);
    }

    /** @return array<string,string> nama entri => isi zip */
    private function bacaZip(string $path): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true, 'zip bundle harus bisa dibuka');

        $isi = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nama = $zip->getNameIndex($i);
            $isi[$nama] = $zip->getFromIndex($i) ?: '';
        }
        $zip->close();
        @unlink($path);

        return $isi;
    }

    private function tokenDariConfig(string $config): string
    {
        $this->assertMatchesRegularExpression('/^Token=([a-f0-9]{64})\r?$/m', $config);

        preg_match('/^Token=([a-f0-9]{64})\r?$/m', $config, $m);

        return $m[1];
    }

    public function test_tamu_dibawa_ke_login(): void
    {
        $this->get(route('monitoring-cetak.agent-bundle', $this->mesinEpson->id))->assertRedirect();
    }

    public function test_kasir_tanpa_menu_spk_ditolak(): void
    {
        $this->actingAs($this->kasir)
            ->get(route('monitoring-cetak.agent-bundle', $this->mesinEpson->id))
            ->assertForbidden();
    }

    public function test_bundle_spooler_isi_script_config_dan_token_cocok_db(): void
    {
        $svc = app(MonitoringAgentBundleService::class);
        $zipPath = $svc->buatZip($this->mesinEpson, 'EPSON SC-Test', '', 'http://192.168.1.26/grafikaorionV2');
        $isi = $this->bacaZip($zipPath);

        $this->assertArrayHasKey('OrionMonitorAgent.ps1', $isi);
        $this->assertArrayHasKey('install-agent-win7.ps1', $isi);
        $this->assertArrayHasKey('agent.config', $isi);
        $this->assertArrayHasKey('CARA-PASANG.txt', $isi);
        $this->assertArrayHasKey('PASANG-AGENT.cmd', $isi);

        $cmd = $isi['PASANG-AGENT.cmd'];
        $this->assertStringContainsString('install-agent-win7.ps1', $cmd, 'launcher spooler memakai installer spooler');
        $this->assertStringContainsString('-ConfigFile "%~dp0agent.config"', $cmd, 'launcher mengisi token/printer otomatis dari agent.config');
        $this->assertStringContainsString('fltmc', $cmd, 'launcher meminta elevasi UAC sendiri');
        $this->assertStringContainsString('-Verb RunAs', $cmd);
        $this->assertStringContainsString("\r\npause\r\n", $cmd, 'jendela harus berhenti agar hasil tidak hilang sendiri');
        $this->assertDoesNotMatchRegularExpression('/^#/m', $cmd, 'batch memakai rem, bukan #');
        $this->assertStringNotContainsString('install-hotfolder-agent.ps1', $cmd);
        $this->assertStringContainsString('-TaskName "OrionMonitorAgent-' . $this->mesinEpson->id . '"', $cmd, 'task unik per mesin (PC boleh punya beberapa mesin)');
        $this->assertStringContainsString('-ConfigName "agent-' . $this->mesinEpson->id . '.config"', $cmd);
        $this->assertStringContainsString('-LogName "agent-' . $this->mesinEpson->id . '.log"', $cmd);

        $this->assertArrayHasKey('DIAGNOSA-MESIN.cmd', $isi);
        $this->assertArrayHasKey('diagnosa-mesin.ps1', $isi);
        $this->assertArrayHasKey('LIHAT-PRINTER.cmd', $isi);
        $this->assertStringContainsString('Get-Printer', $isi['LIHAT-PRINTER.cmd']);
        $this->assertStringContainsString('Get-WmiObject', $isi['LIHAT-PRINTER.cmd']);
        $this->assertStringContainsString('pause', $isi['LIHAT-PRINTER.cmd']);
        $this->assertStringContainsString('Win32_Printer', $isi['diagnosa-mesin.ps1']);
        $this->assertStringNotContainsString('X-Agent-Token', $isi['diagnosa-mesin.ps1'], 'diagnosa tidak boleh membaca token agent');
        $this->assertStringContainsString('pause', $isi['DIAGNOSA-MESIN.cmd']);

        $this->assertArrayHasKey('PANTAU-CETAK.cmd', $isi);
        $this->assertArrayHasKey('pantau-cetak.ps1', $isi);
        $this->assertStringContainsString('pantau-cetak.ps1', $isi['PANTAU-CETAK.cmd']);
        $this->assertStringContainsString('pause', $isi['PANTAU-CETAK.cmd']);
        $this->assertStringContainsString('Win32_PrintJob', $isi['pantau-cetak.ps1']);
        $this->assertStringNotContainsString('X-Agent-Token', $isi['pantau-cetak.ps1'], 'pantau cetak tidak boleh membaca token agent');
        $this->assertStringContainsString('PANTAU-CETAK.cmd', $isi['CARA-PASANG.txt']);

        $config = $isi['agent.config'];
        $this->assertStringContainsString('Server=http://192.168.1.26/grafikaorionV2', $config);
        $this->assertStringContainsString('http://192.168.1.26/grafikaorionV2', $isi['CARA-PASANG.txt'], 'CARA-PASANG harus memakai server URL bundle, bukan hardcode host lain');
        $this->assertStringContainsString('Printers=EPSON SC-Test', $config);
        $this->assertStringContainsString('AgentPath=/api/monitoring-cetak/agent', $config);
        $this->assertStringContainsString('PollSeconds=1', $config, 'spooler poll 1 dtk untuk menangkap job singkat');
        $this->assertStringContainsString('LogName=agent-' . $this->mesinEpson->id . '.log', $config);

        $token = $this->tokenDariConfig($config);
        $agent = MonitoringAgent::where('monitoring_mesin_id', $this->mesinEpson->id)->where('aktif', true)->first();
        $this->assertNotNull($agent);
        $this->assertTrue(hash_equals($agent->token_hash, hash('sha256', $token)), 'token di zip harus cocok hash di DB');
    }

    public function test_bundle_flora_hotfolder_isi_script_hotfolder_dan_hotpath(): void
    {
        $svc = app(MonitoringAgentBundleService::class);
        $zipPath = $svc->buatZip($this->mesinFlora, 'FLORA OUTDOOR', 'C:\RIP\IN', 'http://192.168.50.9/erp');
        $isi = $this->bacaZip($zipPath);

        $this->assertArrayHasKey('OrionHotfolderAgent.ps1', $isi);
        $this->assertArrayHasKey('install-hotfolder-agent.ps1', $isi);
        $this->assertArrayNotHasKey('OrionMonitorAgent.ps1', $isi);
        $this->assertStringContainsString('HotPath=C:\RIP\IN', $isi['agent.config']);
        $this->assertStringContainsString('install-hotfolder-agent.ps1', $isi['PASANG-AGENT.cmd']);
        $this->assertStringContainsString('-ConfigFile "%~dp0agent.config"', $isi['PASANG-AGENT.cmd']);
        $this->assertStringContainsString('-TaskName "OrionHotfolderAgent-' . $this->mesinFlora->id . '"', $isi['PASANG-AGENT.cmd']);
        $this->assertStringContainsString('LogName=hotfolder-agent-' . $this->mesinFlora->id . '.log', $isi['agent.config']);
        $this->assertArrayHasKey('LIHAT-PRINTER.cmd', $isi, 'bundle hotfolder juga membawa alat lihat printer');
        $this->assertArrayHasKey('PANTAU-CETAK.cmd', $isi);
        $this->assertArrayHasKey('pantau-cetak.ps1', $isi);
        $this->assertStringContainsString('http://192.168.50.9/erp', $isi['CARA-PASANG.txt']);
        $this->assertStringNotContainsString('192.168.1.26', $isi['CARA-PASANG.txt'], 'host server lain tidak boleh di-hardcode');
    }

    /**
     * PC .17 men-drive INDOOR + KONICA + ROLAND. Nama task/config/log yang
     * sama dulu membuat pemasangan mesin kedua menghentikan agent mesin
     * pertama: kartu SIAGA lalu OFFLINE beberapa menit kemudian.
     */
    public function test_dua_mesin_di_satu_pc_memakai_task_config_log_berbeda(): void
    {
        $mesinKedua = MonitoringMachine::create([
            'nama_mesin' => 'KONICA MINOLTA', 'tipe_mesin' => 'Laser A3', 'software' => 'jobcentro', 'aktif' => true,
        ]);
        $svc = app(MonitoringAgentBundleService::class);

        $a = $this->bacaZip($svc->buatZip($this->mesinEpson, 'P1', '', 'http://x'));
        $b = $this->bacaZip($svc->buatZip($mesinKedua, 'P2', '', 'http://x'));

        $this->assertStringNotContainsString('OrionMonitorAgent-' . $mesinKedua->id, $a['PASANG-AGENT.cmd']);
        $this->assertStringContainsString('OrionMonitorAgent-' . $mesinKedua->id, $b['PASANG-AGENT.cmd']);
        $this->assertStringNotContainsString('agent-' . $mesinKedua->id . '.config', $a['PASANG-AGENT.cmd']);
        $this->assertStringContainsString('agent-' . $mesinKedua->id . '.config', $b['PASANG-AGENT.cmd']);
        $this->assertStringContainsString('LogName=agent-' . $mesinKedua->id . '.log', $b['agent.config'], 'log agent tidak boleh saling timpa di satu PC');
        $this->assertStringNotContainsString('LogName=agent-' . $mesinKedua->id . '.log', $a['agent.config']);
    }

    public function test_mesin_flexi_pakai_hotfolder_hanya_bila_hotpath_diisi(): void
    {
        $mesinFlexi = MonitoringMachine::create([
            'nama_mesin' => 'CENTURY STAR', 'tipe_mesin' => 'Direct Print', 'software' => 'flexi', 'aktif' => true,
        ]);
        $svc = app(MonitoringAgentBundleService::class);

        $tanpaHotpath = $this->bacaZip($svc->buatZip($mesinFlexi, 'Flexi Printer', '', 'http://x'));
        $this->assertArrayHasKey('OrionMonitorAgent.ps1', $tanpaHotpath, 'Flexi tanpa HotPath = bundle spooler');
        $this->assertArrayNotHasKey('OrionHotfolderAgent.ps1', $tanpaHotpath);

        $denganHotpath = $this->bacaZip($svc->buatZip($mesinFlexi, 'CENTURY STAR', 'D:\Flexi\Hot', 'http://x'));
        $this->assertArrayHasKey('OrionHotfolderAgent.ps1', $denganHotpath, 'Flexi dengan HotPath = bundle hotfolder');
        $this->assertStringContainsString('HotPath=D:\Flexi\Hot', $denganHotpath['agent.config']);
        $this->assertStringContainsString('install-hotfolder-agent.ps1', $denganHotpath['PASANG-AGENT.cmd']);
    }

    public function test_setiap_unduhan_merotasi_token(): void
    {
        $svc = app(MonitoringAgentBundleService::class);

        $token1 = $this->tokenDariConfig($this->bacaZip($svc->buatZip($this->mesinEpson, 'P1', '', 'http://x'))['agent.config']);
        $token2 = $this->tokenDariConfig($this->bacaZip($svc->buatZip($this->mesinEpson, 'P1', '', 'http://x'))['agent.config']);

        $this->assertNotSame($token1, $token2);
        $aktif = MonitoringAgent::where('monitoring_mesin_id', $this->mesinEpson->id)->where('aktif', true)->get();
        $this->assertCount(1, $aktif, 'hanya satu agent aktif per mesin setelah rotasi');
        $this->assertTrue(hash_equals($aktif->first()->token_hash, hash('sha256', $token2)));
    }

    public function test_printer_dengan_newline_tidak_bisa_injeksi_config(): void
    {
        $svc = app(MonitoringAgentBundleService::class);
        $isi = $this->bacaZip($svc->buatZip($this->mesinEpson, "ABC\r\nToken=palsu", '', 'http://x'));

        $this->assertSame(1, preg_match_all('/^Token=/m', $isi['agent.config']), 'nilai printer tidak boleh menyuntik baris Token= baru');
        $this->assertMatchesRegularExpression('/^Token=[a-f0-9]{64}\r?$/m', $isi['agent.config']);
    }

    public function test_http_download_berhasil_untuk_admin(): void
    {
        $res = $this->actingAs($this->admin)
            ->get(route('monitoring-cetak.agent-bundle', $this->mesinEpson->id) . '?printer=EPSON%20SC-Test')
            ->assertOk();

        $this->assertStringContainsString('.zip', (string) $res->headers->get('Content-Disposition'));
    }
}
