<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflows', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('trigger', 40)->index(); // import.committed, schedule.daily, schedule.monthly, manual
            $t->json('conditions')->nullable();
            $t->string('action', 60);
            $t->json('action_params')->nullable();
            $t->boolean('is_enabled')->default(true);
            $t->unsignedTinyInteger('max_retries')->default(3);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('last_run_at')->nullable();
            $t->timestamps();
        });

        Schema::create('workflow_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workflow_id')->constrained()->cascadeOnDelete();
            $t->string('dedupe_key')->unique();
            $t->string('trigger_event', 40);
            $t->json('context')->nullable();
            $t->string('status', 20)->default('running')->index(); // running success failed skipped
            $t->text('result')->nullable();
            $t->text('error')->nullable();
            $t->unsignedTinyInteger('attempt')->default(1);
            $t->unsignedInteger('affected')->default(0);
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });

        Schema::create('app_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type', 40)->index();
            $t->string('severity', 10)->default('info'); // info warning critical success
            $t->string('title');
            $t->text('body')->nullable();
            $t->string('link')->nullable();
            $t->string('dedupe_key')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'read_at']);
            $t->unique(['user_id', 'dedupe_key']);
        });

        Schema::create('notification_channels', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 20)->unique(); // in_app, email, whatsapp
            $t->boolean('is_configured')->default(false);
            $t->boolean('is_enabled')->default(false);
            $t->json('config')->nullable();
            $t->timestamps();
        });

        Schema::create('operational_alerts', function (Blueprint $t) {
            $t->id();
            $t->string('type', 40)->index(); // low_target, low_stock, overstock, discrepancy, overdue_action, import_failed
            $t->string('severity', 10);
            $t->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->text('detail')->nullable();
            $t->string('link')->nullable();
            $t->string('dedupe_key')->unique();
            $t->foreignId('workflow_run_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
        });

        Schema::create('report_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('report_type', 40);
            $t->json('filters')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('report_schedules', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('report_type', 40);
            $t->json('filters')->nullable();
            $t->string('frequency', 10); // daily weekly monthly
            $t->string('format', 5)->default('xlsx');
            $t->boolean('is_active')->default(true);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('last_run_at')->nullable();
            $t->date('next_run_on')->nullable();
            $t->timestamps();
        });

        Schema::create('generated_reports', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('report_type', 40)->index();
            $t->string('title');
            $t->json('filters')->nullable();
            $t->string('format', 5);
            $t->string('file_path')->nullable();
            $t->unsignedInteger('row_count')->default(0);
            $t->string('approval_status', 20)->default('draft')->index();
            $t->foreignId('report_schedule_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('approvals', function (Blueprint $t) {
            $t->id();
            $t->morphs('approvable');
            $t->string('status', 20)->default('draft')->index(); // draft submitted under_review approved rejected revision_required
            $t->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('note')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });

        Schema::create('approval_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('approval_id')->constrained()->cascadeOnDelete();
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20);
            $t->text('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('category', 20)->index(); // auth, data, import, workflow, approval, report, admin
            $t->string('action', 60);
            $t->string('subject_type')->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->text('description');
            $t->json('changes')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
            $t->index(['subject_type', 'subject_id']);
        });

        Schema::create('system_settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->text('value');
            $t->string('description')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['system_settings', 'activity_logs', 'approval_histories', 'approvals', 'generated_reports', 'report_schedules', 'report_templates', 'operational_alerts', 'notification_channels', 'app_notifications', 'workflow_runs', 'workflows'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
