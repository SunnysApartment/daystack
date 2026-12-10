<?php

use App\Actions\StoreEntryImage;
use App\Enums\PostStatus;
use App\Enums\Visibility;
use App\Livewire\EntryEditor;
use App\Models\Attachment;
use App\Models\Post;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
});

test('a member publishes an entry with only body text', function () {
    $ada = User::factory()->create(['username' => 'ada']);

    Livewire::actingAs($ada)->test(EntryEditor::class)
        ->set('body_md', 'Just a few words about today.')
        ->call('save', 'publish')
        ->assertHasNoErrors()
        ->assertDispatched('sound', name: 'publish')
        ->assertRedirect(route('post.show', ['ada', Post::firstOrFail()->slug]));

    $post = Post::firstOrFail();
    expect($post->title)->toBeNull()->and($post->visibility)->toBe(Visibility::Private)
        ->and($post->status)->toBe(PostStatus::Published)->and($post->published_at)->not->toBeNull()
        ->and($post->author_id)->toBe($ada->id)->and($post->slug)->toStartWith('entry-')
        ->and($post->displayTitle())->toBe($post->published_at->format('l, F j, Y'));
});

test('the visibility select starts at the member default', function () {
    $ada = User::factory()->create(['default_visibility' => Visibility::Friends]);
    Livewire::actingAs($ada)->test(EntryEditor::class)->assertSet('visibility', 'friends')
        ->set('body_md', 'x')->call('save', 'publish');
    expect(Post::firstOrFail()->visibility)->toBe(Visibility::Friends);
});

test('the text area comes first and is focused', function () {
    $html = Livewire::actingAs(User::factory()->create())->test(EntryEditor::class)->html();
    expect(strpos($html, '<textarea'))->toBeLessThan(strpos($html, 'name="title"'))
        ->and(strpos($html, '<textarea'))->toBeLessThan(strpos($html, 'list="moods"'))
        ->and($html)->toContain('autofocus');
});

test('mood and music are saved and shown on the entry page', function () {
    $ada = User::factory()->create(['username' => 'ada']);

    Livewire::actingAs($ada)->test(EntryEditor::class)
        ->set('body_md', 'A calm evening.')->set('mood', '😌 content')->set('music', 'Clair de Lune')
        ->call('save', 'publish')->assertHasNoErrors();

    $post = Post::firstOrFail();
    expect([$post->mood, $post->music])->toBe(['😌 content', 'Clair de Lune']);
    $this->actingAs($ada)->get(route('post.show', ['ada', $post->slug]))->assertOk()
        ->assertSee('Current mood:')->assertSee('😌 content')
        ->assertSee('Current music:')->assertSee('Clair de Lune')
        ->assertSee(route('write.edit', $post), false);
});

test('only the writer is offered the Edit link', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $post = Post::factory()->for($ada, 'author')->create();
    $url = route('post.show', [$ada->username, $post->slug]);
    $this->actingAs($grace)->get($url)->assertOk()->assertDontSee(route('write.edit', $post), false);
    Auth::forgetGuards();
    $this->get($url)->assertOk()->assertDontSee(route('write.edit', $post), false);
});

test('save draft keeps the entry unpublished and visible only to the writer', function () {
    [$ada, $grace] = User::factory()->count(2)->create();

    $editor = Livewire::actingAs($ada)->test(EntryEditor::class)
        ->set('body_md', 'Not ready yet.')->set('visibility', 'public')
        ->call('save', 'draft')
        ->assertHasNoErrors()->assertNoRedirect()->assertSee('Draft saved')->assertDispatched('sound', name: 'click');

    $post = Post::firstOrFail();
    expect($post->status)->toBe(PostStatus::Draft)->and(Post::listable()->count())->toBe(0);

    // A second save from the same page updates the entry instead of making another.
    $editor->set('body_md', 'Still not ready.')->call('save', 'draft');
    expect(Post::count())->toBe(1)->and($post->fresh()->body_md)->toBe('Still not ready.');

    $url = route('post.show', [$ada->username, $post->slug]);
    $this->actingAs($ada)->get($url)->assertOk();
    $this->actingAs($grace)->get($url)->assertNotFound();
    Auth::forgetGuards();
    $this->flushSession()->get($url)->assertNotFound();
});

