<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ApiEndpoint extends Model
{
    use HasFactory;

    protected $table = 'api_endpoints';

    protected $fillable = [
        'name', 'operation', 'api_name', 'dev_api_name',
        'sender', 'receiver', 'company_id', 'object',
        'is_active', 'notes',
    ];

    protected $casts = ['is_active' => 'boolean'];
}
