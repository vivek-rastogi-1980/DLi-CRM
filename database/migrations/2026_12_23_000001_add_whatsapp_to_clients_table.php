<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // Empty when the client uses the phone number for WhatsApp too.
            $table->string('whatsapp', 50)->nullable()->after('phone_normalized');
            $table->string('whatsapp_normalized', 20)->nullable()->after('whatsapp');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['whatsapp', 'whatsapp_normalized']);
        });
    }
};