test('post later schedules in the writer time zone', function () {
    $ada = User::factory()->create(['username' => 'ada', 'timezone' => 'Asia/Riyadh']);

    Livewire::actingAs($ada)->test(EntryEditor::class)
        ->set('body_md', 'See you in the future.')->set('publishAt', '2030-01-01T09:00')
        ->call('save', 'publish')->assertHasNoErrors();

    $post = Post::firstOrFail();
    expect($post->published_at->utc()->format('Y-m-d H:i:s'))->toBe('2030-01-01 06:00:00')
        ->and($post->status)->toBe(PostStatus::Published)
        ->and(Post::live()->count())->toBe(0);

    // Opening it again shows the time as the writer typed it.
    Livewire::actingAs($ada)->test(EntryEditor::class, ['postId' => $post->id])->assertSet('publishAt', '2030-01-01T09:00');
});

test('post later needs a time that has not passed in the writer time zone', function () {
    $this->travelTo(Carbon::parse('2026-12-10 05:00', 'UTC')); // 07:00 in Cairo
    $ada = User::factory()->create(['timezone' => 'Africa/Cairo']);
    $editor = Livewire::actingAs($ada)->test(EntryEditor::class)->set('body_md', 'x');

    $editor->set('publishAt', '2026-12-10T06:30')->call('save', 'publish')->assertHasErrors(['publishAt']); // already past in Cairo
    expect(Post::count())->toBe(0);
    $editor->set('publishAt', '2026-12-10T09:00')->call('save', 'publish')->assertHasNoErrors();
    expect(Post::firstOrFail()->published_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-10 07:00');
});

test('editing another member\'s entry is not found', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $theirs = Post::factory()->for($grace, 'author')->create(['title' => 'Grace only', 'body_md' => 'Grace words']);
    $mine = Post::factory()->for($ada, 'author')->create();

    $this->actingAs($ada)->get('/write/'.$theirs->id)->assertNotFound();
    $this->actingAs($ada)->get('/write/999999')->assertNotFound();
    $this->actingAs($ada)->get('/write/'.$mine->id)->assertOk()->assertSeeLivewire(EntryEditor::class)->assertSee('Edit entry');
    expect($theirs->fresh()->only('title', 'body_md'))->toBe(['title' => 'Grace only', 'body_md' => 'Grace words']);
});

test('a changed postId on the editor is refused', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $adaEntry = Post::factory()->for($ada, 'author')->create(['body_md' => 'Ada words']);
    $graceEntry = Post::factory()->for($grace, 'author')->create(['body_md' => 'Grace words']);

    Livewire::actingAs($grace)->test(EntryEditor::class, ['postId' => $adaEntry->id])->assertForbidden();

    $editor = Livewire::actingAs($grace)->test(EntryEditor::class, ['postId' => $graceEntry->id]);
    $other = Livewire::actingAs($grace)->test(EntryEditor::class, ['postId' => $graceEntry->id]);
    expect(fn () => $editor->set('postId', $adaEntry->id))->toThrow(CannotUpdateLockedPropertyException::class);

    // An entry handed away after the page loaded is refused on save and on delete, never overwritten.
    $graceEntry->forceFill(['author_id' => $ada->id])->save();
    $editor->set('body_md', 'Overwritten')->call('save', 'publish')->assertForbidden();
    $other->call('delete')->assertForbidden();
    expect($adaEntry->fresh()->body_md)->toBe('Ada words')->and($graceEntry->fresh()->body_md)->toBe('Grace words')
        ->and(Post::count())->toBe(2);
});

test('a visitor cannot use the editor and an unknown save mode is refused', function () {
    Auth::forgetGuards();
    Livewire::test(EntryEditor::class)->assertForbidden();

    $editor = Livewire::actingAs(User::factory()->create())->test(EntryEditor::class)->set('body_md', 'x');
    $editor->call('save', 'banana')->assertStatus(422);
    expect(Post::count())->toBe(0);
});

