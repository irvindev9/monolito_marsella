<?php

namespace App\Http\Controllers;

use App\Mail\AccountingStatementUploadedMail;
use App\Models\AccountingCategory;
use App\Models\AccountingMovement;
use App\Models\AccountingStatement;
use App\Models\User;
use App\Notifications\AccountingStatementPushNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

class AccountingController extends Controller
{
    /**
     * Public resident-facing accounting view (strictly gated by resident_type).
     */
    public function publicIndex(Request $request)
    {
        $user = $request->user();

        if ($user->resident_type !== 'residente') {
            return response()->json([
                'authorized' => false,
                'resident_type' => $user->resident_type ?? 'inquilino',
                'message' => 'Información exclusiva para residentes. Tu cuenta está registrada actualmente como inquilino, por lo que no tienes acceso al estado de cuenta. Si eres propietario o residente y crees que esto es un error, comunícate con el comité para actualizar tu perfil.',
            ]);
        }

        $publishedStatements = AccountingStatement::where('status', 'published')
            ->orderByDesc('period')
            ->get();

        $latest = $publishedStatements->first();
        $requestedPeriod = $request->query('period');
        $selected = $requestedPeriod
            ? ($publishedStatements->firstWhere('period', $requestedPeriod) ?? $latest)
            : $latest;

        $statementPayload = null;
        if ($selected) {
            $selected->load('movements.category');

            $statementPayload = [
                'period' => $selected->period,
                'initial_balance' => (float) $selected->initial_balance,
                'total_income' => (float) $selected->total_income,
                'total_expense' => (float) $selected->total_expense,
                'final_balance' => (float) $selected->final_balance,
                'movements' => $selected->movements->map(function (AccountingMovement $m) {
                    return [
                        'id' => $m->id,
                        'movement_date' => $m->movement_date->format('Y-m-d'),
                        'type' => $m->type,
                        'category_name' => $m->category->name,
                        'amount' => (float) $m->amount,
                        'is_unlocked' => (bool) $m->is_unlocked,
                        'concept' => $m->is_unlocked ? $m->normalized_concept : null,
                    ];
                })->values(),
            ];
        }

        return response()->json([
            'authorized' => true,
            'resident_type' => 'residente',
            'account_balance' => $latest ? (float) $latest->final_balance : null,
            'latest_period' => $latest?->period,
            'available_periods' => $publishedStatements->pluck('period')->values(),
            'statement' => $statementPayload,
        ]);
    }

    /**
     * Count of preliminary statements pending admin approval.
     */
    public function draftsCount()
    {
        return response()->json(AccountingStatement::where('status', 'draft')->count());
    }

    /**
     * List all accounting categories with movement counts.
     */
    public function categories()
    {
        return response()->json(
            AccountingCategory::withCount('movements')->orderBy('name')->get()
        );
    }

