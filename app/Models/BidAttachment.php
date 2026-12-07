<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class BidAttachment extends Model
{
    use HasFactory;

    protected $table = 'bid_attachments';

    protected $fillable = ['bid_id', 'original_name', 'stored_path', 'mime_type', 'file_size'];

    protected $casts = ['file_size' => 'integer'];

    public function bid() { return $this->belongsTo(Bid::class); }
}
