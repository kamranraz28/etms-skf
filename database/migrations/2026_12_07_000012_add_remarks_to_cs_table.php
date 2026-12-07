<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Free-text remarks/notes on a comparative statement, editable while the CS
 * is in draft and included in the approved PDF.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cs', function (Blueprint $t) {
            $t->text('remarks')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('cs', function (Blueprint $t) {
            $t->dropColumn('remarks');
        });
    }
};
