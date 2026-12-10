<?php

use App\Models\Attachment;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

it('runs the daily cleanup only with the right secret', function () {
    Storage::fake();
    $old = Attachment::factory()->create(['post_id' => null, 'created_at' => now()->subDays(2)]);

    $this->get('/cron/daily')->assertNotFound(); // no secret configured
    config(['daystack.cron_secret' => 's3cret']);
    $this->get('/cron/daily', ['Authorization' => 'Bearer wrong'])->assertNotFound();
    expect(Attachment::find($old->id))->not->toBeNull();

    $this->get('/cron/daily', ['Authorization' => 'Bearer s3cret'])->assertNoContent();
    expect(Attachment::find($old->id))->toBeNull();
});

it('answers 404 for a missing avatar and for absurd ids', function () {
    $this->get('/avatars/1')->assertNotFound();
    $this->get('/avatars/'.str_repeat('9', 25))->assertNotFound();
    $this->get('/media/'.str_repeat('9', 25))->assertNotFound();
});

it('runs migrations only with the right secret', function () {
    $this->get('/cron/migrate')->assertNotFound();
    config(['daystack.cron_secret' => 's3cret']);
    $this->get('/cron/migrate', ['Authorization' => 'Bearer wrong'])->assertNotFound();
    $this->get('/cron/migrate', ['Authorization' => 'Bearer s3cret'])->assertOk();
});

it('runs migrations without touching the session, whose table may not exist yet', function () {
    config(['daystack.cron_secret' => 's3cret', 'session.driver' => 'database']);
    Schema::drop('sessions');

    $this->get('/cron/migrate', ['Authorization' => 'Bearer s3cret'])
        ->assertOk()
        ->assertCookieMissing(config('session.cookie'));
    expect(Schema::hasTable('sessions'))->toBeFalse(); // migrations already ran, so nothing recreated it
});
