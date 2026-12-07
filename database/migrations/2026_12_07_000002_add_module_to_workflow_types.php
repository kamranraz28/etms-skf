<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Workflows are now scoped to a module so the vendor approval flow can be
 * configured separately from the comparative statement / claim flows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_types', function (Blueprint $t) {
            $t->string('module', 20)->default('cs')->after('name')->index();
        });
    }

    public function down(): void
    {
        Schema::table('workflow_types', function (Blueprint $t) {
            $t->dropIndex(['module']);
            $t->dropColumn('module');
        });
    }
};
