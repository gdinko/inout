<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inout_cities', function (Blueprint $table): void {
            $table->unsignedBigInteger('country_id')->nullable()->after('id')->index();
            $table->unsignedBigInteger('group_city_id')->nullable()->after('city_id')->index();
        });

        Schema::table('inout_courier_offices', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true)->after('city_uuid');
            $table->string('geocoded_city_name_local')->nullable()->after('city_name');
            $table->string('geocoded_city_name_latin')->nullable()->after('geocoded_city_name_local');
            $table->string('geocoded_county_local')->nullable()->after('geocoded_city_name_latin');
        });
    }

    public function down(): void
    {
        Schema::table('inout_courier_offices', function (Blueprint $table): void {
            $table->dropColumn(['is_active', 'geocoded_city_name_local', 'geocoded_city_name_latin', 'geocoded_county_local']);
        });

        Schema::table('inout_cities', function (Blueprint $table): void {
            $table->dropIndex(['country_id']);
            $table->dropIndex(['group_city_id']);
            $table->dropColumn(['country_id', 'group_city_id']);
        });
    }
};
