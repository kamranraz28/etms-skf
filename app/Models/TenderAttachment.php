<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class TenderAttachment extends Model
{
    use HasFactory;

    protected $table = 'tender_attachments';

    protected $fillable = [
        'tender_id', 'uploaded_by', 'original_name', 'stored_path',
        'mime_type', 'file_size',
    ];

    protected $casts = ['file_size' => 'integer'];

    public function tender() { return $this->belongsTo(Tender::class); }
    public function uploader() { return $this->belongsTo(User::class, 'uploaded_by'); }
}
