<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Models\House;
use App\Models\Reservation;
use App\Models\Street;
use App\Models\User;
use App\Validations\ReservationsValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddressDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_address_detail_with_residents_and_reservation_counts(): void
    {
        $street = Street::first() ?? Street::create(['name' => 'Marsella']);
        $house = House::create(['street_id' => $street->id, 'house_number' => '205']);
        $otherHouse = House::create(['street_id' => $street->id, 'house_number' => '206']);

        $admin = User::factory()->create(['role_id' => 1]);
        $secondary = User::factory()->create([
            'name' => 'Ana Lopez',
            'house_id' => $house->id,
            'is_primary' => false,
            'phone' => '555-1111',
        ]);
        $primary = User::factory()->create([
            'name' => 'Carlos Perez',
            'house_id' => $house->id,
            'is_primary' => true,
            'phone' => '555-2222',
        ]);

        if (Config::where('slug', 'sd')->exists()) {
            Config::where('slug', 'sd')->update(['setting' => '3']);
        } else {
            $config = new Config();
            $config->name = 'season_duration';
            $config->slug = 'sd';
            $config->description = 'Duración';
            $config->setting = '3';
            $config->save();
        }

        $period = ReservationsValidator::currentPeriod(3);

        // Approved in current period (counted in both total and current period)
        Reservation::create([
            'house_id' => $house->id,
            'user_id' => $primary->id,
            'reservation_date' => date('Y-m-d 12:00:00', strtotime($period['start'])),
            'is_approved' => 1,
        ]);

        // Approved in previous year (counted in total only)
        Reservation::create([
            'house_id' => $house->id,
            'user_id' => $secondary->id,
            'reservation_date' => date('Y-m-d 12:00:00', strtotime('-1 year')),
            'is_approved' => 1,
        ]);

        // Pending and rejected (should not be counted as approved reservations)
        Reservation::create([
            'house_id' => $house->id,
            'user_id' => $primary->id,
            'reservation_date' => date('Y-m-d 12:00:00', strtotime($period['start'] . ' +1 day')),
            'is_approved' => 0,
        ]);
        Reservation::create([
            'house_id' => $house->id,
            'user_id' => $primary->id,
            'reservation_date' => date('Y-m-d 12:00:00', strtotime($period['start'] . ' +2 days')),
            'is_approved' => 2,
        ]);

        // Other house reservation (should not be counted)
        Reservation::create([
            'house_id' => $otherHouse->id,
            'user_id' => $admin->id,
            'reservation_date' => date('Y-m-d 12:00:00', strtotime($period['start'])),
            'is_approved' => 1,
        ]);

        $response = $this->actingAs($admin)->getJson("/api/addresses/{$house->id}");

        $response->assertOk()
            ->assertJson([
                'id' => $house->id,
                'house_number' => '205',
                'street' => ['id' => $street->id, 'name' => $street->name],
                'total_reservations' => 2,
                'current_period_reservations' => 1,
                'current_period_label' => $period['label'],
            ]);

        $residents = $response->json('users');
        $this->assertCount(2, $residents);
        $this->assertEquals($primary->id, $residents[0]['id']);
        $this->assertEquals($secondary->id, $residents[1]['id']);
    }

    public function test_non_admin_cannot_view_address_detail(): void
    {
        $street = Street::first() ?? Street::create(['name' => 'Marsella']);
        $house = House::create(['street_id' => $street->id, 'house_number' => '205']);
        $resident = User::factory()->create(['role_id' => 2, 'house_id' => $house->id]);

        $this->actingAs($resident)
            ->getJson("/api/addresses/{$house->id}")
            ->assertStatus(403);
    }
}
