<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_sources', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name');
            $t->string('type', 20); // excel, csv, manual, rest_api, database
            $t->string('dataset', 30); // sales, inventory, attendance, audit, targets
            $t->string('owner_role', 40)->nullable();
            $t->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('description')->nullable();
            $t->string('purpose')->nullable();
            $t->json('config')->nullable();
            $t->string('schedule', 40)->nullable(); // null | daily | hourly
            $t->boolean('is_simulated')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('retention_days')->default(730);
            $t->timestamp('last_run_at')->nullable();
            $t->string('last_status', 20)->nullable();
            $t->timestamps();
        });

        Schema::create('mapping_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('dataset', 30)->index();
            $t->string('header_signature', 64)->index();
            $t->json('source_headers');
            $t->json('mapping'); // {target_field: source_header}
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('times_used')->default(0);
            $t->timestamps();
        });

        Schema::create('import_batches', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->foreignId('data_source_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('mapping_template_id')->nullable()->constrained()->nullOnDelete();
            $t->string('dataset', 30)->index();
            $t->string('source_type', 20);
            $t->string('original_filename')->nullable();
            $t->string('stored_path')->nullable();
            $t->string('file_hash', 64)->nullable()->index();
            $t->string('sheet_name')->nullable();
            $t->json('sheets')->nullable();
            $t->json('headers')->nullable();
            $t->json('mapping')->nullable();
            $t->string('status', 20)->default('uploaded')->index();
            // uploaded -> mapped -> validated -> committed | failed | cancelled
            $t->unsignedInteger('total_rows')->default(0);
            $t->unsignedInteger('valid_rows')->default(0);
            $t->unsignedInteger('invalid_rows')->default(0);
            $t->unsignedInteger('duplicate_rows')->default(0);
            $t->unsignedInteger('inserted_rows')->default(0);
            $t->unsignedInteger('updated_rows')->default(0);
            $t->foreignId('duplicate_of_batch_id')->nullable()->constrained('import_batches')->nullOnDelete();
            $t->text('error_message')->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('validated_at')->nullable();
            $t->timestamp('committed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('import_rows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('row_number');
            $t->json('raw_data');
            $t->json('normalized_data')->nullable();
            $t->string('business_key')->nullable()->index();
            $t->string('status', 20)->default('pending')->index(); // pending valid invalid duplicate committed skipped
            $t->json('errors')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['import_batch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('import_batches');
        Schema::dropIfExists('mapping_templates');
        Schema::dropIfExists('data_sources');
    }
};
