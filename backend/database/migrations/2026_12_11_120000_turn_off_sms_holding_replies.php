<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('organizer_sms_settings')->update(['assistant_holding_reply_enabled' => false]);
    }

    public function down(): void {}
};
