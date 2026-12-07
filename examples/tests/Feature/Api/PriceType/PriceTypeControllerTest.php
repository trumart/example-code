<?php

namespace Tests\Feature\Api\PriceType;

use App\Models\PriceType\PriceType;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PriceTypeControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected bool $grantAllPermissions = false;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => 'price_types.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'price_types.create', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'price_types.edit', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'price_types.delete', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view_purchase_prices', 'guard_name' => 'web']);

        $this->user = User::factory()->create();
        $this->user->givePermissionTo('price_types.view', 'price_types.create', 'price_types.edit', 'price_types.delete', 'view_purchase_prices');
    }

    public function test_index_returns_price_types(): void
    {
        PriceType::factory()->count(5)->create();

        $response = $this->actingAs($this->user)->getJson('/api/price-types');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'name',
                    ],
                ],
            ]);
    }

    public function test_index_requires_authentication(): void
    {
        $response = $this->getJson('/api/price-types');

        $response->assertStatus(401);
    }

    public function test_index_filters_by_name(): void
    {
        PriceType::factory()->create(['name' => 'Розничная']);
        PriceType::factory()->create(['name' => 'Оптовая']);

        $response = $this->actingAs($this->user)->getJson('/api/price-types?name=Розничная');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
    }

    public function test_show_returns_single_price_type(): void
    {
        $priceType = PriceType::factory()->create([
            'name' => 'Тестовый тип цены',
        ]);

        $response = $this->actingAs($this->user)->getJson("/api/price-types/{$priceType->id}");

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'id' => $priceType->id,
                    'name' => 'Тестовый тип цены',
                ],
            ]);
    }

    public function test_show_returns_404_for_nonexistent_price_type(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/price-types/999999');

        $response->assertStatus(404);
    }

    public function test_show_requires_permission(): void
    {
        $userWithoutPermission = User::factory()->create();
        $priceType = PriceType::factory()->create();

        $response = $this->actingAs($userWithoutPermission)->getJson("/api/price-types/{$priceType->id}");

        $response->assertStatus(403);
    }

    public function test_store_creates_new_price_type(): void
    {
        $data = [
            'name' => 'Новый тип цены',
        ];

        $response = $this->actingAs($this->user)->postJson('/api/price-types', $data);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'name',
                ],
            ]);

        $this->assertDatabaseHas('price_types', [
            'name' => 'Новый тип цены',
        ]);
    }

    public function test_store_requires_permission(): void
    {
        $userWithoutPermission = User::factory()->create();
        $userWithoutPermission->givePermissionTo('price_types.view');

        $data = [
            'name' => 'Тип цены',
        ];

        $response = $this->actingAs($userWithoutPermission)->postJson('/api/price-types', $data);

        $response->assertStatus(403);
    }

    public function test_update_modifies_existing_price_type(): void
    {
        $priceType = PriceType::factory()->create([
            'name' => 'Старое название',
        ]);

        $data = [
            'name' => 'Новое название',
        ];

        $response = $this->actingAs($this->user)->putJson("/api/price-types/{$priceType->id}", $data);

        $response->assertStatus(200);
        $this->assertDatabaseHas('price_types', [
            'id' => $priceType->id,
            'name' => 'Новое название',
        ]);
    }

    public function test_update_requires_permission(): void
    {
        $userWithoutPermission = User::factory()->create();
        $userWithoutPermission->givePermissionTo('price_types.view');
        $priceType = PriceType::factory()->create();

        $data = ['name' => 'Изменённое'];

        $response = $this->actingAs($userWithoutPermission)->putJson("/api/price-types/{$priceType->id}", $data);

        $response->assertStatus(403);
    }

    public function test_destroy_soft_deletes_price_type(): void
    {
        $priceType = PriceType::factory()->create();

        $response = $this->actingAs($this->user)->deleteJson("/api/price-types/{$priceType->id}");

        $response->assertStatus(200);
        $this->assertSoftDeleted('price_types', ['id' => $priceType->id]);
    }

    public function test_destroy_returns_404_for_nonexistent_price_type(): void
    {
        $response = $this->actingAs($this->user)->deleteJson('/api/price-types/999999');

        $response->assertStatus(404);
    }

    public function test_destroy_requires_permission(): void
    {
        $userWithoutPermission = User::factory()->create();
        $userWithoutPermission->givePermissionTo('price_types.view');
        $priceType = PriceType::factory()->create();

        $response = $this->actingAs($userWithoutPermission)->deleteJson("/api/price-types/{$priceType->id}");

        $response->assertStatus(403);
    }

    public function test_store_creates_price_type_with_description(): void
    {
        $data = [
            'name' => 'С описанием',
            'description' => 'Тестовое описание типа цены',
        ];

        $response = $this->actingAs($this->user)->postJson('/api/price-types', $data);

        $response->assertStatus(200)
            ->assertJsonPath('data.description', 'Тестовое описание типа цены');

        $this->assertDatabaseHas('price_types', [
            'name' => 'С описанием',
            'description' => 'Тестовое описание типа цены',
        ]);
    }

    public function test_update_modifies_description(): void
    {
        $priceType = PriceType::factory()->create([
            'name' => 'Тест',
            'description' => 'Старое описание',
        ]);

        $data = [
            'name' => 'Тест',
            'description' => 'Новое описание',
        ];

        $response = $this->actingAs($this->user)->putJson("/api/price-types/{$priceType->id}", $data);

        $response->assertStatus(200);
        $this->assertDatabaseHas('price_types', [
            'id' => $priceType->id,
            'description' => 'Новое описание',
        ]);
    }

    public function test_destroy_prevents_deletion_of_system_price_type(): void
    {
        $priceType = PriceType::factory()->create(['is_system' => true]);

        $response = $this->actingAs($this->user)->deleteJson("/api/price-types/{$priceType->id}");

        $response->assertStatus(403);
        $this->assertDatabaseHas('price_types', ['id' => $priceType->id, 'deleted_at' => null]);
    }

    public function test_destroy_allows_deletion_of_non_system_price_type(): void
    {
        $priceType = PriceType::factory()->create(['is_system' => false]);

        $response = $this->actingAs($this->user)->deleteJson("/api/price-types/{$priceType->id}");

        $response->assertStatus(200);
        $this->assertSoftDeleted('price_types', ['id' => $priceType->id]);
    }

    public function test_store_requires_name(): void
    {
        $data = [];

        $response = $this->actingAs($this->user)->postJson('/api/price-types', $data);

        $response->assertStatus(422);
    }

    public function test_index_hides_purchase_price_types_from_users_without_permission(): void
    {
        PriceType::factory()->create(['name' => 'Обычная цена', 'is_purchase_price' => false]);
        PriceType::factory()->create(['name' => 'Закупочная', 'is_purchase_price' => true]);

        $userWithoutPermission = User::factory()->create();
        $userWithoutPermission->givePermissionTo('price_types.view');

        $response = $this->actingAs($userWithoutPermission)->getJson('/api/price-types');

        $response->assertStatus(200);
        $names = collect($response->json('data'))->pluck('name')->toArray();
        $this->assertContains('Обычная цена', $names);
        $this->assertNotContains('Закупочная', $names);
    }

    public function test_index_shows_purchase_price_types_to_users_with_permission(): void
    {
        PriceType::factory()->create(['name' => 'Обычная цена', 'is_purchase_price' => false]);
        PriceType::factory()->create(['name' => 'Закупочная', 'is_purchase_price' => true]);

        $response = $this->actingAs($this->user)->getJson('/api/price-types');

        $response->assertStatus(200);
        $names = collect($response->json('data'))->pluck('name')->toArray();
        $this->assertContains('Обычная цена', $names);
        $this->assertContains('Закупочная', $names);
    }

    public function test_show_hides_purchase_price_type_from_users_without_permission(): void
    {
        $priceType = PriceType::factory()->create(['is_purchase_price' => true]);

        $userWithoutPermission = User::factory()->create();
        $userWithoutPermission->givePermissionTo('price_types.view');

        $response = $this->actingAs($userWithoutPermission)->getJson("/api/price-types/{$priceType->id}");

        $response->assertStatus(404);
    }

    public function test_show_allows_purchase_price_type_for_users_with_permission(): void
    {
        $priceType = PriceType::factory()->create(['is_purchase_price' => true]);

        $response = $this->actingAs($this->user)->getJson("/api/price-types/{$priceType->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.is_purchase_price', true);
    }

    public function test_store_creates_price_type_as_purchase_price(): void
    {
        $data = [
            'name' => 'Закупочная цена',
            'is_purchase_price' => true,
        ];

        $response = $this->actingAs($this->user)->postJson('/api/price-types', $data);

        $response->assertStatus(200)
            ->assertJsonPath('data.is_purchase_price', true);

        $this->assertDatabaseHas('price_types', [
            'name' => 'Закупочная цена',
            'is_purchase_price' => true,
        ]);
    }

    public function test_update_sets_is_purchase_price_flag(): void
    {
        $priceType = PriceType::factory()->create(['is_purchase_price' => false]);

        $data = [
            'name' => $priceType->name,
            'is_purchase_price' => true,
        ];

        $response = $this->actingAs($this->user)->putJson("/api/price-types/{$priceType->id}", $data);

        $response->assertStatus(200);
        $this->assertDatabaseHas('price_types', [
            'id' => $priceType->id,
            'is_purchase_price' => true,
        ]);
    }
}
