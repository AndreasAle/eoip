<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('region_id')->constrained()->restrictOnDelete();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('area_id')->constrained()->restrictOnDelete();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->string('city')->nullable();
            $t->string('format', 20)->default('reguler');
            $t->decimal('floor_area_m2', 8, 1)->nullable();
            $t->date('opened_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->timestamps();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 40)->default('store_manager')->index();
            $t->foreignId('region_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('area_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_login_at')->nullable();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->foreignId('store_id')->constrained()->restrictOnDelete();
            $t->foreignId('department_id')->constrained()->restrictOnDelete();
            $t->string('position');
            $t->string('employment_type', 20)->default('tetap');
            $t->date('joined_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('product_categories', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('sku', 30)->unique();
            $t->string('name');
            $t->foreignId('category_id')->constrained('product_categories')->restrictOnDelete();
            $t->string('unit', 10)->default('pcs');
            $t->decimal('unit_price', 12, 2)->default(0);
            $t->unsignedInteger('min_stock')->default(10);
            $t->unsignedInteger('max_stock')->default(200);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('kpi_definitions', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name');
            $t->text('formula');
            $t->string('unit', 20);
            $t->string('source_table');
            $t->decimal('green_threshold', 10, 2)->nullable();
            $t->decimal('red_threshold', 10, 2)->nullable();
            $t->string('owner_role', 40)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_definitions');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
        Schema::dropIfExists('employees');
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('store_id');
            $t->dropConstrainedForeignId('area_id');
            $t->dropConstrainedForeignId('region_id');
            $t->dropColumn(['role', 'is_active', 'last_login_at']);
        });
        Schema::dropIfExists('departments');
        Schema::dropIfExists('stores');
        Schema::dropIfExists('areas');
        Schema::dropIfExists('regions');
    }
};
