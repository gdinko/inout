<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carrier_inout_trackings', function (Blueprint $table) {
            $table->id();
            $table->string('parcel_id');
            $table->string('carrier_signature');
            $table->string('carrier_account');
            $table->unsignedTinyInteger('test_mode');
            $table->json('meta');
            $table->timestamps();

            $table->unique(['carrier_account', 'test_mode', 'parcel_id'], 'inout_tracking_account_mode_parcel_unique');
            $table->index(['carrier_account', 'test_mode', 'created_at'], 'inout_tracking_account_mode_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carrier_inout_trackings');
    }
};
