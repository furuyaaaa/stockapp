<?php

use App\Models\Asset;
use App\Models\Portfolio;
use App\Models\Transaction;
use App\Models\User;

test('ゲストは銘柄管理画面にアクセスできない', function () {
    $this->get(route('assets.index'))
        ->assertRedirect(route('login'));
});

test('管理者ではないユーザーは銘柄管理画面にアクセスできない', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('assets.index'))
        ->assertForbidden();
});

test('管理者は銘柄一覧を表示できる', function () {
    $admin = User::factory()->admin()->create();
    Asset::factory()->create(['symbol' => '7203', 'name' => 'トヨタ自動車', 'quote_id' => '7203.jp']);
    Asset::factory()->create(['symbol' => '6758', 'name' => 'ソニーグループ', 'quote_id' => '6758.jp']);

    $this->actingAs($admin)
        ->get(route('assets.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Assets/Index')
            ->has('assets.data', 2)
        );
});

test('管理者は銘柄を検索できる', function () {
    $admin = User::factory()->admin()->create();
    Asset::factory()->create(['symbol' => '7203', 'name' => 'トヨタ自動車', 'quote_id' => '7203.jp']);
    Asset::factory()->create(['symbol' => '6758', 'name' => 'ソニーグループ', 'quote_id' => '6758.jp']);

    $this->actingAs($admin)
        ->get(route('assets.index', ['q' => '6758.jp']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('assets.data', 1)
            ->where('assets.data.0.symbol', '6758')
        );
});

test('管理者は銘柄を新規登録できる', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('assets.store'), [
            'symbol' => '3680',
            'name' => 'ホットリンク',
            'quote_id' => '3680.jp',
            'icon_url' => 'https://example.com/icon.png',
        ])
        ->assertRedirect(route('assets.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('assets', [
        'symbol' => '3680',
        'name' => 'ホットリンク',
        'quote_id' => '3680.jp',
        'icon_url' => 'https://example.com/icon.png',
    ]);
});

test('管理者ではないユーザーは銘柄を作成できない', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('assets.store'), [
            'symbol' => '3680',
            'name' => 'ホットリンク',
        ])
        ->assertForbidden();

    $this->assertDatabaseMissing('assets', ['symbol' => '3680']);
});

test('シンボルが空だとバリデーションエラー', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->from(route('assets.create'))
        ->post(route('assets.store'), [
            'symbol' => '',
            'name' => 'Test',
        ])
        ->assertRedirect(route('assets.create'))
        ->assertSessionHasErrors('symbol');
});

test('同じ quote_id は重複登録できない', function () {
    $admin = User::factory()->admin()->create();
    Asset::factory()->create(['symbol' => 'ABC', 'quote_id' => 'dup-slug.jp']);

    $this->actingAs($admin)
        ->from(route('assets.create'))
        ->post(route('assets.store'), [
            'symbol' => 'XYZ',
            'name' => 'Other',
            'quote_id' => 'dup-slug.jp',
        ])
        ->assertRedirect(route('assets.create'))
        ->assertSessionHasErrors('quote_id');
});

test('同じシンボルでも quote_id が異なれば登録できる', function () {
    $admin = User::factory()->admin()->create();
    Asset::factory()->create(['symbol' => 'FOO', 'quote_id' => 'foo-a.jp']);

    $this->actingAs($admin)
        ->post(route('assets.store'), [
            'symbol' => 'FOO',
            'name' => 'Foo 別上場',
            'quote_id' => 'foo-b.jp',
        ])
        ->assertRedirect(route('assets.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('assets', ['quote_id' => 'foo-b.jp', 'symbol' => 'FOO']);
});

test('シンボルの不正な文字はバリデーションエラー', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->from(route('assets.create'))
        ->post(route('assets.store'), [
            'symbol' => 'Bad sym!',
            'name' => 'Test',
        ])
        ->assertRedirect(route('assets.create'))
        ->assertSessionHasErrors('symbol');
});

test('管理者は銘柄編集画面を表示できる', function () {
    $admin = User::factory()->admin()->create();
    $asset = Asset::factory()->create(['symbol' => '7203', 'name' => 'トヨタ自動車']);

    $this->actingAs($admin)
        ->get(route('assets.edit', $asset))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Assets/Edit')
            ->where('asset.symbol', '7203')
        );
});

test('管理者は銘柄を更新できる', function () {
    $admin = User::factory()->admin()->create();
    $asset = Asset::factory()->create([
        'symbol' => '7203',
        'name' => 'トヨタ自動車',
        'quote_id' => '7203.jp',
    ]);

    $this->actingAs($admin)
        ->put(route('assets.update', $asset), [
            'symbol' => '7203',
            'name' => 'トヨタ自動車 (更新)',
            'quote_id' => '7203.jp',
            'icon_url' => 'https://example.com/toyota.png',
        ])
        ->assertRedirect(route('assets.index'))
        ->assertSessionHas('success');

    expect($asset->fresh()->name)->toBe('トヨタ自動車 (更新)');
    expect($asset->fresh()->icon_url)->toBe('https://example.com/toyota.png');
});

test('取引履歴のない銘柄は削除できる', function () {
    $admin = User::factory()->admin()->create();
    $asset = Asset::factory()->create();

    $this->actingAs($admin)
        ->delete(route('assets.destroy', $asset))
        ->assertRedirect(route('assets.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseMissing('assets', ['id' => $asset->id]);
});

test('取引履歴のある銘柄は削除できない', function () {
    $admin = User::factory()->admin()->create();
    $asset = Asset::factory()->create();
    $portfolio = Portfolio::factory()->for($admin)->create();
    Transaction::factory()
        ->for($portfolio)
        ->for($asset)
        ->create();

    $this->actingAs($admin)
        ->delete(route('assets.destroy', $asset))
        ->assertRedirect(route('assets.index'))
        ->assertSessionHas('error');

    $this->assertDatabaseHas('assets', ['id' => $asset->id]);
});

test('管理者ではないユーザーは銘柄を更新・削除できない', function () {
    $user = User::factory()->create();
    $asset = Asset::factory()->create(['name' => 'Original']);

    $this->actingAs($user)
        ->put(route('assets.update', $asset), [
            'symbol' => $asset->symbol,
            'name' => 'Hacked',
        ])
        ->assertForbidden();

    $this->actingAs($user)
        ->delete(route('assets.destroy', $asset))
        ->assertForbidden();

    expect($asset->fresh()->name)->toBe('Original');
});
