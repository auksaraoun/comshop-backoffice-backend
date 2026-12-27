<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BrandTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $authUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->authUser = AdminUser::factory()->create();
        $this->actingAs($this->authUser, 'web');
    }

    // ทดสอบ index
    public function test_can_fetch_brands(): void
    {
        Brand::factory()->count(3)->create();

        $response = $this->getJson('/api/brands');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => ['id', 'name', 'admin_id', 'created_at', 'updated_at'],
                ],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ])
            ->assertJsonCount(3, 'data');
    }

    // ทดสอบ index pagination
    public function test_can_paginate_brands(): void
    {
        $ids = Brand::factory()->count(5)->create()->pluck('id')->all();

        $firstPage = $this->getJson('/api/brands?per_page=2&page=1');

        $firstPage->assertStatus(200)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.last_page', 3);
        $this->assertSame(array_slice($ids, 0, 2), array_column($firstPage->json('data'), 'id'));

        $secondPage = $this->getJson('/api/brands?per_page=2&page=2');

        $secondPage->assertStatus(200)
            ->assertJsonPath('meta.current_page', 2);
        $this->assertSame(array_slice($ids, 2, 2), array_column($secondPage->json('data'), 'id'));

        $lastPage = $this->getJson('/api/brands?per_page=2&page=3');

        $lastPage->assertStatus(200)
            ->assertJsonPath('meta.current_page', 3);
        $this->assertSame(array_slice($ids, 4, 1), array_column($lastPage->json('data'), 'id'));
    }

    // ทดสอบ index จำนวนต่อหน้าเริ่มต้น
    public function test_brands_are_paginated_by_30_by_default(): void
    {
        Brand::factory()->count(31)->create(['admin_id' => $this->authUser->id]);

        $response = $this->getJson('/api/brands');

        $response->assertStatus(200)
            ->assertJsonCount(30, 'data')
            ->assertJsonPath('meta.per_page', 30)
            ->assertJsonPath('meta.total', 31)
            ->assertJsonPath('meta.last_page', 2);
    }

    // ทดสอบ index with search
    public function test_can_search_brands(): void
    {
        Brand::factory()->create(['name' => 'ASUS']);
        Brand::factory()->create(['name' => 'MSI']);

        $response = $this->getJson('/api/brands?search=ASUS');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $names = collect($response->json('data'))->pluck('name');
        $this->assertTrue($names->contains('ASUS'));
        $this->assertFalse($names->contains('MSI'));
    }

    // ทดสอบ index with search บางส่วนของชื่อ
    public function test_can_search_brands_by_partial_name(): void
    {
        Brand::factory()->create(['name' => 'Western Digital']);
        Brand::factory()->create(['name' => 'MSI']);

        $response = $this->getJson('/api/brands?search=digi');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Western Digital');
    }

    // ทดสอบ index sort
    #[DataProvider('sortProvider')]
    public function test_can_sort_brands(string $sort_by, array $expected): void
    {
        $this->createBrandsForSort();

        $response = $this->getJson("/api/brands?sort_by={$sort_by}&sort_order=asc");

        $response->assertStatus(200);
        $this->assertSame($expected, array_column($response->json('data'), 'name'));

        $response = $this->getJson("/api/brands?sort_by={$sort_by}&sort_order=desc");

        $response->assertStatus(200);
        $this->assertSame(array_reverse($expected), array_column($response->json('data'), 'name'));
    }

    // ลำดับที่คาดหวังแบบ asc ของแต่ละ column
    public static function sortProvider(): array
    {
        return [
            'id' => ['id', ['Corsair', 'MSI', 'ASUS']],
            'name' => ['name', ['ASUS', 'Corsair', 'MSI']],
            'created_at' => ['created_at', ['MSI', 'ASUS', 'Corsair']],
            'updated_at' => ['updated_at', ['Corsair', 'ASUS', 'MSI']],
        ];
    }

    // ทดสอบ index sort เริ่มต้น
    public function test_brands_are_sorted_by_id_asc_by_default(): void
    {
        $this->createBrandsForSort();

        $response = $this->getJson('/api/brands');

        $response->assertStatus(200);
        $this->assertSame(['Corsair', 'MSI', 'ASUS'], array_column($response->json('data'), 'name'));
    }

    // สร้างข้อมูลที่แต่ละ column เรียงแบบ asc แล้วได้ลำดับไม่ซ้ำกัน
    private function createBrandsForSort(): void
    {
        Brand::factory()->create([
            'name' => 'Corsair',
            'created_at' => '2026-01-03 00:00:00',
            'updated_at' => '2026-02-01 00:00:00',
        ]);
        Brand::factory()->create([
            'name' => 'MSI',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-02-03 00:00:00',
        ]);
        Brand::factory()->create([
            'name' => 'ASUS',
            'created_at' => '2026-01-02 00:00:00',
            'updated_at' => '2026-02-02 00:00:00',
        ]);
    }

    // ทดสอบ index validation fail
    public function test_cannot_fetch_brands_with_invalid_sort_by(): void
    {
        $response = $this->getJson('/api/brands?sort_by=invalid');

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    // ทดสอบ store
    public function test_can_create_brand(): void
    {
        $response = $this->postJson('/api/brands', [
            'name' => 'Kingston',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Kingston')
            ->assertJsonPath('data.admin_id', $this->authUser->id);

        $this->assertDatabaseHas('brands', [
            'name' => 'Kingston',
            'admin_id' => $this->authUser->id,
        ]);
    }

    // ทดสอบ store โดย client ส่ง admin_id มาเอง
    public function test_cannot_set_admin_id_when_creating_brand(): void
    {
        $otherAdmin = AdminUser::factory()->create();

        $response = $this->postJson('/api/brands', [
            'name' => 'Kingston',
            'admin_id' => $otherAdmin->id,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.admin_id', $this->authUser->id);

        $this->assertDatabaseHas('brands', [
            'id' => $response->json('data.id'),
            'admin_id' => $this->authUser->id,
        ]);
    }

    // ทดสอบ store validation fail
    public function test_cannot_create_brand_without_name(): void
    {
        $response = $this->postJson('/api/brands', []);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    // ทดสอบ store name too long
    public function test_cannot_create_brand_with_name_exceeding_max_length(): void
    {
        $response = $this->postJson('/api/brands', [
            'name' => str_repeat('a', 256),
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    // ทดสอบ show
    public function test_can_fetch_single_brand(): void
    {
        $brand = Brand::factory()->create(['name' => 'G.Skill']);

        $response = $this->getJson("/api/brands/{$brand->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $brand->id)
            ->assertJsonPath('data.name', 'G.Skill');
    }

    // ทดสอบ show 404
    public function test_returns_404_when_brand_not_found(): void
    {
        $response = $this->getJson('/api/brands/999');

        $response->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    // ทดสอบ update
    public function test_can_update_brand(): void
    {
        $brand = Brand::factory()->create(['name' => 'Corsair']);

        $response = $this->putJson("/api/brands/{$brand->id}", [
            'name' => 'Corsair Updated',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Corsair Updated');

        $this->assertDatabaseHas('brands', [
            'id' => $brand->id,
            'name' => 'Corsair Updated',
        ]);
    }

    // ทดสอบ update โดย client ส่ง admin_id มาเอง
    public function test_cannot_change_admin_id_when_updating_brand(): void
    {
        $brand = Brand::factory()->create();

        $response = $this->putJson("/api/brands/{$brand->id}", [
            'name' => 'Corsair Updated',
            'admin_id' => $this->authUser->id,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.admin_id', $brand->admin_id);

        $this->assertDatabaseHas('brands', [
            'id' => $brand->id,
            'name' => 'Corsair Updated',
            'admin_id' => $brand->admin_id,
        ]);
    }

    // ทดสอบ update name too long
    public function test_cannot_update_brand_with_name_exceeding_max_length(): void
    {
        $brand = Brand::factory()->create();

        $response = $this->putJson("/api/brands/{$brand->id}", [
            'name' => str_repeat('a', 256),
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    // ทดสอบ update validation fail
    public function test_cannot_update_brand_without_name(): void
    {
        $brand = Brand::factory()->create();

        $response = $this->putJson("/api/brands/{$brand->id}", []);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    // ทดสอบ update 404
    public function test_returns_404_when_updating_nonexistent_brand(): void
    {
        $response = $this->putJson('/api/brands/999', ['name' => 'Test']);

        $response->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    // ทดสอบ destroy
    public function test_can_delete_brand(): void
    {
        $brand = Brand::factory()->create(['name' => 'EVGA']);

        $response = $this->deleteJson("/api/brands/{$brand->id}");

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertSoftDeleted('brands', ['id' => $brand->id]);
    }

    // ทดสอบว่า brand ที่ลบแล้วเข้าถึงไม่ได้
    public function test_deleted_brand_is_not_accessible(): void
    {
        $brand = Brand::factory()->create();
        $brand->delete();

        $this->getJson('/api/brands')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/brands/{$brand->id}")
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    // ทดสอบ destroy 404
    public function test_returns_404_when_deleting_nonexistent_brand(): void
    {
        $response = $this->deleteJson('/api/brands/999');

        $response->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    // ทดสอบ unauthenticated
    public function test_unauthenticated_user_cannot_access_brands(): void
    {
        $brand = Brand::factory()->create(['name' => 'ASUS']);

        $this->app['auth']->forgetGuards();

        $this->getJson('/api/brands')->assertStatus(401);
        $this->postJson('/api/brands', ['name' => 'MSI'])->assertStatus(401);
        $this->getJson("/api/brands/{$brand->id}")->assertStatus(401);
        $this->putJson("/api/brands/{$brand->id}", ['name' => 'MSI'])->assertStatus(401);
        $this->deleteJson("/api/brands/{$brand->id}")->assertStatus(401);

        $this->assertDatabaseCount('brands', 1);
        $this->assertDatabaseHas('brands', [
            'id' => $brand->id,
            'name' => 'ASUS',
            'deleted_at' => null,
        ]);
    }
}
