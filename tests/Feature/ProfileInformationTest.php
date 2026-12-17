<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Jetstream\Http\Livewire\UpdateProfileInformationForm;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileInformationTest extends TestCase
{
    use RefreshDatabase;

    public function test_current_profile_information_is_available(): void
    {
        $this->actingAs($user = User::factory()->create());

        $component = Livewire::test(UpdateProfileInformationForm::class);

        $this->assertEquals($user->name, $component->state['name']);
        $this->assertEquals($user->email, $component->state['email']);
    }

    public function test_profile_information_can_be_updated(): void
    {
        $this->actingAs($user = User::factory()->create());

        Livewire::test(UpdateProfileInformationForm::class)
            ->set('state', ['name' => 'Test Name', 'email' => 'test@example.com', 'contact_number' => '0918 765 4321'])
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertEquals('Test Name', $user->fresh()->name);
        $this->assertEquals('test@example.com', $user->fresh()->email);
        $this->assertEquals('09187654321', $user->fresh()->contact_number);
    }

    public function test_profile_can_be_saved_without_changing_the_email(): void
    {
        $this->actingAs($user = User::factory()->create());

        Livewire::test(UpdateProfileInformationForm::class)
            ->set('state', ['name' => 'New Name', 'email' => $user->email, 'contact_number' => '+639171234567'])
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertEquals('New Name', $user->fresh()->name);
        $this->assertEquals('+639171234567', $user->fresh()->contact_number);
    }

    public function test_customers_need_a_valid_contact_number(): void
    {
        $this->actingAs($user = User::factory()->customer()->create());

        Livewire::test(UpdateProfileInformationForm::class)
            ->set('state', ['name' => $user->name, 'email' => $user->email, 'contact_number' => '12345'])
            ->call('updateProfileInformation')
            ->assertHasErrors(['contact_number']);

        Livewire::test(UpdateProfileInformationForm::class)
            ->set('state', ['name' => $user->name, 'email' => $user->email, 'contact_number' => ''])
            ->call('updateProfileInformation')
            ->assertHasErrors(['contact_number']);
    }

    public function test_staff_may_leave_contact_number_blank(): void
    {
        $this->actingAs($user = User::factory()->employee()->create());

        Livewire::test(UpdateProfileInformationForm::class)
            ->set('state', ['name' => $user->name, 'email' => $user->email, 'contact_number' => ''])
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertNull($user->fresh()->contact_number);
    }
}
