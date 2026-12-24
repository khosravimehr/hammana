<?php

namespace Tests\Feature\Members;

use App\Models\User;
use App\Modules\Admin\Livewire\PhotoModeration;
use App\Modules\Members\Enums\PhotoStatus;
use App\Modules\Members\Livewire\ProfileEditor;
use App\Modules\Members\Models\ProfilePhoto;
use App\Modules\Members\Services\PhotoService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PhotoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('photos');
    }

    private function upload(User $user, int $w = 600, int $h = 800): ProfilePhoto
    {
        Livewire::actingAs($user)->test(ProfileEditor::class)
            ->set('step', 4)
            ->set('photo', UploadedFile::fake()->image('me.jpg', $w, $h))
            ->call('uploadPhoto')
            ->assertHasNoErrors();

        return ProfilePhoto::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    private function approved(User $user): ProfilePhoto
    {
        $photo = $this->upload($user);
        app(PhotoService::class)->approve($photo, $this->staff('moderator'));

        return $photo->fresh();
    }

    public function test_upload_is_reencoded_privately_and_waits_for_review(): void
    {
        $user = $this->completeMember();
        $photo = $this->upload($user, 2400, 1600);

        $this->assertSame(PhotoStatus::Pending, $photo->status);
        $this->assertSame([1200, 800], [$photo->width, $photo->height]);
        Storage::disk('photos')->assertExists([$photo->path, $photo->thumb_path]);
        $this->assertStringStartsWith("{$user->id}/", $photo->path);
        $this->assertSame('image/jpeg', getimagesizefromstring(Storage::disk('photos')->get($photo->path))['mime']);
        $this->assertSame([360, 360], array_slice(getimagesizefromstring(Storage::disk('photos')->get($photo->thumb_path)), 0, 2));
        $this->assertArrayNotHasKey('path', $photo->toArray());
    }

    public function test_invalid_files_are_rejected(): void
    {
        $component = Livewire::actingAs($this->member())->test(ProfileEditor::class)->set('step', 4);

        $component->set('photo', UploadedFile::fake()->create('fake.jpg', 20, 'image/jpeg'))->call('uploadPhoto')->assertHasErrors('photo');
        $component->set('photo', UploadedFile::fake()->image('small.jpg', 120, 120))->call('uploadPhoto')->assertHasErrors('photo');
        $component->set('photo', UploadedFile::fake()->create('doc.pdf', 20, 'application/pdf'))->call('uploadPhoto')->assertHasErrors('photo');

        $this->assertSame(0, ProfilePhoto::count());
    }

    public function test_choosing_a_valid_file_after_a_too_small_one_clears_the_error_and_shows_the_preview(): void
    {
        $component = Livewire::actingAs($this->completeMember())->test(ProfileEditor::class)->set('step', 4);

        // The size problem is reported as soon as the file is chosen, without pressing send.
        $component->set('photo', UploadedFile::fake()->image('small.jpg', 200, 200))
            ->assertHasErrors(['photo' => 'dimensions'])
            ->assertDontSee('پیش‌نمایش عکس انتخاب‌شده');

        // A correct file replaces it: the old message is gone and the preview appears at once.
        $component->set('photo', UploadedFile::fake()->image('good.jpg', 600, 800))
            ->assertHasNoErrors('photo')
            ->assertDontSee('پیکسل باشد')
            ->assertSee('پیش‌نمایش عکس انتخاب‌شده');

        $component->call('uploadPhoto')->assertHasNoErrors();
        $this->assertSame(1, ProfilePhoto::count());
    }

    public function test_photo_endpoint_follows_privacy_rules(): void
    {
        $owner = $this->completeMember();
        $photo = $this->upload($owner);
        $url = route('photos.show', ['photo' => $photo, 'variant' => 'thumb']);

        $verifiedViewer = $this->completeMember(gender: 'male');
        $this->verifyIdentity($verifiedViewer);
        $unverifiedViewer = $this->completeMember(gender: 'male');

        // Pending: owner and moderators only.
        $this->actingAs($owner)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($verifiedViewer)->get($url)->assertNotFound();
        $this->actingAs($this->staff('moderator'))->get($url)->assertOk();

        app(PhotoService::class)->approve($photo, $this->staff('moderator'));

        $this->actingAs($verifiedViewer)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($unverifiedViewer)->get($url)->assertNotFound();

        $owner->profile->forceFill(['photo_visibility' => 'hidden'])->save();
        $this->actingAs($verifiedViewer)->get($url)->assertNotFound();

        $owner->profile->forceFill(['photo_visibility' => 'after_introduction'])->save();
        $this->actingAs($verifiedViewer)->get($url)->assertNotFound();

        auth()->logout();
        $this->get($url)->assertRedirect('/login');
    }

    public function test_suspended_owner_photo_is_hidden_from_members(): void
    {
        $owner = $this->completeMember();
        $photo = $this->approved($owner);
        $viewer = $this->completeMember(gender: 'male');
        $this->verifyIdentity($viewer);

        $owner->forceFill(['status' => 'suspended'])->save();

        $this->actingAs($viewer)->get($photo->url())->assertNotFound();
    }

    public function test_approving_a_replacement_retires_the_old_photo(): void
    {
        $user = $this->completeMember();
        $old = $this->approved($user);
        $new = $this->upload($user);

        // Until the new one is approved, the old approved photo stays current.
        $this->assertTrue(app(PhotoService::class)->current($user)->is($old));

        Livewire::actingAs($this->staff('moderator'))->test(PhotoModeration::class)
            ->call('approve', $new->uuid)
            ->assertSet('noticeTone', 'success');

        $this->assertSame(PhotoStatus::Replaced, $old->fresh()->status);
        Storage::disk('photos')->assertMissing($old->path);
        $this->assertSame(PhotoStatus::Approved, $new->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'photo.approved', 'subject_id' => $user->id]);
    }

    public function test_rejection_deletes_the_file_and_tells_the_member_why(): void
    {
        $user = $this->completeMember();
        $photo = $this->upload($user);

        Livewire::actingAs($this->staff('moderator'))->test(PhotoModeration::class)
            ->call('openReject', $photo->uuid)
            ->set('reason', '')
            ->call('reject')
            ->assertHasErrors('reason')
            ->set('reason', 'چهره در عکس به‌وضوح دیده نمی‌شود.')
            ->call('reject')
            ->assertHasNoErrors();

        $photo->refresh();
        $this->assertSame(PhotoStatus::Rejected, $photo->status);
        $this->assertNull($photo->path);
        $this->assertSame([], Storage::disk('photos')->allFiles());
        $this->assertStringContainsString('دیده نمی‌شود', $user->notifications()->first()->data['message']);

        Livewire::actingAs($user)->test(ProfileEditor::class)->set('step', 4)->assertSee('عکس قبلی تأیید نشد');
    }

    public function test_a_new_upload_supersedes_a_pending_one(): void
    {
        $user = $this->completeMember();
        $first = $this->upload($user);
        $this->upload($user);

        $this->assertSame(PhotoStatus::Removed, $first->fresh()->status);
        Storage::disk('photos')->assertMissing($first->path);
        $this->assertSame(1, ProfilePhoto::where(['user_id' => $user->id, 'status' => 'pending'])->count());
    }

    public function test_member_can_remove_their_photo(): void
    {
        $user = $this->completeMember();
        $this->approved($user);

        Livewire::actingAs($user)->test(ProfileEditor::class)->set('step', 4)->call('removePhoto');

        $this->assertNull(app(PhotoService::class)->current($user));
        $this->assertSame([], Storage::disk('photos')->allFiles());
    }

    public function test_moderation_requires_permission(): void
    {
        $photo = $this->upload($this->completeMember());

        $this->actingAs($this->staff('support_operator'))->get('/admin/photos')->assertForbidden();
        $this->actingAs($this->member())->get('/admin/photos')->assertForbidden();
        $this->actingAs($this->staff('moderator'))->get('/admin/photos')->assertOk()->assertSee($photo->url('thumb'), false);

        $this->expectException(AuthorizationException::class);
        app(PhotoService::class)->approve($photo, $this->staff('support_operator'));
    }
}
