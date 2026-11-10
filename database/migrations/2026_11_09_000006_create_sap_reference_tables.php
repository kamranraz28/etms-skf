<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SAP reference data used to interpret PR / PO payloads:
 *  - doc_types:       BSART document types and their department descriptions
 *  - purchase_groups: EKGRP purchasing groups (vendor categorisation)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doc_types', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10)->unique();
            $t->string('description', 100);
            $t->unsignedBigInteger('from_number')->nullable();
            $t->unsignedBigInteger('to_number')->nullable();
            $t->timestamps();
        });

        Schema::create('purchase_groups', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10)->unique();
            $t->string('description', 100);
            $t->timestamps();
        });

        $now = now();

        $docTypes = [
            ['ZCHR', 'Com. & HR GPR', 4030000000, 4039999999],
            ['ZCOM', 'Common GPR', 4010000000, 4019999999],
            ['ZENG', 'Engineering GPR', 4060000000, 4069999999],
            ['ZFAD', 'FAD GPR', 4020000000, 4029999999],
            ['ZMAH', 'Marketing - AHD GPR', 4080000000, 4089999999],
            ['ZMGR', 'Marketing - GRC GPR', 4120000000, 4129999999],
            ['ZMIB', 'Marketing - IBD GPR', 4110000000, 4119999999],
            ['ZMPH', 'Marketing - Pharma GPR', 4090000000, 4099999999],
            ['ZMRP', 'MRP PR', 6010000000, 6019999999],
            ['ZPPR', 'Project PR', 5010000000, 5019999999],
            ['ZPRD', 'Production GPR', 4040000000, 4049999999],
            ['ZQCA', 'QA GPR', 4050000000, 4059999999],
            ['ZRND', 'R&D GPR', 4070000000, 4079999999],
            ['ZSAH', 'Sales - AHD GPR', 4130000000, 4139999999],
            ['ZSIG', 'Sales - Institution GPR', 4150000000, 4159999999],
            ['ZSPH', 'Sales - Pharma GPR', 4140000000, 4149999999],
            ['ZSTO', 'STO PR', 4100000000, 4109999999],
        ];

        foreach ($docTypes as [$code, $description, $from, $to]) {
            DB::table('doc_types')->updateOrInsert(
                ['code' => $code],
                ['description' => $description, 'from_number' => $from, 'to_number' => $to, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        $purchaseGroups = [
            ['110', 'Raw Material'],
            ['120', 'Packaging Material'],
            ['130', 'Consumable Material'],
            ['140', 'Trading Material'],
            ['150', 'Lab Material'],
            ['160', 'Engineering Material'],
            ['170', 'Promo Material Gift'],
            ['180', 'Promo Material Print'],
            ['190', 'IT Purchase'],
            ['200', 'Service Purchase'],
            ['210', 'Non Inventory'],
            ['220', 'Capital Material'],
            ['230', 'Project Material'],
            ['240', 'R&D Material'],
            ['250', 'Loan Material'],
        ];

        foreach ($purchaseGroups as [$code, $description]) {
            DB::table('purchase_groups')->updateOrInsert(
                ['code' => $code],
                ['description' => $description, 'created_at' => $now, 'updated_at' => $now]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_groups');
        Schema::dropIfExists('doc_types');
    }
};
