<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Existing bids stored one quotation PDF in bids.document_path. Copy those
 * references into bid_attachments so the new CS attachment viewer shows them
 * alongside newly uploaded files.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('bids')->whereNotNull('document_path')->orderBy('id')->chunk(100, function ($bids) {
            foreach ($bids as $bid) {
                $exists = DB::table('bid_attachments')
                    ->where('bid_id', $bid->id)
                    ->where('stored_path', $bid->document_path)
                    ->exists();
                if ($exists) {
                    continue;
                }

                $when = $bid->submitted_at ?? $bid->created_at ?? now();

                DB::table('bid_attachments')->insert([
                    'bid_id' => $bid->id,
                    'original_name' => basename($bid->document_path),
                    'stored_path' => $bid->document_path,
                    'mime_type' => 'application/pdf',
                    'file_size' => null,
                    'created_at' => $when,
                    'updated_at' => $when,
                ]);
            }
        });
    }

    public function down(): void
    {
        $paths = DB::table('bids')->whereNotNull('document_path')->pluck('document_path')->all();
        if ($paths !== []) {
            DB::table('bid_attachments')->whereIn('stored_path', $paths)->delete();
        }
    }
};
