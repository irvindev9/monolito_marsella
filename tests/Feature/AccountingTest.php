<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Mail\AccountingStatementUploadedMail;
use App\Models\AccountingCategory;
use App\Models\AccountingStatement;
use App\Models\User;
use App\Notifications\AccountingStatementPushNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    public function test_inquilino_cannot_access_accounting_data_even_if_admin(): void
    {
        $admin = User::factory()->create(['role_id' => 1]);
        $this->assertEquals('inquilino', $admin->resident_type);

        $category = AccountingCategory::first();
        $statement = AccountingStatement::create([
            'period' => '2026-11',
            'initial_balance' => 1000,
            'status' => 'published',
        ]);
        $statement->movements()->create([
            'accounting_category_id' => $category->id,
            'movement_date' => '2026-11-05',
            'type' => 'expense',
            'original_concept' => 'RAW BANK REF',
            'normalized_concept' => 'Gasto secreto',
            'amount' => 250,
            'is_unlocked' => true,
        ]);
        $statement->recalculateTotals();

        $response = $this->actingAs($admin)->getJson('/api/accounting/public');

        $response->assertOk()
            ->assertJson([
                'authorized' => false,
                'resident_type' => 'inquilino',
            ])
            ->assertJsonMissingPath('account_balance')
            ->assertJsonMissingPath('statement');
    }

    public function test_admin_can_update_user_resident_type(): void
    {
        $admin = User::factory()->create(['role_id' => 1]);
        $user = User::factory()->create(['role_id' => 2, 'resident_type' => 'inquilino']);

        $this->actingAs($admin)
            ->putJson("/api/users/{$user->id}", ['resident_type' => 'residente'])
            ->assertOk();

        $this->assertEquals('residente', $user->fresh()->resident_type);
    }

    public function test_resident_only_sees_published_statements_and_unlocked_normalized_concepts(): void
    {
        $resident = User::factory()->create(['role_id' => 2, 'resident_type' => 'residente']);
        $category = AccountingCategory::where('name', 'Mantenimiento')->firstOrFail();

        $published = AccountingStatement::create([
            'period' => '2026-10',
            'initial_balance' => 50000,
            'status' => 'published',
        ]);
        $locked = $published->movements()->create([
            'accounting_category_id' => $category->id,
            'movement_date' => '2026-10-03',
            'type' => 'expense',
            'original_concept' => 'BNET 1507276511 PRIVADO',
            'normalized_concept' => 'Reparación oculta',
            'amount' => 3000,
            'is_unlocked' => false,
        ]);
        $unlocked = $published->movements()->create([
            'accounting_category_id' => $category->id,
            'movement_date' => '2026-10-15',
            'type' => 'expense',
            'original_concept' => 'T17 SPEI BANCOPPEL JARDINERIA',
            'normalized_concept' => 'Jardinería octubre',
            'amount' => 9000,
            'is_unlocked' => true,
        ]);
        $published->recalculateTotals();

        $draft = AccountingStatement::create([
            'period' => '2026-11',
            'initial_balance' => 38000,
            'status' => 'draft',
        ]);
        $draft->movements()->create([
            'accounting_category_id' => $category->id,
            'movement_date' => '2026-11-02',
            'type' => 'income',
            'original_concept' => 'DRAFT',
            'normalized_concept' => 'Borrador',
            'amount' => 500,
            'is_unlocked' => true,
        ]);
        $draft->recalculateTotals();

        $response = $this->actingAs($resident)->getJson('/api/accounting/public');

        $response->assertOk()
            ->assertJson([
                'authorized' => true,
                'account_balance' => 38000.0,
                'latest_period' => '2026-10',
                'available_periods' => ['2026-10'],
                'statement' => [
                    'period' => '2026-10',
                    'final_balance' => 38000.0,
                ],
            ]);

        $movements = $response->json('statement.movements');
        $this->assertCount(2, $movements);

        $first = collect($movements)->firstWhere('id', $locked->id);
        $second = collect($movements)->firstWhere('id', $unlocked->id);

        $this->assertNull($first['concept']);
        $this->assertFalse($first['is_unlocked']);
        $this->assertArrayNotHasKey('original_concept', $first);

        $this->assertEquals('Jardinería octubre', $second['concept']);
        $this->assertTrue($second['is_unlocked']);
        $this->assertArrayNotHasKey('original_concept', $second);

        $body = $response->getContent();
        $this->assertStringNotContainsString('Reparación oculta', $body);
        $this->assertStringNotContainsString('BNET 1507276511 PRIVADO', $body);
        $this->assertStringNotContainsString('T17 SPEI BANCOPPEL JARDINERIA', $body);
        $this->assertStringNotContainsString('2026-11', $body);
    }

    public function test_import_and_dynamic_recalculation_across_draft_and_published(): void
    {
        $admin = User::factory()->create(['role_id' => 1]);

        $importResponse = $this->actingAs($admin)->postJson('/api/accounting/statements/import', [
            'period' => '2026-11',
            'initial_balance' => 70565.60,
            'movements' => [
                [
                    'movement_date' => '2026-11-09',
                    'type' => 'income',
                    'category_name' => 'BeResident',
                    'original_concept' => 'T20 SPEI RECIBIDO BANREGIO AUTORIDAD EN PROYECTOS',
                    'normalized_concept' => 'Retiro BeResident',
                    'amount' => 23000.00,
                ],
                [
                    'movement_date' => '2026-11-02',
                    'type' => 'income',
                    'category_name' => 'Terraza',
                    'original_concept' => 'N06 PAGO CUENTA DE TERCERO',
                    'normalized_concept' => 'Abono terraza',
                    'amount' => 3600.00,
                ],
                [
                    'movement_date' => '2026-11-04',
                    'type' => 'expense',
                    'category_name' => 'Servicios',
                    'original_concept' => 'A15 CFEDC04J3B1223',
                    'normalized_concept' => 'Pago CFE',
                    'amount' => 6057.00,
                ],
                [
                    'movement_date' => '2026-11-28',
                    'type' => 'expense',
                    'category_name' => 'Mantenimiento',
                    'original_concept' => 'VARIOS MANTENIMIENTO',
                    'normalized_concept' => 'Mantenimiento y jardinería',
                    'amount' => 28080.77,
                ],
                [
                    'movement_date' => '2026-11-30',
                    'type' => 'expense',
                    'category_name' => 'Decoración',
                    'original_concept' => 'T17 SPEI LUCES',
                    'normalized_concept' => 'Luces en terraza y pórtico',
                    'amount' => 1500.00,
                ],
                [
                    'movement_date' => '2026-11-06',
                    'type' => 'expense',
                    'category_name' => 'Comisiones bancarias',
                    'original_concept' => 'S39/S40 SERV BANCA INTERNET + IVA',
                    'normalized_concept' => 'Comisión banca por internet e IVA',
                    'amount' => 30.16,
                ],
            ],
        ]);

        $importResponse->assertStatus(201)
            ->assertJson([
                'statement' => [
                    'period' => '2026-11',
                    'status' => 'draft',
                    'initial_balance' => 70565.60,
                    'total_income' => 26600.00,
                    'total_expense' => 35667.93,
                    'final_balance' => 61497.67,
                ],
            ]);

        $statementId = $importResponse->json('statement.id');

        // Publish statement
        $this->actingAs($admin)
            ->putJson("/api/accounting/statements/{$statementId}", ['status' => 'published'])
            ->assertOk()
            ->assertJson(['status' => 'published', 'approved_by' => $admin->id]);

        // Add movement while published -> totals recalculate dynamically
        $catId = AccountingCategory::where('name', 'Mantenimiento')->firstOrFail()->id;
        $addMove = $this->actingAs($admin)
            ->postJson("/api/accounting/statements/{$statementId}/movements", [
                'movement_date' => '2026-11-29',
                'type' => 'expense',
                'accounting_category_id' => $catId,
                'normalized_concept' => 'Ajuste extra',
                'amount' => 100.00,
            ]);

        $addMove->assertStatus(201)
            ->assertJson([
                'statement' => [
                    'total_expense' => 35767.93,
                    'final_balance' => 61397.67,
                ],
            ]);

        $movementId = $addMove->json('movement.id');

        // Edit movement amount while published
        $this->actingAs($admin)
            ->putJson("/api/accounting/movements/{$movementId}", ['amount' => 200.00])
            ->assertOk()
            ->assertJson([
                'statement' => [
                    'total_expense' => 35867.93,
                    'final_balance' => 61297.67,
                ],
            ]);

        // Delete movement while published
        $this->actingAs($admin)
            ->deleteJson("/api/accounting/movements/{$movementId}")
            ->assertOk()
            ->assertJson([
                'statement' => [
                    'total_expense' => 35667.93,
                    'final_balance' => 61497.67,
                ],
            ]);

        // Update initial balance -> final balance recalculates
        $this->actingAs($admin)
            ->putJson("/api/accounting/statements/{$statementId}", ['initial_balance' => 71000.00])
            ->assertOk()
            ->assertJson([
                'initial_balance' => 71000.00,
                'final_balance' => 61932.07,
            ]);
    }

    public function test_admin_can_create_category_and_duplicates_are_rejected(): void
    {
        $admin = User::factory()->create(['role_id' => 1]);

        $this->actingAs($admin)
            ->postJson('/api/accounting/categories', ['name' => 'Seguridad'])
            ->assertStatus(201)
            ->assertJson(['name' => 'Seguridad']);

        $this->actingAs($admin)
            ->postJson('/api/accounting/categories', ['name' => 'seguridad'])
            ->assertStatus(422);
    }

    public function test_mcp_browser_auth_flow_end_to_end(): void
    {
        $nonAdmin = User::factory()->create(['role_id' => 2]);
        $admin = User::factory()->create(['role_id' => 1]);

        $startRes = $this->postJson('/api/mcp/auth/start')->assertOk();
        $deviceCode = $startRes->json('device_code');
        $userCode = $startRes->json('user_code');

        // Non-admin cannot approve
        $this->actingAs($nonAdmin)
            ->postJson('/api/mcp/auth/approve', ['code' => $userCode])
            ->assertStatus(403);

        // Pending poll before admin approval
        $this->postJson('/api/mcp/auth/poll', ['device_code' => $deviceCode])
            ->assertOk()
            ->assertJson(['status' => 'pending']);

        // Admin approves
        $this->actingAs($admin)
            ->postJson('/api/mcp/auth/approve', ['code' => $userCode])
            ->assertOk();

        // Poll retrieves token once
        $pollRes = $this->postJson('/api/mcp/auth/poll', ['device_code' => $deviceCode])
            ->assertOk()
            ->assertJson(['status' => 'approved']);

        $token = $pollRes->json('token');
        $this->assertNotEmpty($token);

        // Second poll fails (one-time pickup)
        $this->postJson('/api/mcp/auth/poll', ['device_code' => $deviceCode])
            ->assertStatus(404);

        // Reset auth session so Bearer token is verified independently
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/mcp/auth/me')
            ->assertOk()
            ->assertJson([
                'authenticated' => true,
                'user' => [
                    'id' => $admin->id,
                    'role_id' => 1,
                ],
            ]);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/accounting/statements/import', [
                'period' => '2026-12',
                'initial_balance' => 61497.67,
                'movements' => [],
            ])
            ->assertStatus(201)
            ->assertJson([
                'statement' => [
                    'period' => '2026-12',
                    'status' => 'draft',
                    'final_balance' => 61497.67,
                ],
            ]);
    }

    public function test_csrf_allows_mcp_endpoints_and_valid_bearer_tokens_only(): void
    {
        $this->app->instance(
            VerifyCsrfToken::class,
            new class($this->app, $this->app['encrypter']) extends VerifyCsrfToken {
                protected function runningUnitTests()
                {
                    return false;
                }
            }
        );

        $startRes = $this->postJson('/api/mcp/auth/start')->assertOk();
        $deviceCode = $startRes->json('device_code');

        $this->postJson('/api/mcp/auth/poll', ['device_code' => $deviceCode])
            ->assertOk()
            ->assertJson(['status' => 'pending']);

        $admin = User::factory()->create(['role_id' => 1]);
        $token = $admin->createToken('marsella-accounting-mcp', ['accounting:mcp'])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/accounting/categories', ['name' => 'Vigilancia'])
            ->assertStatus(201);

        $this->withHeader('Authorization', 'Bearer invalid-token')
            ->postJson('/api/accounting/categories', ['name' => 'Otro'])
            ->assertStatus(419);

        $this->actingAs($admin)
            ->postJson('/api/accounting/categories', ['name' => 'Otro'])
            ->assertStatus(419);
    }

    public function test_admin_can_toggle_all_statement_concepts_visibility(): void
    {
        $admin = User::factory()->create(['role_id' => 1]);
        $category = AccountingCategory::firstOrCreate(['name' => 'Mantenimiento']);
        $statement = AccountingStatement::create([
            'period' => '2026-10',
            'status' => 'draft',
            'initial_balance' => 1000,
        ]);

        $m1 = $statement->movements()->create([
            'accounting_category_id' => $category->id,
            'movement_date' => '2026-10-05',
            'type' => 'expense',
            'normalized_concept' => 'Pintura',
            'amount' => 250,
            'is_unlocked' => false,
        ]);
        $m2 = $statement->movements()->create([
            'accounting_category_id' => $category->id,
            'movement_date' => '2026-10-10',
            'type' => 'income',
            'normalized_concept' => 'Cuota',
            'amount' => 500,
            'is_unlocked' => true,
        ]);

        // Unlock all
        $this->actingAs($admin)
            ->putJson("/api/accounting/statements/{$statement->id}", ['movements_unlocked' => true])
            ->assertOk();

        $this->assertTrue((bool) $m1->fresh()->is_unlocked);
        $this->assertTrue((bool) $m2->fresh()->is_unlocked);

        // Lock all
        $this->actingAs($admin)
            ->putJson("/api/accounting/statements/{$statement->id}", ['movements_unlocked' => false])
            ->assertOk();

        $this->assertFalse((bool) $m1->fresh()->is_unlocked);
        $this->assertFalse((bool) $m2->fresh()->is_unlocked);
    }

    public function test_import_draft_notifies_admins_by_email_and_push(): void
    {
        Mail::fake();
        Notification::fake();

        config([
            'webpush.vapid.public_key' => 'test-public',
            'webpush.vapid.private_key' => 'test-private',
        ]);

        $adminWithPush = User::factory()->create(['role_id' => 1]);
        $adminWithPush->updatePushSubscription('https://example.com/push/admin', 'p256dh', 'auth');

        $adminWithoutPush = User::factory()->create(['role_id' => 1]);

        $resident = User::factory()->create(['role_id' => 2, 'resident_type' => 'residente']);
        $resident->updatePushSubscription('https://example.com/push/resident', 'p256dh', 'auth');

        $this->actingAs($adminWithPush)
            ->postJson('/api/accounting/statements/import', [
                'period' => '2026-11',
                'initial_balance' => 70565.60,
                'movements' => [
                    [
                        'movement_date' => '2026-11-04',
                        'type' => 'expense',
                        'category_name' => 'Servicios',
                        'normalized_concept' => 'Pago CFE',
                        'amount' => 3217.00,
                    ],
                ],
            ])
            ->assertStatus(201);

        Mail::assertSent(AccountingStatementUploadedMail::class, function (AccountingStatementUploadedMail $mail) use ($adminWithPush, $adminWithoutPush, $resident) {
            return $mail->hasTo($adminWithPush->email)
                && $mail->hasTo($adminWithoutPush->email)
                && ! $mail->hasTo($resident->email)
                && str_contains($mail->envelope()->subject, 'noviembre de 2026')
                && str_contains($mail->render(), 'noviembre de 2026');
        });

        Notification::assertSentTo($adminWithPush, AccountingStatementPushNotification::class, function (AccountingStatementPushNotification $notification) use ($adminWithPush) {
            $push = $notification->toWebPush($adminWithPush, $notification)->toArray();

            return str_contains($push['title'] ?? '', 'noviembre de 2026')
                && str_contains($push['body'] ?? '', 'noviembre de 2026');
        });

        Notification::assertNotSentTo($adminWithoutPush, AccountingStatementPushNotification::class);
        Notification::assertNotSentTo($resident, AccountingStatementPushNotification::class);
    }

    public function test_mcp_bundle_requires_authenticated_mcp_admin_token(): void
    {
        $admin = User::factory()->create(['role_id' => 1]);
        $resident = User::factory()->create(['role_id' => 2, 'resident_type' => 'residente']);

        // Unauthenticated
        $this->getJson('/api/mcp/bundle')->assertStatus(401);

        // Non-admin with MCP token -> 403
        $residentToken = $resident->createToken('resident-mcp', ['accounting:mcp'])->plainTextToken;
        $this->withHeader('Authorization', "Bearer {$residentToken}")
            ->getJson('/api/mcp/bundle')
            ->assertStatus(403);
        $this->app['auth']->forgetGuards();

        // Admin with web session (not MCP PAT) -> 403
        $this->actingAs($admin)
            ->getJson('/api/mcp/bundle')
            ->assertStatus(403);
        $this->app['auth']->forgetGuards();

        // Admin with PAT lacking accounting:mcp ability -> 403
        $limitedToken = $admin->createToken('other-token', ['other:ability'])->plainTextToken;
        $this->withHeader('Authorization', "Bearer {$limitedToken}")
            ->getJson('/api/mcp/bundle')
            ->assertStatus(403);
        $this->app['auth']->forgetGuards();

        // Admin with valid MCP token -> 200 with verified SHA-256 hashes
        $mcpToken = $admin->createToken('marsella-accounting-mcp', ['accounting:mcp'])->plainTextToken;
        $response = $this->withHeader('Authorization', "Bearer {$mcpToken}")
            ->getJson('/api/mcp/bundle')
            ->assertOk()
            ->assertJsonStructure([
                'version',
                'sha256',
                'index_sha256',
                'package_sha256',
                'updated_at',
                'files' => ['index.js', 'package.json'],
            ]);

        $indexSha = $response->json('index_sha256');
        $packageSha = $response->json('package_sha256');
        $files = $response->json('files');

        $this->assertSame(hash('sha256', $files['index.js']), $indexSha);
        $this->assertSame(hash('sha256', $files['package.json']), $packageSha);
        $this->assertSame(hash('sha256', $indexSha.':'.$packageSha), $response->json('sha256'));
    }
}
