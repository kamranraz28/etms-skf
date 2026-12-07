<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Files uploaded by staff on the tender screen (notice, terms, specs, ...).
 * These are internal documents, distinct from vendor bid attachments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_attachments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tender_id');
            $t->unsignedBigInteger('uploaded_by')->nullable();
            $t->string('original_name');
            $t->string('stored_path');
            $t->string('mime_type', 100)->nullable();
            $t->unsignedBigInteger('file_size')->nullable();
            $t->timestamps();

            $t->index('tender_id');
            $t->foreign('tender_id')->references('id')->on('tenders')->cascadeOnDelete();
            $t->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_attachments');
    }
};
