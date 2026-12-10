<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('medical_record_number')->nullable()->unique();
            $table->string('nik', 16)->unique();
            $table->string('name');
            $table->enum('gender', ['male', 'female'])->nullable();
            $table->date('birth_date')->nullable();
            $table->string('ihs_number')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('practitioners', function (Blueprint $table) {
            $table->id();
            $table->string('nik', 16)->unique();
            $table->string('name');
            $table->string('ihs_number')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('satusehat_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->string('registration_number')->unique();
            $table->foreignId('patient_id')->constrained();
            $table->foreignId('practitioner_id')->constrained();
            $table->foreignId('location_id')->constrained();

            $table->dateTime('arrived_at');
            $table->dateTime('in_progress_at')->nullable();
            $table->dateTime('finished_at')->nullable();

            // Tanda-tanda vital (TTV)
            $table->unsignedSmallInteger('heart_rate')->nullable();        // x/menit
            $table->unsignedSmallInteger('respiratory_rate')->nullable();  // x/menit
            $table->unsignedSmallInteger('systolic')->nullable();          // mmHg
            $table->unsignedSmallInteger('diastolic')->nullable();         // mmHg
            $table->decimal('temperature', 4, 1)->nullable();              // Celsius
            $table->decimal('weight', 5, 1)->nullable();                   // kg
            $table->decimal('height', 5, 1)->nullable();                   // cm

            // Status sinkronisasi
            $table->string('satusehat_encounter_id')->nullable()->index();
            $table->json('satusehat_resources')->nullable();
            $table->enum('sync_status', ['pending', 'success', 'failed'])->default('pending')->index();
            $table->unsignedSmallInteger('sync_attempts')->default(0);
            $table->text('sync_error')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('visit_diagnoses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->string('code');     // ICD-10
            $table->string('display');
            $table->unsignedTinyInteger('rank')->default(1); // 1 = diagnosis utama
            $table->string('satusehat_id')->nullable();
            $table->timestamps();
        });

        Schema::create('visit_procedures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->string('code');     // ICD-9-CM
            $table->string('display');
            $table->string('satusehat_id')->nullable();
            $table->timestamps();
        });

        Schema::create('visit_medications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->string('kfa_code');
            $table->string('name');
            $table->string('form_code')->nullable();   // mis. BS066
            $table->string('form_name')->nullable();   // mis. Tablet
            $table->string('dosage_text');             // mis. 3x1 tablet sesudah makan
            $table->unsignedSmallInteger('frequency')->nullable();
            $table->unsignedSmallInteger('period')->default(1);
            $table->string('period_unit', 3)->default('d');
            $table->decimal('dose', 8, 2)->nullable();
            $table->string('dose_unit', 10)->nullable();     // v3-orderableDrugForm, mis. TAB
            $table->decimal('quantity', 8, 2)->nullable();
            $table->string('quantity_unit', 10)->nullable(); // v3-orderableDrugForm, mis. TAB
            $table->string('satusehat_medication_id')->nullable();
            $table->string('satusehat_request_id')->nullable();
            $table->timestamps();
        });

        Schema::create('satusehat_logs', function (Blueprint $table) {
            $table->id();
            $table->string('method', 10);
            $table->string('url', 1000);
            $table->unsignedSmallInteger('status')->nullable();
            $table->longText('request')->nullable();
            $table->longText('response')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('satusehat_logs');
        Schema::dropIfExists('visit_medications');
        Schema::dropIfExists('visit_procedures');
        Schema::dropIfExists('visit_diagnoses');
        Schema::dropIfExists('visits');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('practitioners');
        Schema::dropIfExists('patients');
    }
};
