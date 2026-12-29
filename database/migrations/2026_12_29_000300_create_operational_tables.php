<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_daily', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained()->restrictOnDelete();
            $t->date('sales_date');
            $t->foreignId('category_id')->constrained('product_categories')->restrictOnDelete();
            $t->decimal('sales_amount', 15, 2);
            $t->unsignedInteger('transactions')->default(0);
            $t->foreignId('import_batch_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['store_id', 'sales_date', 'category_id'], 'sales_business_key');
            $t->index('sales_date');
        });

        Schema::create('sales_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained()->restrictOnDelete();
            $t->char('period', 7); // YYYY-MM
            $t->decimal('target_amount', 15, 2);
            $t->foreignId('import_batch_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['store_id', 'period']);
        });

        Schema::create('inventory_snapshots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->date('snapshot_date');
            $t->integer('system_qty');
            $t->integer('physical_qty')->nullable();
            $t->integer('qty_in')->default(0);
            $t->integer('qty_out')->default(0);
            $t->foreignId('import_batch_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['store_id', 'product_id', 'snapshot_date'], 'inventory_business_key');
            $t->index('snapshot_date');
        });

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->foreignId('store_id')->constrained()->restrictOnDelete();
            $t->date('work_date');
            $t->string('status', 12); // hadir, terlambat, izin, sakit, alpa, cuti
            $t->time('check_in')->nullable();
            $t->time('check_out')->nullable();
            $t->unsignedSmallInteger('late_minutes')->default(0);
            $t->foreignId('import_batch_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['employee_id', 'work_date']);
            $t->index(['store_id', 'work_date']);
        });

        Schema::create('audit_findings', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->foreignId('store_id')->constrained()->restrictOnDelete();
            $t->date('audit_date');
            $t->string('category', 40); // kebersihan, stok, kas, keamanan, pelayanan, display
            $t->string('priority', 10); // rendah, sedang, tinggi, kritis
            $t->text('description');
            $t->string('pic_name')->nullable();
            $t->foreignId('pic_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->date('due_date');
            $t->string('status', 20)->default('open')->index(); // open, in_progress, resolved, overdue, closed
            $t->date('resolved_at')->nullable();
            $t->foreignId('import_batch_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['store_id', 'audit_date']);
        });

        Schema::create('corrective_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('audit_finding_id')->constrained()->cascadeOnDelete();
            $t->text('action');
            $t->string('status_from', 20)->nullable();
            $t->string('status_to', 20);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('store_checklists', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained()->restrictOnDelete();
            $t->date('check_date');
            $t->unsignedTinyInteger('items_total');
            $t->unsignedTinyInteger('items_passed');
            $t->string('checked_by')->nullable();
            $t->timestamps();
            $t->unique(['store_id', 'check_date']);
        });
    }

    public function down(): void
    {
        foreach (['store_checklists', 'corrective_actions', 'audit_findings', 'attendances', 'inventory_snapshots', 'sales_targets', 'sales_daily'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
