<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SAP vendor master records do not always carry an email address. Keep the
 * column nullable for inbound sync; the web form still requires an email.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $t) {
            $t->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('vendors')->whereNull('email')->update(['email' => '']);

        Schema::table('vendors', function (Blueprint $t) {
            $t->string('email')->nullable(false)->change();
        });
    }
};
