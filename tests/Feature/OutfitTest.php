<?php

use App\Enums\ClothingCategory;
use App\Models\Outfit;
use App\Models\User;
use App\Models\WardrobeItem;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function configureOutfitAi(): void
{
    config([
        'services.openai.key' => 'test-key',
        'services.openai.model' => 'gpt-4o-mini',
        'services.openai.timeout' => 5,
    ]);
    Http::preventStrayRequests();
}

test('guests are redirected to the login page', function () {
    $this->get(route('outfits'))->assertRedirect(route('login'));
    $this->get(route('outfits.saved'))->assertRedirect(route('login'));
});

test('a user can generate an outfit from analyzed clothes', function () {
    configureOutfitAi();
    $user = User::factory()->create();
    $shirt = WardrobeItem::factory()->analyzed()->for($user)->create();
    $trousers = WardrobeItem::factory()->analyzed()->for($user)->create([
        'category' => ClothingCategory::Bottom,
        'primary_color' => 'tan',
    ]);

    fakeOutfitResponse([
        'wardrobe_item_ids' => [$shirt->id, $trousers->id],
        'explanation' => 'Navy and tan share a quiet, casual balance.',
    ]);

    $this->actingAs($user);

    Livewire::test('pages::outfits')
        ->set('occasion', 'everyday')
        ->set('preferredStyle', 'casual')
        ->call('generate')
        ->assertHasNoErrors()
        ->assertSee('Navy and tan share a quiet, casual balance.');

    $outfit = $user->outfits()->with('wardrobeItems')->first();

    expect($outfit)->not->toBeNull()
        ->and($outfit->wardrobeItems->pluck('id')->sort()->values()->all())
        ->toBe(collect([$shirt->id, $trousers->id])->sort()->values()->all());
});

test('outfit generation refuses ids that are not in the closet', function () {
    configureOutfitAi();
    $user = User::factory()->create();
    $shirt = WardrobeItem::factory()->analyzed()->for($user)->create();
    WardrobeItem::factory()->analyzed()->for($user)->create([
        'category' => ClothingCategory::Bottom,
    ]);

    fakeOutfitSequence([
        ['wardrobe_item_ids' => [999999, $shirt->id], 'explanation' => 'This invents a piece.'],
        ['wardrobe_item_ids' => [999999, $shirt->id], 'explanation' => 'This invents a piece again.'],
    ]);

    $this->actingAs($user);

    Livewire::test('pages::outfits')
        ->call('generate')
        ->assertSee('No other suitable combination is available from your wardrobe.');

    expect($user->outfits()->count())->toBe(0);
});

test('regenerate avoids a combination that was already created', function () {
    configureOutfitAi();
    $user = User::factory()->create();
    $shirt = WardrobeItem::factory()->analyzed()->for($user)->create();
    $trousers = WardrobeItem::factory()->analyzed()->for($user)->create([
        'category' => ClothingCategory::Bottom,
        'primary_color' => 'tan',
    ]);
    $jacket = WardrobeItem::factory()->analyzed()->for($user)->create([
        'category' => ClothingCategory::Outerwear,
        'primary_color' => 'black',
    ]);

    fakeOutfitSequence([
        ['wardrobe_item_ids' => [$shirt->id, $trousers->id], 'explanation' => 'First look.'],
        ['wardrobe_item_ids' => [$shirt->id, $jacket->id], 'explanation' => 'Second look.'],
    ]);

    $this->actingAs($user);

    Livewire::test('pages::outfits')
        ->call('generate')
        ->assertSee('First look.')
        ->call('generate')
        ->assertSee('Second look.');

    expect($user->outfits()->count())->toBe(2);
});

test('a repeated combination is not saved again', function () {
    configureOutfitAi();
    $user = User::factory()->create();
    $shirt = WardrobeItem::factory()->analyzed()->for($user)->create();
    $trousers = WardrobeItem::factory()->analyzed()->for($user)->create([
        'category' => ClothingCategory::Bottom,
    ]);

    $repeated = [
        'wardrobe_item_ids' => [$shirt->id, $trousers->id],
        'explanation' => 'Same pair.',
    ];

    fakeOutfitSequence([$repeated, $repeated, $repeated]);

    $this->actingAs($user);

    Livewire::test('pages::outfits')
        ->call('generate')
        ->call('generate')
        ->assertSee('No other suitable combination is available from your wardrobe.');

    expect($user->outfits()->count())->toBe(1);
});

test('generation requires two analyzed items', function () {
    configureOutfitAi();
    Http::fake([
        'https://api.openai.com/v1/chat/completions' => Http::response([], 500),
    ]);

    $user = User::factory()->create();
    WardrobeItem::factory()->analyzed()->for($user)->create();
    $this->actingAs($user);

    Livewire::test('pages::outfits')
        ->call('generate')
        ->assertHasErrors('occasion')
        ->assertSee('Analyze at least two clothing items before generating an outfit.');

    Http::assertNothingSent();
});

test('a user can save and remove an outfit', function () {
    $user = User::factory()->create();
    $outfit = Outfit::factory()->for($user)->create([
        'explanation' => 'A saved navy look.',
    ]);
    $item = WardrobeItem::factory()->analyzed()->for($user)->create();
    $outfit->wardrobeItems()->attach($item->id, ['position' => 1]);
    $this->actingAs($user);

    Livewire::test('pages::outfits')
        ->call('save', $outfit->id)
        ->assertHasNoErrors();

    expect($outfit->refresh()->is_saved)->toBeTrue();

    $this->get(route('outfits.saved'))->assertOk()->assertSee('A saved navy look.');

    Livewire::test('pages::saved-outfits')
        ->call('unsave', $outfit->id)
        ->assertHasNoErrors();

    expect($outfit->refresh()->is_saved)->toBeFalse();
    $this->get(route('outfits.saved'))->assertDontSee('A saved navy look.');
});

test('a user cannot save someone else\'s outfit', function () {
    $outfit = Outfit::factory()->create();
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::outfits')
        ->call('save', $outfit->id)
        ->assertStatus(404);

    expect($outfit->refresh()->is_saved)->toBeFalse();
});

/**
 * @param  array<string, mixed>  $payload
 */
function fakeOutfitResponse(array $payload): void
{
    fakeOutfitSequence([$payload]);
}

/**
 * @param  list<array<string, mixed>>  $payloads
 */
function fakeOutfitSequence(array $payloads): void
{
    $sequence = Http::sequence();

    foreach ($payloads as $payload) {
        $sequence->push([
            'choices' => [[
                'message' => ['content' => json_encode($payload)],
            ]],
        ]);
    }

    Http::fake([
        'https://api.openai.com/v1/chat/completions' => $sequence,
    ]);
}
