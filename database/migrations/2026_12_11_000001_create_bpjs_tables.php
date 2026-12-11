<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->string('bpjs_number', 13)->nullable()->unique()->after('ihs_number'); // nomor kartu JKN
            $table->string('phone', 20)->nullable()->after('bpjs_number');
        });

        Schema::table('practitioners', function (Blueprint $table) {
            $table->string('bpjs_doctor_code')->nullable()->index()->after('ihs_number'); // kode dokter HFIS
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->string('bpjs_poli_code')->nullable()->index()->after('satusehat_id'); // kode poli BPJS (mis. INT, 001)
        });

        Schema::create('bpjs_queues', function (Blueprint $table) {
            $table->id();
            $table->string('kodebooking')->unique();
            $table->enum('channel', ['mobile_jkn', 'onsite']);
            $table->enum('faskes_type', ['fkrtl', 'fktp']);
            $table->enum('jenispasien', ['JKN', 'NON JKN'])->default('JKN');

            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nomorkartu', 13)->nullable()->index();
            $table->string('nik', 16)->nullable();
            $table->string('nohp', 20)->nullable();
            $table->string('norm')->nullable();

            $table->date('tanggalperiksa');
            $table->string('kodepoli');
            $table->string('namapoli')->nullable();
            $table->string('kodedokter')->nullable();
            $table->string('namadokter')->nullable();
            $table->string('jampraktek', 11)->nullable();
            $table->unsignedTinyInteger('jeniskunjungan')->nullable(); // 1 rujukan FKTP, 2 rujukan internal, 3 kontrol, 4 rujukan antar RS
            $table->string('nomorreferensi')->nullable();
            $table->text('keluhan')->nullable();

            $table->string('nomorantrean');
            $table->unsignedInteger('angkaantrean');
            $table->unsignedBigInteger('estimasidilayani')->nullable(); // ms

            $table->enum('status', ['waiting', 'checked_in', 'called', 'served', 'cancelled'])->default('waiting')->index();
            $table->unsignedTinyInteger('last_taskid')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('called_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();

            // Pengiriman antrean onsite & update status ke WS BPJS
            $table->enum('bpjs_sync_status', ['pending', 'success', 'failed', 'skipped'])->default('pending');
            $table->text('bpjs_sync_error')->nullable();
            $table->timestamps();

            $table->unique(['tanggalperiksa', 'kodepoli', 'angkaantrean']);
            $table->index(['tanggalperiksa', 'kodepoli', 'kodedokter']);
        });

        Schema::create('bpjs_logs', function (Blueprint $table) {
            $table->id();
            $table->string('service', 20)->index();
            $table->string('method', 10);
            $table->string('url', 1000);
            $table->unsignedSmallInteger('status')->nullable();
            $table->string('code', 10)->nullable();
            $table->longText('request')->nullable();
            $table->longText('response')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bpjs_logs');
        Schema::dropIfExists('bpjs_queues');

        Schema::table('locations', fn (Blueprint $table) => $table->dropColumn('bpjs_poli_code'));
        Schema::table('practitioners', fn (Blueprint $table) => $table->dropColumn('bpjs_doctor_code'));
        Schema::table('patients', function (Blueprint $table) {
            $table->dropUnique(['bpjs_number']);
            $table->dropColumn(['bpjs_number', 'phone']);
        });
    }
};