test('a blocked or unverified member cannot write', function () {
    $ada = User::factory()->create();
    config(['daystack.require_verified_email' => true]);
    $ada->forceFill(['email_verified_at' => null])->save();
    Livewire::actingAs($ada)->test(EntryEditor::class)->assertForbidden();

    $ada->forceFill(['email_verified_at' => now(), 'blocked_at' => now()])->save();
    Livewire::actingAs($ada)->test(EntryEditor::class)->assertForbidden();
    expect(Post::count())->toBe(0);
});

test('body is required and the limits hold', function () {
    $editor = Livewire::actingAs(User::factory()->create())->test(EntryEditor::class);
    $editor->call('save', 'publish')->assertHasErrors(['body_md' => 'required']);
    $editor->set('body_md', 'ok')->set('title', str_repeat('t', 201))->set('mood', str_repeat('m', 41))
        ->set('music', str_repeat('u', 121))->set('visibility', 'everyone')->call('save', 'publish')
        ->assertHasErrors(['title', 'mood', 'music', 'visibility']);
    expect(Post::count())->toBe(0);
});

test('editing a published entry records a revision', function () {
    $ada = User::factory()->create();
    $post = Post::factory()->for($ada, 'author')->create(['title' => 'Old title', 'body_md' => 'old text']);

    Livewire::actingAs($ada)->test(EntryEditor::class, ['postId' => $post->id])
        ->assertSet('title', 'Old title')->assertSet('body_md', 'old text')
        ->set('title', 'New title')->set('body_md', 'new text')->call('save', 'publish')
        ->assertHasNoErrors()->assertRedirect();

    $post->refresh();
    expect($post->title)->toBe('New title')->and($post->status)->toBe(PostStatus::Published)
        ->and($post->revisions()->count())->toBe(1)
        ->and($post->revisions()->first()->title)->toBe('Old title')->and($post->revisions()->first()->body_md)->toBe('old text')
        ->and($post->edited_at)->not->toBeNull();
});

test('a blank title is stored as null and a revision of an untitled entry works', function () {
    $ada = User::factory()->create();
    $post = Post::factory()->for($ada, 'author')->create(['title' => null, 'body_md' => 'first']);

    Livewire::actingAs($ada)->test(EntryEditor::class, ['postId' => $post->id])
        ->set('title', '   ')->set('body_md', 'second')->call('save', 'publish')->assertHasNoErrors();

    expect($post->fresh()->title)->toBeNull()->and($post->revisions()->first()->title)->toBeNull();
});

test('saving without changes does not republish or move the entry', function () {
    $ada = User::factory()->create();
    $post = Post::factory()->for($ada, 'author')->create(['published_at' => now()->subWeek()]);
    $at = $post->published_at->format('Y-m-d H:i:s');

    Livewire::actingAs($ada)->test(EntryEditor::class, ['postId' => $post->id])->call('save', 'publish')->assertHasNoErrors();
    expect($post->fresh()->published_at->format('Y-m-d H:i:s'))->toBe($at)->and($post->revisions()->count())->toBe(0);
});

test('unpublishing an entry makes it a draft again', function () {
    $ada = User::factory()->create();
    $post = Post::factory()->for($ada, 'author')->create();
    Livewire::actingAs($ada)->test(EntryEditor::class, ['postId' => $post->id])->call('save', 'draft')->assertNoRedirect();
    expect($post->fresh()->status)->toBe(PostStatus::Draft)->and(Post::listable()->count())->toBe(0);
});

