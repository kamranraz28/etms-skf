<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenders', function (Blueprint $t) {
            $t->decimal('vat_percent', 5, 2)->default(0)->after('deadline');
            $t->decimal('tax_percent', 5, 2)->default(0)->after('vat_percent');
        });
        Schema::table('bids', function (Blueprint $t) {
            $t->boolean('price_includes_tax')->default(false)->after('total_price');
        });
    }

    public function down(): void
    {
        Schema::table('bids', function (Blueprint $t) {
            $t->dropColumn('price_includes_tax');
        });
        Schema::table('tenders', function (Blueprint $t) {
            $t->dropColumn(['vat_percent', 'tax_percent']);
        });
    }
};
