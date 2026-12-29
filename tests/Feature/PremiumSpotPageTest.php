<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PremiumSpotPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_a_sign_in_link_instead_of_the_checkout_form(): void
    {
        $this->get(route('premium-spot.index'))
            ->assertOk()
            ->assertSee('Sign in to choose one of your products')
            ->assertDontSee('id="payment-button"', false);
    }

    public function test_a_signed_in_owner_can_select_their_product(): void
    {
        $user = User::factory()->create();
        Product::factory()->for($user)->create(['name' => 'Owned Premium Candidate']);
        Product::factory()->create(['name' => 'Another Owner Product']);

        $this->actingAs($user)->get(route('premium-spot.index'))
            ->assertOk()
            ->assertSee('Owned Premium Candidate')
            ->assertDontSee('Another Owner Product')
            ->assertSee('id="payment-button"', false);
    }
}
