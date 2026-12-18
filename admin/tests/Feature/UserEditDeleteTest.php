<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** User roles: a phone number, edit every field of an account, delete accounts (Owner rules kept) */
class UserEditDeleteTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = ['first_name' => 'Yankel', 'last_name' => 'Eidel', 'organization' => 'TH HQ', 'organization_role' => 'Resources'];

    public function test_create_account_saves_the_phone(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        $this->actingAs($admin)->post(route('admin.roles.store'), self::FORM + [
            'email' => 'yt@example.org', 'phone' => '+19175550100', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass', 'role' => 'hq_admin',
        ])->assertRedirect(route('admin.roles'));
        $this->assertSame('+19175550100', User::where('email', 'yt@example.org')->value('phone'));
        $this->actingAs($admin)->get(route('admin.roles'))->assertOk()->assertSee('<th>Phone</th>', false)->assertSee('+19175550100');

        $base = self::FORM + ['password' => 'secret-pass', 'password_confirmation' => 'secret-pass', 'role' => 'hq_staff'];
        $this->actingAs($admin)->post(route('admin.roles.store'), $base + ['email' => 'nophone@example.org'])->assertRedirect(route('admin.roles'));
        $this->assertNull(User::where('email', 'nophone@example.org')->value('phone'));
        $this->actingAs($admin)->post(route('admin.roles.store'), $base + ['email' => 'long@example.org', 'phone' => str_repeat('1', 33)])->assertSessionHasErrors('phone');
    }

    public function test_an_hq_admin_can_edit_every_field(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        $user = User::factory()->create(['role' => 'hq_admin', 'email' => 'old@example.org', 'organization_role' => 'Admin', 'password' => 'first-pass']);
        $this->actingAs($admin)->get(route('admin.roles'))->assertOk()
            ->assertSee('action="'.route('admin.roles.details', $user).'"', false)->assertSee("confirm('Delete old@example.org?", false);

        $this->actingAs($admin)->put(route('admin.roles.details', $user), self::FORM + ['email' => 'New@Example.org', 'phone' => ' +19174235134 ', 'role' => 'hq_staff', 'password' => '', 'password_confirmation' => ''])
            ->assertRedirect(route('admin.roles'));
        $u = $user->fresh();
        $this->assertSame(['Yankel', 'Eidel', 'Yankel Eidel', 'TH HQ', 'Resources', 'new@example.org', '+19174235134', 'hq_staff'],
            [$u->first_name, $u->last_name, $u->name, $u->organization, $u->organization_role, $u->email, $u->phone, $u->role]);
        $this->assertTrue($u->role_locked);
        $this->assertTrue(Hash::check('first-pass', $u->password), 'blank password keeps the old one');

        $this->actingAs($admin)->put(route('admin.roles.details', $user), self::FORM + ['email' => 'new@example.org', 'password' => 'second-pass', 'password_confirmation' => 'second-pass'])->assertRedirect(route('admin.roles'));
        $this->assertTrue(Hash::check('second-pass', $user->fresh()->password));
        $this->assertSame('hq_staff', $user->fresh()->role, 'no role sent: role unchanged');
        $this->assertNull($user->fresh()->phone);

        $this->actingAs($admin)->put(route('admin.roles.details', $user), self::FORM + ['email' => $admin->email])->assertSessionHasErrors('email');
        $this->actingAs($admin)->put(route('admin.roles.details', $user), self::FORM + ['email' => 'new@example.org', 'password' => 'short'])->assertSessionHasErrors('password');
        $this->actingAs($admin)->put(route('admin.roles.details', $user), ['email' => 'new@example.org'])->assertSessionHasErrors(['first_name', 'organization']);
    }

    public function test_you_cannot_change_your_own_role_but_can_edit_your_details(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin', 'email' => 'me@example.org']);
        User::factory()->create(['role' => 'hq_admin']);
        $this->actingAs($admin)->put(route('admin.roles.details', $admin), self::FORM + ['email' => 'me@example.org', 'role' => 'hq_staff'])->assertSessionHasErrors('role');
        $this->assertSame('hq_admin', $admin->fresh()->role);
        $this->actingAs($admin)->put(route('admin.roles.details', $admin), self::FORM + ['email' => 'me@example.org', 'phone' => '123'])->assertRedirect(route('admin.roles'));
        $this->assertSame('123', $admin->fresh()->phone);
    }

    public function test_delete_a_user(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        $user = User::factory()->create(['role' => 'hq_staff', 'email' => 'gone@example.org']);
        $this->actingAs($admin)->get(route('admin.roles'))->assertOk()->assertSee("confirm('Delete gone@example.org? This cannot be undone.')", false);
        $this->actingAs($admin)->delete(route('admin.roles.destroy', $user))->assertRedirect(route('admin.roles'));
        $this->assertNull(User::find($user->id));

        $this->actingAs($admin)->from(route('admin.roles'))->delete(route('admin.roles.destroy', $admin))->assertSessionHasErrors('role');
        $this->assertNotNull($admin->fresh());
    }

    public function test_an_hq_admin_can_delete_another_hq_admin(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        $other = User::factory()->create(['role' => 'hq_admin']);
        $this->actingAs($admin)->delete(route('admin.roles.destroy', $other))->assertRedirect(route('admin.roles'));
        $this->assertNull(User::find($other->id));
    }

    public function test_hq_staff_cannot_edit_or_delete(): void
    {
        $user = User::factory()->create(['role' => 'teacher']);
        $staff = User::factory()->create(['role' => 'hq_staff']);
        $this->actingAs($staff)->put(route('admin.roles.details', $user), self::FORM + ['email' => 'x@example.org'])->assertForbidden();
        $this->actingAs($staff)->delete(route('admin.roles.destroy', $user))->assertForbidden();
        $this->assertNotNull($user->fresh());
    }

    public function test_owner_rules_stay(): void
    {
        config(['admin.owners' => ['sholem@maor.org']]);
        $primary = User::factory()->create(['email' => 'sholem@maor.org', 'role' => 'hq_admin', 'is_owner' => true]);
        $plain = User::factory()->create(['role' => 'hq_admin', 'email' => 'plain@example.org']);
        $added = User::factory()->create(['role' => 'hq_admin', 'email' => 'added@example.org']);
        $this->actingAs($primary)->post(route('admin.roles.owner', $added), ['owner' => '1'])->assertRedirect();

        // a plain HQ admin can't edit or delete an Owner, and sees no buttons for them
        $html = (string) $this->actingAs($plain)->get(route('admin.roles'))->getContent();
        foreach ([$primary, $added->fresh()] as $o) {
            $this->assertStringNotContainsString('id="edit-'.$o->id.'"', $html);
            $this->assertStringNotContainsString("confirm('Delete {$o->email}?", $html);
        }
        $this->actingAs($plain)->from(route('admin.roles'))->put(route('admin.roles.details', $primary), self::FORM + ['email' => 'mine@example.org', 'password' => 'taken-over', 'password_confirmation' => 'taken-over'])->assertSessionHasErrors('role');
        $this->actingAs($plain)->from(route('admin.roles'))->delete(route('admin.roles.destroy', $added))->assertSessionHasErrors('role');

        // an added Owner can't edit or delete the primary Owner
        $this->actingAs($added)->from(route('admin.roles'))->put(route('admin.roles.details', $primary), self::FORM + ['email' => 'sholem@maor.org', 'password' => 'taken-over', 'password_confirmation' => 'taken-over'])->assertSessionHasErrors('role');
        $this->actingAs($added)->from(route('admin.roles'))->delete(route('admin.roles.destroy', $primary))->assertSessionHasErrors('role');
        $this->assertFalse(Hash::check('taken-over', $primary->fresh()->password));
        $this->assertSame('sholem@maor.org', $primary->fresh()->email);

        // the primary Owner can't change their server-settings email, or give it to someone else
        $this->actingAs($primary)->from(route('admin.roles'))->put(route('admin.roles.details', $primary), self::FORM + ['email' => 'other@example.org'])->assertSessionHasErrors('email');
        $this->actingAs($primary)->from(route('admin.roles'))->delete(route('admin.roles.destroy', $primary))->assertSessionHasErrors('role');

        // the primary Owner can edit and delete the Owner they made
        $this->actingAs($primary)->put(route('admin.roles.details', $added), self::FORM + ['email' => 'added@example.org', 'phone' => '555'])->assertRedirect(route('admin.roles'));
        $this->assertSame('555', $added->fresh()->phone);
        $this->actingAs($primary)->delete(route('admin.roles.destroy', $added))->assertRedirect(route('admin.roles'));
        $this->assertNull(User::find($added->id));
    }
}
