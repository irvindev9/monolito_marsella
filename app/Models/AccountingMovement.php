<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AccountingMovement extends Model
{
    use HasFactory;

    protected $fillable = [
        'accounting_statement_id',
        'accounting_category_id',
        'movement_date',
        'type',
        'original_concept',
        'normalized_concept',
        'amount',
        'is_unlocked',
    ];

    protected $casts = [
        'movement_date' => 'date:Y-m-d',
        'amount' => 'float',
        'is_unlocked' => 'boolean',
    ];

    public function statement()
    {
        return $this->belongsTo(AccountingStatement::class, 'accounting_statement_id');
    }

    public function category()
    {
        return $this->belongsTo(AccountingCategory::class, 'accounting_category_id');
    }
}