    /**
     * Create a new accounting category (case-insensitive unique).
     */
    public function storeCategory(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
        ]);

        $name = trim($validated['name']);
        if ($name === '') {
            return response()->json(['message' => 'El nombre del tipo no puede estar vacío.'], 422);
        }

        $exists = AccountingCategory::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists();
        if ($exists) {
            return response()->json(['message' => "El tipo '{$name}' ya existe."], 422);
        }

        $category = AccountingCategory::create(['name' => $name]);

        return response()->json($category, 201);
    }

    /**
     * List all accounting statements for admin historical comparison.
     */
    public function statements()
    {
        $statements = AccountingStatement::with('approver:id,name')
            ->withCount('movements')
            ->orderByDesc('period')
            ->get();

        $latestPublished = $statements->firstWhere('status', 'published');

        return response()->json([
            'published_account_balance' => $latestPublished ? (float) $latestPublished->final_balance : null,
            'statements' => $statements,
        ]);
    }

    /**
     * Show detailed statement with movements and category breakdown for admin.
     */
    public function showStatement(string $period)
    {
        $statement = AccountingStatement::where('period', $period)
            ->with(['movements.category', 'approver:id,name'])
            ->firstOrFail();

        $totalExpense = (float) $statement->total_expense;

        $breakdown = $statement->movements
            ->groupBy('accounting_category_id')
            ->map(function ($items) use ($totalExpense) {
                $first = $items->first();
                $income = round((float) $items->where('type', 'income')->sum('amount'), 2);
                $expense = round((float) $items->where('type', 'expense')->sum('amount'), 2);

                return [
                    'category_id' => $first->accounting_category_id,
                    'category_name' => $first->category->name,
                    'movements_count' => $items->count(),
                    'income' => $income,
                    'expense' => $expense,
                    'expense_percent' => $totalExpense > 0 ? round(($expense / $totalExpense) * 100, 1) : 0,
                ];
            })
            ->sort(function ($a, $b) {
                if ($a['expense'] !== $b['expense']) {
                    return $b['expense'] <=> $a['expense'];
                }
                return $b['income'] <=> $a['income'];
            })
            ->values();

        return response()->json([
            'statement' => $statement,
            'category_breakdown' => $breakdown,
        ]);
    }

    /**
     * Manually create a new monthly statement as draft from Admin UI.
     */
    public function storeStatement(Request $request)
    {
        $validated = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/', 'unique:accounting_statements,period'],
            'initial_balance' => 'required|numeric',
        ]);

        $statement = AccountingStatement::create([
            'period' => $validated['period'],
            'initial_balance' => $validated['initial_balance'],
            'status' => 'draft',
        ]);

        $statement->recalculateTotals();

        return response()->json($statement, 201);
    }

    /**
     * Import or overwrite a monthly statement as preliminary draft (used by MCP).
     */
    public function importDraft(Request $request)
    {
        $validated = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'initial_balance' => 'required|numeric',
            'overwrite' => 'sometimes|boolean',
            'movements' => 'present|array',
            'movements.*.movement_date' => 'required|date_format:Y-m-d',
            'movements.*.type' => 'required|in:income,expense',
            'movements.*.category_name' => 'required_without:movements.*.accounting_category_id|string|max:100',
            'movements.*.accounting_category_id' => 'required_without:movements.*.category_name|integer|exists:accounting_categories,id',
            'movements.*.original_concept' => 'nullable|string|max:2000',
            'movements.*.normalized_concept' => 'required|string|max:255',
            'movements.*.amount' => 'required|numeric|gt:0',
            'movements.*.is_unlocked' => 'sometimes|boolean',
        ]);

        $period = $validated['period'];
        $existing = AccountingStatement::where('period', $period)->first();

        if ($existing && $existing->status === 'published' && ! $request->boolean('overwrite')) {
            return response()->json([
                'message' => "El periodo {$period} ya está publicado. Usa overwrite=true si deseas reemplazarlo como versión preliminar.",
            ], 409);
        }

        $categories = AccountingCategory::all();
        $categoriesByLower = $categories->keyBy(fn (AccountingCategory $c) => mb_strtolower($c->name));

        $resolvedMovements = [];
        $unknownCategories = [];

        foreach ($validated['movements'] as $row) {
            $categoryId = $row['accounting_category_id'] ?? null;
            if (! $categoryId) {
                $catName = trim($row['category_name']);
                $matched = $categoriesByLower->get(mb_strtolower($catName));
                if (! $matched) {
                    $unknownCategories[$catName] = true;
                    continue;
                }
                $categoryId = $matched->id;
            }

            $resolvedMovements[] = [
                'accounting_category_id' => $categoryId,
                'movement_date' => $row['movement_date'],
                'type' => $row['type'],
                'original_concept' => $row['original_concept'] ?? null,
                'normalized_concept' => trim($row['normalized_concept']),
                'amount' => round((float) $row['amount'], 2),
                'is_unlocked' => (bool) ($row['is_unlocked'] ?? false),
            ];
        }

        if (! empty($unknownCategories)) {
            return response()->json([
                'message' => 'Existen tipos de movimiento no registrados. Mapea a un tipo existente o créalo primero.',
                'unknown_categories' => array_keys($unknownCategories),
                'available_categories' => $categories->pluck('name')->values(),
            ], 422);
        }

        $createdNew = $existing === null;

        $statement = DB::transaction(function () use ($existing, $period, $validated, $resolvedMovements) {
            $statement = $existing ?? new AccountingStatement(['period' => $period]);
            $statement->initial_balance = round((float) $validated['initial_balance'], 2);
            $statement->status = 'draft';
            $statement->approved_by = null;
            $statement->approved_at = null;
            $statement->save();

            $statement->movements()->delete();

            foreach ($resolvedMovements as $movementData) {
                $statement->movements()->create($movementData);
            }

            $statement->recalculateTotals();

            return $statement;
        });

        $statement->loadCount('movements');
        $this->notifyAdminsStatementUploaded($statement);

        return response()->json([
            'message' => 'Estado de cuenta guardado como versión preliminar.',
            'statement' => $statement,
            'movements_count' => $statement->movements_count,
        ], $createdNew ? 201 : 200);
    }

    private function notifyAdminsStatementUploaded(AccountingStatement $statement): void
    {
        $adminEmails = User::where('role_id', 1)
            ->whereNotNull('email')
            ->pluck('email')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (! empty($adminEmails)) {
            if (config('mail.default') === 'resend' && empty(config('services.resend.key')) && empty(config('resend.api_key'))) {
                Log::warning('No se encontró la API key de Resend (RESEND_KEY); no se envió el correo de contabilidad.', [
                    'statement_id' => $statement->id,
                    'period' => $statement->period,
                ]);
            } else {
                try {
                    Mail::to($adminEmails)->send(new AccountingStatementUploadedMail($statement));
                } catch (\Throwable $e) {
                    Log::error('Error al enviar correo de estado de cuenta: ' . $e->getMessage(), [
                        'statement_id' => $statement->id,
                        'period' => $statement->period,
                    ]);
                }
            }
        }

        if (empty(config('webpush.vapid.public_key')) || empty(config('webpush.vapid.private_key'))) {
            return;
        }

        try {
            $pushAdmins = User::where('role_id', 1)->whereHas('pushSubscriptions')->get();
            if ($pushAdmins->isNotEmpty()) {
                Notification::send($pushAdmins, new AccountingStatementPushNotification($statement));
            }
        } catch (\Throwable $e) {
            Log::error('Error al enviar notificación push de estado de cuenta: ' . $e->getMessage(), [
                'statement_id' => $statement->id,
                'period' => $statement->period,
            ]);
        }
    }

    /**
     * Update initial balance and/or publish/unpublish status of a statement.
     */
    public function updateStatement(Request $request, int $id)
    {
        $validated = $request->validate([
            'initial_balance' => 'sometimes|numeric',
            'status' => 'sometimes|in:draft,published',
            'movements_unlocked' => 'sometimes|boolean',
        ]);

        $statement = AccountingStatement::findOrFail($id);

        if (array_key_exists('initial_balance', $validated)) {
            $statement->initial_balance = round((float) $validated['initial_balance'], 2);
        }

        if (array_key_exists('status', $validated)) {
            if ($validated['status'] === 'published') {
                $statement->status = 'published';
                $statement->approved_by = $request->user()->id;
                $statement->approved_at = now();
            } else {
                $statement->status = 'draft';
                $statement->approved_by = null;
                $statement->approved_at = null;
            }
        }

        if (array_key_exists('movements_unlocked', $validated)) {
            $statement->movements()->update(['is_unlocked' => (bool) $validated['movements_unlocked']]);
        }

        $statement->recalculateTotals();
        $statement->load('approver:id,name');

        return response()->json($statement);
    }

    /**
     * Add a movement to a statement (draft or published) and recalculate totals.
     */
    public function storeMovement(Request $request, int $statementId)
    {
        $statement = AccountingStatement::findOrFail($statementId);

        $validated = $request->validate([
            'movement_date' => 'required|date_format:Y-m-d',
            'type' => 'required|in:income,expense',
            'accounting_category_id' => 'required|exists:accounting_categories,id',
            'normalized_concept' => 'required|string|max:255',
            'original_concept' => 'nullable|string|max:2000',
            'amount' => 'required|numeric|gt:0',
            'is_unlocked' => 'sometimes|boolean',
        ]);

        $movement = $statement->movements()->create([
            'movement_date' => $validated['movement_date'],
            'type' => $validated['type'],
            'accounting_category_id' => $validated['accounting_category_id'],
            'normalized_concept' => trim($validated['normalized_concept']),
            'original_concept' => $validated['original_concept'] ?? null,
            'amount' => round((float) $validated['amount'], 2),
            'is_unlocked' => (bool) ($validated['is_unlocked'] ?? false),
        ]);

        $statement->recalculateTotals();

        return response()->json([
            'movement' => $movement->load('category'),
            'statement' => $statement,
        ], 201);
    }

    /**
     * Update a movement (including single-field is_unlocked toggle) and recalculate totals.
     */
    public function updateMovement(Request $request, int $id)
    {
        $movement = AccountingMovement::findOrFail($id);

        $validated = $request->validate([
            'movement_date' => 'sometimes|date_format:Y-m-d',
            'type' => 'sometimes|in:income,expense',
            'accounting_category_id' => 'sometimes|exists:accounting_categories,id',
            'normalized_concept' => 'sometimes|string|max:255',
            'original_concept' => 'nullable|string|max:2000',
            'amount' => 'sometimes|numeric|gt:0',
            'is_unlocked' => 'sometimes|boolean',
        ]);

        if (array_key_exists('normalized_concept', $validated)) {
            $validated['normalized_concept'] = trim($validated['normalized_concept']);
        }
        if (array_key_exists('amount', $validated)) {
            $validated['amount'] = round((float) $validated['amount'], 2);
        }

        $movement->fill($validated);
        $movement->save();

        $statement = $movement->statement;
        $statement->recalculateTotals();

        return response()->json([
            'movement' => $movement->load('category'),
            'statement' => $statement,
        ]);
    }

    /**
     * Delete a movement and recalculate statement totals.
     */
    public function destroyMovement(int $id)
    {
        $movement = AccountingMovement::findOrFail($id);
        $statement = $movement->statement;

        $movement->delete();
        $statement->recalculateTotals();

        return response()->json([
            'message' => 'Movimiento eliminado',
            'statement' => $statement,
        ]);
    }
}
