<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonitoringCetakRetensiTest extends TestCase
{
    use RefreshDatabase;

    private function sisipEvent(string $umur): void
    {
        $mesin = DB::table('monitoring_mesins')->value('id') ?? DB::table('monitoring_mesins')->insertGetId([
            'nama_mesin' => 'Mesin Uji', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $agent = DB::table('monitoring_agents')->value('id') ?? DB::table('monitoring_agents')->insertGetId([
            'monitoring_mesin_id' => $mesin, 'nama' => 'PC-UJI', 'token_hash' => hash('sha256', 'x'),
            'aktif' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('monitoring_events')->insert([
            'monitoring_agent_id' => $agent, 'monitoring_mesin_id' => $mesin, 'event' => 'completed',
            'created_at' => now()->modify($umur),
        ]);
    }

    public function test_event_lama_dihapus_event_baru_tetap(): void
    {
        $this->sisipEvent('-200 days');
        $this->sisipEvent('-100 days');
        $this->sisipEvent('-5 days');

        $this->artisan('monitoring-cetak:bersihkan', ['--hari' => 90])->assertExitCode(0);

        $this->assertSame(1, DB::table('monitoring_events')->count());
    }

    public function test_retensi_dari_config_dipakai_bila_opsi_kosong(): void
    {
        config(['monitoring_cetak.retensi_hari' => 30]);
        $this->sisipEvent('-40 days');
        $this->sisipEvent('-10 days');

        $this->artisan('monitoring-cetak:bersihkan')->assertExitCode(0);

        $this->assertSame(1, DB::table('monitoring_events')->count());
    }
}
