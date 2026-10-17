<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenders', function (Blueprint $t) {
            $t->boolean('vat_inclusive')->default(false)->after('tax_percent');
        });
    }

    public function down(): void
    {
        Schema::table('tenders', function (Blueprint $t) {
            $t->dropColumn('vat_inclusive');
        });
    }
};
