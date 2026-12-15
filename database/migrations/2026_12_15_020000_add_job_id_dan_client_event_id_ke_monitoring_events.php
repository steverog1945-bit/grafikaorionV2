<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identitas job + idempotensi event Monitoring Cetak.
 *
 * - `job_id`: identitas job spooler dari agent (sebelumnya hanya tersimpan
 *   di dalam `detail` JSON dan tidak pernah dibaca server). Sesi cetak kini
 *   dipasangkan per job_id ini, supaya completed satu job tidak menutup
 *   sesi job antrean berikutnya pada mesin yang sama.
 * - `client_event_id`: UUID buatan agent per event logis. Unique per agent
 *   membuat pengiriman ulang (retry setelah POST gagal) tidak menggandakan
 *   baris event — dan karenanya tidak menggandakan hitungan luas/tinta.
 *
 * Additive & idempoten: baris lama bernilai NULL dan tetap dipakai lewat
 * fallback identitas lama (detail.job_id / doc_name) di service.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('monitoring_events')) {
            return;
        }

        if (! Schema::hasColumn('monitoring_events', 'job_id')) {
            Schema::table('monitoring_events', function (Blueprint $table) {
                $table->string('job_id', 64)->nullable()->after('doc_name');
            });
        }

        if (! Schema::hasColumn('monitoring_events', 'client_event_id')) {
            Schema::table('monitoring_events', function (Blueprint $table) {
                $table->string('client_event_id', 64)->nullable()->after('job_id');
            });
        }

        if (! Schema::hasIndex('monitoring_events', 'monitoring_events_agent_client_unique')) {
            Schema::table('monitoring_events', function (Blueprint $table) {
                $table->unique(['monitoring_agent_id', 'client_event_id'], 'monitoring_events_agent_client_unique');
            });
        }

        if (! Schema::hasIndex('monitoring_events', 'monitoring_events_mesin_job_idx')) {
            Schema::table('monitoring_events', function (Blueprint $table) {
                $table->index(['monitoring_mesin_id', 'job_id', 'created_at'], 'monitoring_events_mesin_job_idx');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('monitoring_events')) {
            return;
        }

        if (Schema::hasIndex('monitoring_events', 'monitoring_events_mesin_job_idx')) {
            Schema::table('monitoring_events', function (Blueprint $table) {
                $table->dropIndex('monitoring_events_mesin_job_idx');
            });
        }

        if (Schema::hasIndex('monitoring_events', 'monitoring_events_agent_client_unique')) {
            Schema::table('monitoring_events', function (Blueprint $table) {
                $table->dropUnique('monitoring_events_agent_client_unique');
            });
        }

        if (Schema::hasColumn('monitoring_events', 'client_event_id')) {
            Schema::table('monitoring_events', function (Blueprint $table) {
                $table->dropColumn('client_event_id');
            });
        }

        if (Schema::hasColumn('monitoring_events', 'job_id')) {
            Schema::table('monitoring_events', function (Blueprint $table) {
                $table->dropColumn('job_id');
            });
        }
    }
};
