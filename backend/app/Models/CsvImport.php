<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CsvImport extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'user_id', 'file_path', 'original_name', 'status', 'rows_total', 'rows_ok', 'rows_error', 'errors', 'created_ids'];

    protected $casts = ['errors' => 'array', 'created_ids' => 'array', 'rows_total' => 'integer', 'rows_ok' => 'integer', 'rows_error' => 'integer'];

    protected $hidden = ['file_path'];
}
