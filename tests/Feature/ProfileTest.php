<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_deleting_an_account_removes_the_users_uploaded_files(): void
    {
        \Illuminate\Support\Facades\Storage::fake('private');
        \Illuminate\Support\Facades\Storage::fake('public');
        $private = \Illuminate\Support\Facades\Storage::disk('private');
        $public = \Illuminate\Support\Facades\Storage::disk('public');

        $user = User::factory()->create([
            'nid_path' => 'nid_uploads/a.jpg',
            'medical_clearance_document' => 'private/medical_documents/b.pdf',
            'profile_image' => 'profile_images/c.jpg',
        ]);
        $private->put('nid_uploads/a.jpg', 'x');
        $private->put('private/medical_documents/b.pdf', 'x');
        $private->put("smart-cards/passes/pass-{$user->id}.png", 'x');
        $private->put("smart-cards/og-images/og-{$user->id}.png", 'x');
        $public->put('profile_images/c.jpg', 'x');
        $public->put('offline_donation_proofs/old.jpg', 'x'); // uploaded before proofs moved to private
        $private->put('offline_donation_proofs/new.jpg', 'x');
        $private->put('offline_donation_proofs/someone-else.jpg', 'x');

        $district = \App\Models\District::create(['division_id' => \App\Models\Division::create(['name' => 'ঢাকা'])->id, 'name' => 'ঢাকা']);
        \App\Models\OfflineDonationClaim::insert([
            ['donor_id' => $user->id, 'proof_path' => 'offline_donation_proofs/old.jpg', 'recipient_phone' => '01700000000', 'patient_name' => 'P', 'donation_date' => now()->toDateString(), 'ip_hash' => str_repeat('a', 64), 'recipient_phone_normalized' => '01700000000', 'district_id' => $district->id, 'created_at' => now(), 'updated_at' => now()],
            ['donor_id' => $user->id, 'proof_path' => 'offline_donation_proofs/new.jpg', 'recipient_phone' => '01700000000', 'patient_name' => 'P', 'donation_date' => now()->toDateString(), 'ip_hash' => str_repeat('a', 64), 'recipient_phone_normalized' => '01700000000', 'district_id' => $district->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $private->assertMissing([
            'nid_uploads/a.jpg',
            'private/medical_documents/b.pdf',
            'offline_donation_proofs/new.jpg',
            "smart-cards/passes/pass-{$user->id}.png",
            "smart-cards/og-images/og-{$user->id}.png",
        ]);
        $public->assertMissing(['profile_images/c.jpg', 'offline_donation_proofs/old.jpg']);
        $private->assertExists('offline_donation_proofs/someone-else.jpg');
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_org_admin_without_verified_organization_cannot_view_independent_donors_nid(): void
    {
        \Illuminate\Support\Facades\Storage::fake('private');
        \Illuminate\Support\Facades\Storage::disk('private')->put('nid_uploads/secret.jpg', 'nid-bytes');

        $donor = User::factory()->create([
            'role' => 'donor',
            'organization_id' => null,
            'nid_path' => 'nid_uploads/secret.jpg',
        ]);

        $orphanedOrgAdmin = User::factory()->create([
            'role' => 'org_admin',
            'organization_id' => null,
        ]);

        $this->actingAs($orphanedOrgAdmin)
            ->get(route('donor.view_nid', $donor->id))
            ->assertForbidden();
    }
}
