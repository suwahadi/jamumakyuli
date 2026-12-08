<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('testimonials', function (Blueprint $table): void {
            $table->string('name')->nullable()->change();
            $table->unsignedTinyInteger('rating')->nullable()->default(null)->change();
            $table->boolean('is_active')->default(true)->after('image');
            $table->unsignedInteger('sort_order')->default(0)->after('is_active');
        });

        DB::table('testimonials')->update(['sort_order' => DB::raw('id')]);
    }

    public function down(): void
    {
        DB::table('testimonials')->whereNull('name')->update(['name' => '']);
        DB::table('testimonials')->whereNull('rating')->update(['rating' => 5]);

        Schema::table('testimonials', function (Blueprint $table): void {
            $table->dropColumn(['is_active', 'sort_order']);
            $table->string('name')->change();
            $table->unsignedTinyInteger('rating')->default(5)->change();
        });
    }
};
