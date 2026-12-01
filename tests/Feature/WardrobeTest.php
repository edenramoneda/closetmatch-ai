<?php

use App\Enums\AnalysisStatus;
use App\Jobs\AnalyzeWardrobeItem;
use App\Models\Outfit;
use App\Models\User;
use App\Models\WardrobeItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('guests are redirected to the login page', function () {
    $this->get(route('wardrobe'))->assertRedirect(route('login'));
});

test('authenticated users can view their closet', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->get(route('wardrobe'))->assertOk();
});

test('a user can upload a clothing photo', function () {
    Storage::fake('local');
    Queue::fake([AnalyzeWardrobeItem::class]);

    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::wardrobe')
        ->set('photo', UploadedFile::fake()->image('linen-shirt.jpg'))
        ->call('addToCloset')
        ->assertHasNoErrors();

    $item = $user->wardrobeItems()->first();

    expect($item)->not->toBeNull()
        ->and($item->original_filename)->toBe('linen-shirt.jpg')
        ->and($item->analysis_status)->toBe(AnalysisStatus::Pending);

    Storage::disk('local')->assertExists($item->image_path);
    Queue::assertPushed(AnalyzeWardrobeItem::class, function (AnalyzeWardrobeItem $job) use ($item): bool {
        return $job->wardrobeItemId === $item->id && $job->imagePath === $item->image_path;
    });
});

test('a user cannot upload an eleventh clothing photo', function () {
    Storage::fake('local');
    Queue::fake([AnalyzeWardrobeItem::class]);

    $user = User::factory()->create();
    WardrobeItem::factory()->count(10)->for($user)->create();
    $this->actingAs($user);

    Livewire::test('pages::wardrobe')
        ->set('photo', UploadedFile::fake()->image('extra.jpg'))
        ->call('addToCloset')
        ->assertHasErrors('photo')
        ->assertSee('You can upload up to 10 clothing items.');

    expect($user->wardrobeItems()->count())->toBe(10);
    Queue::assertNothingPushed();
});

test('a user cannot upload a file that is not a clothing image', function () {
    Storage::fake('local');
    Queue::fake([AnalyzeWardrobeItem::class]);

    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::wardrobe')
        ->set('photo', UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'))
        ->call('addToCloset')
        ->assertHasErrors('photo');

    expect($user->wardrobeItems()->count())->toBe(0);
});

test('replacing a photo clears the previous analysis', function () {
    Storage::fake('local');
    Queue::fake([AnalyzeWardrobeItem::class]);

    $user = User::factory()->create();
    $item = WardrobeItem::factory()->analyzed()->for($user)->create();
    $previousPath = $item->image_path;
    Storage::disk('local')->put($previousPath, 'old-photo');
    $this->actingAs($user);

    Livewire::test('pages::wardrobe')
        ->call('prepareReplace', $item->id)
        ->set('replacement', UploadedFile::fake()->image('replacement.png'))
        ->call('replace')
        ->assertHasNoErrors();

    $item->refresh();

    expect($item->analysis_status)->toBe(AnalysisStatus::Pending)
        ->and($item->category)->toBeNull()
        ->and($item->original_filename)->toBe('replacement.png');

    Storage::disk('local')->assertExists($item->image_path);
    Storage::disk('local')->assertMissing($previousPath);
    Queue::assertPushed(AnalyzeWardrobeItem::class);
});

test('a user can remove their own clothing', function () {
    Storage::fake('local');

    $user = User::factory()->create();
    $item = WardrobeItem::factory()->for($user)->create();
    Storage::disk('local')->put($item->image_path, 'photo');
    $this->actingAs($user);

    Livewire::test('pages::wardrobe')
        ->call('delete', $item->id)
        ->assertHasNoErrors();

    expect(WardrobeItem::query()->find($item->id))->toBeNull();
    Storage::disk('local')->assertMissing($item->image_path);
});

test('a clothing item in a saved outfit cannot be removed', function () {
    $user = User::factory()->create();
    $item = WardrobeItem::factory()->analyzed()->for($user)->create();
    $outfit = Outfit::factory()->saved()->for($user)->create();
    $outfit->wardrobeItems()->attach($item->id, ['position' => 1]);
    $this->actingAs($user);

    Livewire::test('pages::wardrobe')
        ->call('delete', $item->id)
        ->assertHasErrors('item')
        ->assertSee('Remove the saved outfits that use this item before deleting it.');

    expect($item->fresh())->not->toBeNull();
});

test('removing clothing also removes unsaved outfits that used it', function () {
    $user = User::factory()->create();
    $item = WardrobeItem::factory()->for($user)->create();
    $outfit = Outfit::factory()->for($user)->create();
    $outfit->wardrobeItems()->attach($item->id, ['position' => 1]);
    $this->actingAs($user);

    Livewire::test('pages::wardrobe')->call('delete', $item->id);

    expect(WardrobeItem::query()->find($item->id))->toBeNull()
        ->and(Outfit::query()->find($outfit->id))->toBeNull();
});

test('a user cannot remove someone else\'s clothing', function () {
    $owner = User::factory()->create();
    $item = WardrobeItem::factory()->for($owner)->create();
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::wardrobe')
        ->call('delete', $item->id)
        ->assertStatus(404);

    expect($item->fresh())->not->toBeNull();
});

test('only the owner can view a clothing image', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $item = WardrobeItem::factory()->for($owner)->create();
    Storage::disk('local')->put($item->image_path, 'shirt-bytes');

    $this->actingAs($owner)
        ->get(route('wardrobe-items.image', $item->id))
        ->assertOk();

    $this->actingAs(User::factory()->create())
        ->get(route('wardrobe-items.image', $item->id))
        ->assertNotFound();
});

test('guests cannot view a clothing image', function () {
    $item = WardrobeItem::factory()->create();

    $this->get(route('wardrobe-items.image', $item->id))
        ->assertRedirect(route('login'));
});
