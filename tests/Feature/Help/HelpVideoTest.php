<?php

use App\Enums\HelpVideoAudience;
use App\Models\HelpVideo;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    useJoomlaTestKeys();
    Storage::fake(HelpVideo::DISK);
});

/** Le début d'un vrai MP4 : la boîte `ftyp`, qui suffit à le reconnaître. */
function mp4Bytes(int $length = 96): string
{
    return str_pad("\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom", $length, "\x00");
}

/** Annonce un envoi et rend les adresses de ses morceaux. */
function startUpload(User $admin, int $size, array $overrides = []): array
{
    return test()->actingAs($admin)
        ->postJson(route('admin.help-videos.store'), [
            'title' => 'Déclarer un mois',
            'description' => 'Le tour des assureurs, pas à pas.',
            'audience' => HelpVideoAudience::Pharmacies->value,
            'file_name' => 'Formation kouètché.mp4',
            'file_size' => $size,
            ...$overrides,
        ])
        ->assertCreated()
        ->json();
}

function sendChunk(User $admin, string $url, int $offset, string $bytes)
{
    return test()->actingAs($admin)->call(
        'PUT',
        $url,
        server: ['HTTP_UPLOAD_OFFSET' => (string) $offset, 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/octet-stream'],
        content: $bytes,
    );
}

test('an officine sees the videos for everyone and for officines, never the admin ones', function () {
    $everyone = HelpVideo::factory()->create(['position' => 1]);
    $pharmacies = HelpVideo::factory()->meantFor(HelpVideoAudience::Pharmacies)->create(['position' => 2]);
    HelpVideo::factory()->meantFor(HelpVideoAudience::Network)->create();
    HelpVideo::factory()->uploading()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('help'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('help/Index')
            ->where('videos.0.id', $everyone->id)
            ->where('videos.1.id', $pharmacies->id)
            ->has('videos', 2)
            ->where('videos.0.destroyUrl', null)
            ->where('manage', null));
});

test('the administration sees every published video, and what it needs to manage them', function () {
    HelpVideo::factory()->meantFor(HelpVideoAudience::Network)->create();
    HelpVideo::factory()->meantFor(HelpVideoAudience::Pharmacies)->create();
    HelpVideo::factory()->uploading()->create();

    $this->actingAs(User::factory()->networkAdmin()->create())
        ->get(route('help'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('videos', 2)
            ->has('manage.uploadUrl')
            ->has('manage.audiences', 3));
});

test('a video is streamed, by range, to a session that may see it', function () {
    $video = HelpVideo::factory()->create();
    Storage::disk(HelpVideo::DISK)->put($video->path, mp4Bytes());

    $this->actingAs(User::factory()->create())
        ->get(route('help.videos.stream', $video), ['Range' => 'bytes=0-9'])
        ->assertStatus(206)
        ->assertHeader('Content-Type', 'video/mp4')
        ->assertHeader('Content-Range', 'bytes 0-9/96');
});

test('a video meant for the administration, or not yet published, does not exist for an officine', function (HelpVideo $video) {
    Storage::disk(HelpVideo::DISK)->put($video->path, mp4Bytes());

    $this->actingAs(User::factory()->create())
        ->get(route('help.videos.stream', $video))
        ->assertNotFound();
})->with([
    'admin only' => fn () => HelpVideo::factory()->meantFor(HelpVideoAudience::Network)->create(),
    'still uploading' => fn () => HelpVideo::factory()->uploading()->create(),
]);

test('a video is never served without a session', function () {
    $video = HelpVideo::factory()->create();

    $this->get(route('help.videos.stream', $video))->assertRedirect(route('login'));
});

test('a video arrives chunk by chunk, and is published once whole', function () {
    $admin = User::factory()->networkAdmin()->create();
    $bytes = mp4Bytes(96);
    $upload = startUpload($admin, strlen($bytes));

    expect($upload['chunkBytes'])->toBe(HelpVideo::CHUNK_BYTES);

    sendChunk($admin, $upload['chunkUrl'], 0, substr($bytes, 0, 50))->assertOk()->assertJson(['received' => 50]);
    sendChunk($admin, $upload['chunkUrl'], 50, substr($bytes, 50))->assertOk()->assertJson(['received' => 96]);

    $this->actingAs($admin)->postJson($upload['completeUrl'])->assertOk();

    $video = HelpVideo::query()->sole();

    expect($video->isPublished())->toBeTrue()
        ->and($video->mime_type)->toBe('video/mp4')
        ->and($video->audience)->toBe(HelpVideoAudience::Pharmacies)
        ->and(Storage::disk(HelpVideo::DISK)->get($video->path))->toBe($bytes);
});

test('a chunk sent again after a lost answer is ignored, and a gap is refused with where to resume', function () {
    $admin = User::factory()->networkAdmin()->create();
    $bytes = mp4Bytes(96);
    $upload = startUpload($admin, 96);

    sendChunk($admin, $upload['chunkUrl'], 0, substr($bytes, 0, 50))->assertOk();
    sendChunk($admin, $upload['chunkUrl'], 0, substr($bytes, 0, 50))->assertOk()->assertJson(['received' => 50]);
    sendChunk($admin, $upload['chunkUrl'], 70, substr($bytes, 70))->assertStatus(409)->assertJson(['received' => 50]);

    expect(Storage::disk(HelpVideo::DISK)->size(HelpVideo::query()->sole()->path))->toBe(50);
});

test('a chunk beyond the announced size is refused', function () {
    $admin = User::factory()->networkAdmin()->create();
    $upload = startUpload($admin, 10);

    sendChunk($admin, $upload['chunkUrl'], 0, str_repeat('x', 11))->assertUnprocessable();
});

test('an incomplete upload is not published', function () {
    $admin = User::factory()->networkAdmin()->create();
    $upload = startUpload($admin, 96);

    sendChunk($admin, $upload['chunkUrl'], 0, substr(mp4Bytes(), 0, 50))->assertOk();

    $this->actingAs($admin)->postJson($upload['completeUrl'])->assertStatus(409);

    expect(HelpVideo::query()->sole()->isPublished())->toBeFalse();
});

test('a file that is not a video is refused at the end, and removed', function () {
    $admin = User::factory()->networkAdmin()->create();
    $upload = startUpload($admin, 20);

    sendChunk($admin, $upload['chunkUrl'], 0, 'ceci est du texte...')->assertOk();

    $this->actingAs($admin)->postJson($upload['completeUrl'])->assertUnprocessable();

    expect(HelpVideo::query()->count())->toBe(0)
        ->and(Storage::disk(HelpVideo::DISK)->allFiles('help-videos'))->toBe([]);
});

test('the announcement refuses what cannot be a playable video', function (array $overrides, string $field) {
    $this->actingAs(User::factory()->networkAdmin()->create())
        ->postJson(route('admin.help-videos.store'), [
            'title' => 'Formation',
            'audience' => HelpVideoAudience::Everyone->value,
            'file_name' => 'formation.mp4',
            'file_size' => 1024,
            ...$overrides,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'not mp4 nor webm' => [['file_name' => 'formation.avi'], 'file_name'],
    'too large' => [['file_size' => HelpVideo::MAX_SIZE_BYTES + 1], 'file_size'],
    'no title' => [['title' => ''], 'title'],
    'unknown audience' => [['audience' => 'insurers'], 'audience'],
]);

test('an officine cannot upload or manage videos', function () {
    $video = HelpVideo::factory()->create();
    $officine = User::factory()->create();

    $this->actingAs($officine)->postJson(route('admin.help-videos.store'), [])->assertForbidden();
    $this->actingAs($officine)->delete(route('admin.help-videos.destroy', $video))->assertForbidden();

    expect($video->fresh())->not->toBeNull();
});

test('the administration renames, retargets and reorders the videos', function () {
    $admin = User::factory()->networkAdmin()->create();
    [$first, $second] = HelpVideo::factory()->count(2)->sequence(['position' => 1], ['position' => 2])->create();

    $this->actingAs($admin)
        ->patch(route('admin.help-videos.update', $first), [
            'title' => 'Exporter mes données',
            'description' => null,
            'audience' => HelpVideoAudience::Network->value,
        ])
        ->assertRedirect(route('help'));

    $this->actingAs($admin)
        ->patch(route('admin.help-videos.move', $second), ['direction' => 'up'])
        ->assertRedirect(route('help'));

    expect($first->fresh())
        ->title->toBe('Exporter mes données')
        ->audience->toBe(HelpVideoAudience::Network)
        ->position->toBe(2)
        ->and($second->fresh()->position)->toBe(1);
});

test('removing a video removes its file', function () {
    $video = HelpVideo::factory()->create();
    Storage::disk(HelpVideo::DISK)->put($video->path, mp4Bytes());

    $this->actingAs(User::factory()->networkAdmin()->create())
        ->delete(route('admin.help-videos.destroy', $video))
        ->assertRedirect(route('help'));

    expect(HelpVideo::query()->count())->toBe(0);
    Storage::disk(HelpVideo::DISK)->assertMissing($video->path);
});

test('an upload abandoned for a day is pruned with its file', function () {
    $abandoned = HelpVideo::factory()->uploading()->create(['created_at' => now()->subHours(25)]);
    $recent = HelpVideo::factory()->uploading()->create();
    Storage::disk(HelpVideo::DISK)->put($abandoned->path, 'partiel');

    $this->artisan('model:prune', ['--model' => [HelpVideo::class]])->assertSuccessful();

    expect(HelpVideo::query()->pluck('id')->all())->toBe([$recent->id]);
    Storage::disk(HelpVideo::DISK)->assertMissing($abandoned->path);
});

test('both spaces carry the Aide tab', function (User $user) {
    $this->actingAs($user)
        ->get(route('help'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('console.nav', fn ($nav) => collect($nav)->contains(
                fn (array $item): bool => $item['label'] === 'Aide' && $item['active'],
            )));
})->with([
    'officine' => fn () => User::factory()->create(),
    'administration' => fn () => User::factory()->networkAdmin()->create(),
]);

test('a video file already on the server is imported as a published video', function () {
    $file = tempnam(sys_get_temp_dir(), 'help').'.mp4';
    file_put_contents($file, mp4Bytes());

    $this->artisan('help-videos:import', [
        'path' => $file,
        '--title' => 'Formation kouètché',
        '--audience' => 'everyone',
    ])->assertSuccessful();

    // Rejouée, la commande ne publie pas la même vidéo deux fois.
    $this->artisan('help-videos:import', ['path' => $file])->assertSuccessful();

    $video = HelpVideo::query()->sole();

    expect($video)
        ->title->toBe('Formation kouètché')
        ->audience->toBe(HelpVideoAudience::Everyone)
        ->mime_type->toBe('video/mp4')
        ->and($video->isPublished())->toBeTrue()
        ->and(Storage::disk(HelpVideo::DISK)->get($video->path))->toBe(mp4Bytes());

    unlink($file);
});

test('importing a file that is not a video publishes nothing', function () {
    $file = tempnam(sys_get_temp_dir(), 'help').'.mp4';
    file_put_contents($file, 'ceci est du texte');

    $this->artisan('help-videos:import', ['path' => $file])->assertFailed();

    expect(HelpVideo::query()->count())->toBe(0);

    unlink($file);
});
