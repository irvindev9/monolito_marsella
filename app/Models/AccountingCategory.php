<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AccountingCategory extends Model
{
    use HasFactory;

    protected $fillable = ['name'];

    public function movements()
    {
        return $this->hasMany(AccountingMovement::class);
    }
}