test('moving a live entry to drafts and posting it again keeps its date', function () {
    $ada = User::factory()->create();
    $post = Post::factory()->for($ada, 'author')->create(['published_at' => now()->subWeek()]);
    $at = $post->published_at->format('Y-m-d H:i:s');

    $editor = Livewire::actingAs($ada)->test(EntryEditor::class, ['postId' => $post->id])
        ->assertSee('Move to drafts')->assertDontSee('Save draft')
        ->call('save', 'draft')->assertHasNoErrors()->assertDispatched('entry-saved');
    expect($post->fresh()->status)->toBe(PostStatus::Draft);
    $editor->assertSee('Save draft')->assertDontSee('Move to drafts');

    $this->travel(1)->days();
    $editor->call('save', 'publish')->assertHasNoErrors();
    expect($post->fresh()->status)->toBe(PostStatus::Published)
        ->and($post->fresh()->published_at->format('Y-m-d H:i:s'))->toBe($at);

    // A draft that was never live gets today's date when it is first posted.
    $draft = Post::factory()->for($ada, 'author')->create(['status' => PostStatus::Draft, 'published_at' => null]);
    Livewire::actingAs($ada)->test(EntryEditor::class, ['postId' => $draft->id])->assertSee('Save draft')->call('save', 'publish');
    expect($draft->fresh()->published_at->isSameMinute(now()))->toBeTrue();
});

test('the Drafts box gives a date only for an entry that is still scheduled', function () {
    $ada = User::factory()->create(['username' => 'ada', 'timezone' => 'UTC']);
    Post::factory()->for($ada, 'author')->create(['title' => 'Was live once', 'status' => PostStatus::Draft, 'published_at' => now()->subWeek()]);
    Post::factory()->for($ada, 'author')->create(['title' => 'Coming soon', 'published_at' => now()->addDays(3)]);

    $this->actingAs($ada)->get('/u/ada')->assertOk()->assertSeeInOrder(['Drafts', 'Coming soon'])
        ->assertSee('posts '.now()->addDays(3)->format('M j'))->assertDontSee('posts '.now()->subWeek()->format('M j'));
});

test('the writer deletes an entry and nobody else can', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $post = Post::factory()->for($ada, 'author')->create();

    Livewire::actingAs($grace)->test(EntryEditor::class, ['postId' => $post->id])->assertForbidden();
    expect(Post::count())->toBe(1);

    Livewire::actingAs($ada)->test(EntryEditor::class, ['postId' => $post->id])->call('delete')
        ->assertRedirect(route('profile', $ada->username));
    expect(Post::count())->toBe(0);
});

test('an uploaded picture is stored in the writer folder and added to the body', function () {
    $ada = User::factory()->create();
    $editor = Livewire::actingAs($ada)->test(EntryEditor::class)
        ->set('body_md', 'Look at this.')->set('picture', UploadedFile::fake()->image('a.png'))->assertHasNoErrors();

    $row = Attachment::firstOrFail();
    expect($row->owner_id)->toBe($ada->id)->and($row->path)->toStartWith('media/'.$ada->id.'/')->and($row->mime_type)->toBe('image/png')
        ->and($row->post_id)->toBeNull();
    Storage::disk('local')->assertExists($row->path);
    $editor->assertSet('body_md', "Look at this.\n\n![](/media/{$row->id})");

    $unused = Attachment::factory()->create(['owner_id' => $ada->id, 'post_id' => null, 'path' => 'media/'.$ada->id.'/unused.png']);

    $editor->call('save', 'publish');
    expect($row->fresh()->post_id)->toBe(Post::firstOrFail()->id)->and($unused->fresh()->post_id)->toBeNull();
});

test('pictures that are not images or are too big are refused', function () {
    $editor = Livewire::actingAs(User::factory()->create())->test(EntryEditor::class);
    foreach ([UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
        UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
        UploadedFile::fake()->image('big.png')->size(6 * 1024)] as $bad) {
        $editor->set('picture', $bad)->assertHasErrors(['picture']);
    }
    expect(Attachment::count())->toBe(0)->and(Storage::disk('local')->allFiles('media'))->toBe([]);
});

