<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Models\House;
use App\Models\Reservation;
use App\Models\Street;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ReservationDryRunTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_returns_ok_without_creating_reservation_or_notifying(): void
    {
        Mail::fake();
        Notification::fake();

        $street = Street::first() ?? Street::create(['name' => 'Marsella']);
        $house = House::create(['street_id' => $street->id, 'house_number' => '301']);
        $resident = User::factory()->create(['role_id' => 2, 'house_id' => $house->id]);

        $futureDate = now()->addDays(5)->format('Y-m-d');

        $this->actingAs($resident)
            ->postJson('/api/reservations', [
                'reservation_date' => $futureDate,
                'dry_run' => true,
            ])
            ->assertOk()
            ->assertJson(['valid' => true]);

        $this->assertDatabaseCount('reservations', 0);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_dry_run_returns_validation_errors_when_user_cannot_reserve(): void
    {
        $residentWithoutHouse = User::factory()->create(['role_id' => 2, 'house_id' => null]);

        $this->actingAs($residentWithoutHouse)
            ->postJson('/api/reservations', [
                'reservation_date' => now()->addDays(5)->format('Y-m-d'),
                'dry_run' => true,
            ])
            ->assertStatus(422)
            ->assertJson(['No se te ha asignado un domicilio']);

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_dry_run_rejects_past_date(): void
    {
        $street = Street::first() ?? Street::create(['name' => 'Marsella']);
        $house = House::create(['street_id' => $street->id, 'house_number' => '302']);
        $resident = User::factory()->create(['role_id' => 2, 'house_id' => $house->id]);

        $this->actingAs($resident)
            ->postJson('/api/reservations', [
                'reservation_date' => now()->subDay()->format('Y-m-d'),
                'dry_run' => true,
            ])
            ->assertStatus(422)
            ->assertJsonFragment(['No se puede reservar para fechas anteriores a hoy']);

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_season_limit_message_formats_period_name_clearly(): void
    {
        $street = Street::first() ?? Street::create(['name' => 'Marsella']);
        $house = House::create(['street_id' => $street->id, 'house_number' => '303']);
        $resident = User::factory()->create(['role_id' => 2, 'house_id' => $house->id]);

        Config::where('slug', 'sd')->update(['setting' => '12']);
        Config::where('slug', 'ttps')->update(['setting' => '1']);

        Reservation::create([
            'house_id' => $house->id,
            'user_id' => $resident->id,
            'reservation_date' => date('Y-m-d 12:00:00'),
            'is_approved' => 1,
        ]);

        $this->actingAs($resident)
            ->postJson('/api/reservations', [
                'reservation_date' => now()->addDays(2)->format('Y-m-d'),
                'dry_run' => true,
            ])
            ->assertStatus(422)
            ->assertJsonFragment([
                'Ya alcanzaste el límite de reservaciones permitidas para este año (' . date('Y') . ')',
            ]);
    }
}
