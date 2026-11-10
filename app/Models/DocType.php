<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocType extends Model
{
    protected $table = 'doc_types';
    protected $fillable = ['code', 'description', 'from_number', 'to_number'];
}