test('picture upload limits still apply', function () {
    $ada = User::factory()->create();
    $editor = Livewire::actingAs($ada)->test(EntryEditor::class);
    foreach (range(1, 20) as $i) {
        $editor->set('picture', UploadedFile::fake()->image("p$i.png"))->assertHasNoErrors();
    }
    $editor->set('picture', UploadedFile::fake()->image('21.png'))->assertHasErrors(['picture']);
    expect(Attachment::count())->toBe(20)->and(count(Storage::disk('local')->allFiles('media/'.$ada->id)))->toBe(20);

    // Old unlinked uploads are pruned; linked ones stay.
    $old = Attachment::orderBy('id')->first();
    $old->forceFill(['created_at' => now()->subDays(2)])->save();
    $linkedOld = Attachment::orderBy('id')->skip(1)->first();
    $linkedOld->forceFill(['created_at' => now()->subDays(2), 'post_id' => Post::factory()->for($ada, 'author')->create()->id])->save();
    $this->artisan('daystack:prune-attachments')->assertSuccessful();
    expect(Attachment::whereKey($old->id)->exists())->toBeFalse()->and(Attachment::whereKey($linkedOld->id)->exists())->toBeTrue()
        ->and(Attachment::count())->toBe(19);
    Storage::disk('local')->assertMissing($old->path);
    Storage::disk('local')->assertExists($linkedOld->path);
});

test('picture uploads are limited to 30 an hour', function () {
    $ada = User::factory()->create();
    RateLimiter::increment('post-upload:'.$ada->id, 3600, 30);
    Livewire::actingAs($ada)->test(EntryEditor::class)->set('picture', UploadedFile::fake()->image('a.png'))->assertHasErrors(['picture']);
    expect(Attachment::count())->toBe(0);
});

test('visitors are sent to sign in', function () {
    $this->get('/write')->assertRedirect(route('filament.member.auth.login'));
    $this->get('/write/1')->assertRedirect(route('filament.member.auth.login'));
});

test('the write page shows the editor to a member', function () {
    $this->actingAs(User::factory()->create())->get('/write')->assertOk()->assertSee('Post to journal')->assertSee('Save draft')
        ->assertSee('Post later')->assertSee('🔒 Private', false);
});

test('the image store itself refuses non-images, disguised HTML, SVG and big files', function () {
    Storage::fake(FileUploadConfiguration::disk());
    $ada = User::factory()->create();
    // Built without metadata, so the mime type is sniffed from the content, not taken from the name.
    $temp = function (UploadedFile $file) {
        $name = $file->hashName();
        Storage::disk(FileUploadConfiguration::disk())->putFileAs(FileUploadConfiguration::path(), $file, $name);

        return new TemporaryUploadedFile($name, FileUploadConfiguration::disk());
    };
    $img = UploadedFile::fake()->image('a.png');
    $png = file_get_contents($img->getPathname());

    foreach ([UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
        UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
        UploadedFile::fake()->createWithContent('fake.png', '<script>alert(1)</script>'),
        UploadedFile::fake()->createWithContent('big.png', $png.str_repeat(' ', 6 * 1024 * 1024))] as $bad) {
        expect(fn () => app(StoreEntryImage::class)->store($temp($bad), $ada))->toThrow(ValidationException::class);
    }
    expect(Attachment::count())->toBe(0)->and(Storage::disk('local')->allFiles('media'))->toBe([]);

    $row = app(StoreEntryImage::class)->store($temp(UploadedFile::fake()->image('ok.png')), $ada);
    expect($row->path)->toStartWith('media/'.$ada->id.'/');
    Storage::disk('local')->assertExists($row->path);
    Storage::fake('public');
    expect(Storage::disk('public')->allFiles())->toBe([]); // never on the public disk
});

test('the writer gets an Edit link in lists too, even if the database returns ids as text', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $post = Post::factory()->for($ada, 'author')->create(['visibility' => Visibility::Public]);
    $post->setRawAttributes(['author_id' => (string) $ada->id] + $post->getAttributes());
    expect($post->author_id)->toBe($ada->id); // what PostgreSQL drivers may hand back still compares equal

    $this->actingAs($ada)->get(route('profile', $ada->username))->assertOk()->assertSee(route('write.edit', $post), false);
    $this->actingAs($grace)->get(route('profile', $ada->username))->assertOk()->assertDontSee(route('write.edit', $post), false);
});
