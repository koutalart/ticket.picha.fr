<?php

use HiEvents\DomainObjects\Enums\AttendeeDetailsCollectionMethod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PICHA (Jo, 07/12 evening): the first and last name of each participant is always asked, so PER_TICKET is the default again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_settings', static function (Blueprint $table) {
            $table->string('attendee_details_collection_method')->default(AttendeeDetailsCollectionMethod::PER_TICKET->name)->change();
        });

        Schema::table('organizer_settings', static function (Blueprint $table) {
            $table->string('default_attendee_details_collection_method')->default(AttendeeDetailsCollectionMethod::PER_TICKET->name)->change();
        });
    }

    public function down(): void
    {
        Schema::table('event_settings', static function (Blueprint $table) {
            $table->string('attendee_details_collection_method')->default(AttendeeDetailsCollectionMethod::PER_ORDER->name)->change();
        });

        Schema::table('organizer_settings', static function (Blueprint $table) {
            $table->string('default_attendee_details_collection_method')->default(AttendeeDetailsCollectionMethod::PER_ORDER->name)->change();
        });
    }
};
