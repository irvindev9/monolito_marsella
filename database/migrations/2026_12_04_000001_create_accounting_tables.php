<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('accounting_statements', function (Blueprint $table) {
            $table->id();
            $table->string('period', 7)->unique();
            $table->decimal('initial_balance', 12, 2)->default(0);
            $table->decimal('total_income', 12, 2)->default(0);
            $table->decimal('total_expense', 12, 2)->default(0);
            $table->decimal('final_balance', 12, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('accounting_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accounting_statement_id')->constrained('accounting_statements')->cascadeOnDelete();
            $table->foreignId('accounting_category_id')->constrained('accounting_categories')->restrictOnDelete();
            $table->date('movement_date');
            $table->string('type', 10);
            $table->text('original_concept')->nullable();
            $table->string('normalized_concept', 255);
            $table->decimal('amount', 12, 2);
            $table->boolean('is_unlocked')->default(false);
            $table->timestamps();

            $table->index(['accounting_statement_id', 'movement_date']);
        });

        $now = now();
        $categories = [
            'Mantenimiento',
            'Servicios',
            'BeResident',
            'Decoración',
            'Terraza',
            'Comisiones bancarias',
        ];

        foreach ($categories as $name) {
            if (! DB::table('accounting_categories')->where('name', $name)->exists()) {
                DB::table('accounting_categories')->insert([
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_movements');
        Schema::dropIfExists('accounting_statements');
        Schema::dropIfExists('accounting_categories');
    }
};
