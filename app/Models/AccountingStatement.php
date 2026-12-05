<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AccountingStatement extends Model
{
    use HasFactory;

    protected $fillable = [
        'period',
        'initial_balance',
        'total_income',
        'total_expense',
        'final_balance',
        'status',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'initial_balance' => 'float',
        'total_income' => 'float',
        'total_expense' => 'float',
        'final_balance' => 'float',
        'approved_at' => 'datetime',
    ];

    public function movements()
    {
        return $this->hasMany(AccountingMovement::class)->orderBy('movement_date')->orderBy('id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function periodLabel(): string
    {
        return Carbon::createFromFormat('!Y-m', $this->period)
            ->locale('es')
            ->translatedFormat('F \d\e Y');
    }

    /**
     * Recompute income, expense, and final balance from persisted movements.
     */
    public function recalculateTotals(): self
    {
        $income = $this->movements()->where('type', 'income')->sum('amount');
        $expense = $this->movements()->where('type', 'expense')->sum('amount');

        $this->total_income = round((float) $income, 2);
        $this->total_expense = round((float) $expense, 2);
        $this->final_balance = round((float) $this->initial_balance + $this->total_income - $this->total_expense, 2);
        $this->save();

        return $this;
    }
}
