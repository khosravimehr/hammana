<?php

namespace Tests\Feature\Admin;

use App\Modules\Accounts\Http\Middleware\RequireRecentPassword;
use App\Modules\Accounts\Services\StaffRoleService;
use App\Modules\Admin\Livewire\SettingsEditor;
use App\Modules\Admin\Livewire\UserIndex;
use App\Modules\Admin\Livewire\UserShow;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class AdminAuthorizationTest extends TestCase
{
    public function test_members_cannot_enter_the_admin_panel(): void
    {
        $member = $this->member();

        foreach (['/admin', '/admin/users', '/admin/roles', '/admin/settings', '/admin/audit', '/admin/users/'.$member->id] as $url) {
            $this->actingAs($member)->get($url)->assertForbidden();
        }
    }

    public function test_route_access_matrix_by_role(): void
    {
        $member = $this->member();
        $matrix = [
            // url => [support_operator, moderator, administrator, super_admin]
            '/admin' => [200, 200, 200, 200],
            '/admin/users' => [200, 200, 200, 200],
            '/admin/users/'.$member->id => [200, 200, 200, 200],
            '/admin/roles' => [403, 403, 200, 200],
            '/admin/settings' => [403, 403, 200, 200],
            '/admin/audit' => [403, 403, 200, 200],
        ];
        $roles = ['support_operator', 'moderator', 'administrator', 'super_admin'];

        foreach ($roles as $i => $role) {
            $staff = $this->staff($role);
            foreach ($matrix as $url => $expected) {
                $this->actingAs($staff)->get($url)->assertStatus($expected[$i]);
            }
        }
    }

    public function test_admin_dashboard_shows_real_counts(): void
    {
        $this->member();
        $this->member();
        $this->member(['status' => 'suspended']);

        $this->actingAs($this->staff('administrator'))->get('/admin')
            ->assertOk()
            ->assertSeeInOrder(['کل اعضا', '۳'])
            ->assertSeeInOrder(['کل اعضا', '۳', 'فعال: ۲', 'تعلیق: ۱']);
    }

    public function test_user_search_by_mobile_name_and_filters(): void
    {
        $maryam = $this->member(['mobile' => '09121234567', 'first_name' => 'مریم']);
        $ali = $this->member(['first_name' => 'علی']);
        $suspended = $this->member(['first_name' => 'بهار', 'status' => 'suspended']);
        $admin = $this->staff('administrator');

        Livewire::actingAs($admin)->test(UserIndex::class)
            ->set('search', '۰۹۱۲۱۲۳۴۵۶۷')
            ->assertSee(mask_mobile($maryam->mobile))->assertDontSee(mask_mobile($ali->mobile));

        Livewire::actingAs($admin)->test(UserIndex::class)
            ->set('search', 'علی')
            ->assertSee(mask_mobile($ali->mobile))->assertDontSee(mask_mobile($maryam->mobile));

        Livewire::actingAs($admin)->test(UserIndex::class)
            ->set('status', 'suspended')
            ->assertSee(mask_mobile($suspended->mobile))->assertDontSee(mask_mobile($ali->mobile));

        Livewire::actingAs($admin)->test(UserIndex::class)
            ->set('role', 'administrator')
            ->assertSee(mask_mobile($admin->mobile))->assertDontSee(mask_mobile($ali->mobile));
    }

    public function test_full_mobile_is_never_shown_in_admin_lists(): void
    {
        $this->member(['mobile' => '09121234567']);

        Livewire::actingAs($this->staff('support_operator'))->test(UserIndex::class)
            ->assertDontSee('09121234567')
            ->assertSee('۰۹۱۲***۴۵۶۷');
    }

    public function test_only_super_admin_assigns_staff_roles(): void
    {
        $super = $this->staff('super_admin');
        $admin = $this->staff('administrator');
        $target = $this->member();

        // Without a recently re-entered password, role changes go through the confirm page.
        Livewire::actingAs($super)->test(UserShow::class, ['user' => $target])
            ->set('staffRoles', ['support_operator'])->call('saveRoles')->assertRedirect(route('password.confirm'));
        $this->assertFalse($target->fresh()->hasRole('support_operator'));

        session()->put(RequireRecentPassword::SESSION_KEY, time());
        Livewire::actingAs($super)->test(UserShow::class, ['user' => $target])
            ->set('staffRoles', ['support_operator'])
            ->call('saveRoles')
            ->assertSet('noticeTone', 'success');

        $this->assertTrue($target->fresh()->hasRole('support_operator'));
        $this->assertTrue($target->fresh()->hasRole('member'), 'Non-staff roles are untouched.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'roles.updated', 'subject_id' => $target->id, 'actor_id' => $super->id]);

        $this->expectException(AuthorizationException::class);
        app(StaffRoleService::class)->syncStaffRoles($target, ['administrator'], $admin);
    }

    public function test_role_assignment_guards(): void
    {
        $super = $this->staff('super_admin');
        $service = app(StaffRoleService::class);

        try {
            $service->syncStaffRoles($this->member(), ['member', 'counselor'], $super);
            $this->fail('Non-staff roles must be refused.');
        } catch (InvalidArgumentException) {
        }

        try {
            $service->syncStaffRoles($super, [], $super);
            $this->fail('Removing your own super admin role must be refused.');
        } catch (InvalidArgumentException) {
        }

        $this->assertTrue($super->fresh()->hasRole('super_admin'));
    }

    public function test_settings_are_validated_saved_and_audited(): void
    {
        $admin = $this->staff('administrator');

        Livewire::actingAs($admin)->test(SettingsEditor::class)
            ->set('values.otp__max_attempts', 99)
            ->call('save')
            ->assertHasErrors(['values.otp__max_attempts']);
        $this->assertSame(5, setting('otp.max_attempts'));

        Livewire::actingAs($admin)->test(SettingsEditor::class)
            ->set('values.otp__max_attempts', 7)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('تنظیمات ذخیره شد');

        $this->assertSame(7, setting('otp.max_attempts'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated', 'actor_id' => $admin->id]);
    }

    public function test_settings_updates_are_refused_without_permission_even_via_livewire(): void
    {
        Livewire::actingAs($this->staff('support_operator'))
            ->test(SettingsEditor::class)
            ->assertForbidden();
    }
}
