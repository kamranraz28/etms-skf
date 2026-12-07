<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multiple quotation/supporting files submitted by a vendor with a bid.
 * Replaces the single bids.document_path column for new submissions while
 * keeping that column for existing bids (backfilled in the next migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bid_attachments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('bid_id');
            $t->string('original_name');
            $t->string('stored_path');
            $t->string('mime_type', 100)->nullable();
            $t->unsignedBigInteger('file_size')->nullable();
            $t->timestamps();

            $t->index('bid_id');
            $t->foreign('bid_id')->references('id')->on('bids')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bid_attachments');
    }
};
