<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_cards', static function (Blueprint $table) {
            $table->foreignId('contact_id')->nullable()->after('organizer_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_cards', static function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_id');
        });
    }
};
