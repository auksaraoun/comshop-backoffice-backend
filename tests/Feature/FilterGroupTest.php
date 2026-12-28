<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\FilterGroup;
use App\Models\ProductType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FilterGroupTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = [
        'filter_groups',
        'filter_attrs',
        'filter_options',
    ];

    private AdminUser $authUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->authUser = AdminUser::factory()->create();
        $this->actingAs($this->authUser, 'web');
    }

    /**
     * A Core attr (6, 8) and a Socket attr (AM5).
     */
    private function createFilterGroup(?string $name = null): FilterGroup
    {
        $group = ProductType::factory()->create($name === null ? [] : ['name' => $name])->filterGroup()->create();
        $core = $group->attrs()->create(['name' => 'Core']);
        $core->options()->create(['name' => '6']);
        $core->options()->create(['name' => '8']);
        $group->attrs()->create(['name' => 'Socket'])->options()->create(['name' => 'AM5']);

        return $group->load('attrs.options');
    }

    /**
     * A PUT payload describing the current state of the group.
     */
    private function payload(FilterGroup $group): array
    {
        return [
            'attrs' => $group->attrs->map(fn ($attr) => [
                'id' => $attr->id,
                'name' => $attr->name,
                'options' => $attr->options->map->only(['id', 'name'])->all(),
            ])->all(),
        ];
    }

    private function snapshot(): array
    {
        return array_map(
            fn ($table) => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            self::TABLES,
        );
    }

    private function assertRejectedWithoutChanges(FilterGroup $group, array $payload, string $errorKey): void
    {
        // A valid change that must not be persisted either.
        if (is_array($payload['attrs'] ?? null)) {
            $payload['attrs'][] = ['name' => 'Should not be saved', 'options' => []];
        }

        $before = $this->snapshot();

        $response = $this->putJson("/api/filter-groups/{$group->id}", $payload);

        $response->assertStatus(422)->assertJsonPath('success', false);
        $this->assertArrayHasKey($errorKey, $response->json('errors'));
        $this->assertSame($before, $this->snapshot());
    }

    private function countQueries(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson($url)->assertStatus(200);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    // ทดสอบ index
    public function test_can_fetch_filter_groups_of_active_product_types(): void
    {
        $active = $this->createFilterGroup('CPU');
        $deleted = $this->createFilterGroup('GPU');
        $deleted->productType->delete();

        $this->getJson('/api/filter-groups')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.product_type_id', $active->product_type_id)
            ->assertJsonPath('data.0.product_type_name', 'CPU')
            ->assertJsonPath('data.0.attrs', $this->payload($active)['attrs'])
            ->assertJsonPath('meta.total', 1)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => ['id', 'product_type_id', 'product_type_name', 'attrs', 'created_at', 'updated_at'],
                ],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ]);
    }

    // ทดสอบ index pagination
    public function test_can_paginate_filter_groups(): void
    {
        $ids = [
            $this->createFilterGroup()->id,
            $this->createFilterGroup()->id,
            $this->createFilterGroup()->id,
        ];

        $firstPage = $this->getJson('/api/filter-groups?per_page=2&page=1');

        $firstPage->assertStatus(200)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
        $this->assertSame(array_slice($ids, 0, 2), array_column($firstPage->json('data'), 'id'));

        $lastPage = $this->getJson('/api/filter-groups?per_page=2&page=2');

        $lastPage->assertStatus(200)
            ->assertJsonPath('meta.current_page', 2);
        $this->assertSame(array_slice($ids, 2, 1), array_column($lastPage->json('data'), 'id'));
    }

    // ทดสอบ index จำนวนต่อหน้าเริ่มต้น
    public function test_filter_groups_are_paginated_by_30_by_default(): void
    {
        ProductType::factory()->count(31)->create(['admin_id' => $this->authUser->id])
            ->each(fn ($productType) => $productType->filterGroup()->create());

        $this->getJson('/api/filter-groups')
            ->assertStatus(200)
            ->assertJsonCount(30, 'data')
            ->assertJsonPath('meta.per_page', 30)
            ->assertJsonPath('meta.total', 31)
            ->assertJsonPath('meta.last_page', 2);
    }

    // ทดสอบ index with search บางส่วนของชื่อ product type โดยไม่สนตัวพิมพ์เล็กใหญ่
    public function test_can_search_filter_groups_by_partial_product_type_name(): void
    {
        $this->createFilterGroup('Motherboard');
        $this->createFilterGroup('CPU');
        $this->createFilterGroup('Keyboard');

        $response = $this->getJson('/api/filter-groups?search=BOARD');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 2);
        $this->assertSame(['Motherboard', 'Keyboard'], array_column($response->json('data'), 'product_type_name'));
    }

    // ทดสอบ index with search ไม่พบข้อมูล
    public function test_search_without_match_returns_empty_list(): void
    {
        $this->createFilterGroup('CPU');

        $this->getJson('/api/filter-groups?search=Monitor')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    // ทดสอบ index with search ต้องไม่เจอ product type ที่ลบแล้ว
    public function test_search_excludes_deleted_product_types(): void
    {
        $active = $this->createFilterGroup('CPU');
        $deleted = $this->createFilterGroup('CPU Cooler');
        $deleted->productType->delete();

        $this->getJson('/api/filter-groups?search=CPU')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('meta.total', 1);
    }

    // ทดสอบ index sort
    #[DataProvider('sortProvider')]
    public function test_can_sort_filter_groups(string $sort_by, array $expected): void
    {
        $this->createFilterGroupsForSort();

        $response = $this->getJson("/api/filter-groups?sort_by={$sort_by}&sort_order=asc");

        $response->assertStatus(200);
        $this->assertSame($expected, array_column($response->json('data'), 'product_type_name'));

        $response = $this->getJson("/api/filter-groups?sort_by={$sort_by}&sort_order=desc");

        $response->assertStatus(200);
        $this->assertSame(array_reverse($expected), array_column($response->json('data'), 'product_type_name'));
    }

    // ลำดับที่คาดหวังแบบ asc ของแต่ละ column
    public static function sortProvider(): array
    {
        return [
            'id' => ['id', ['RAM', 'CPU', 'GPU']],
            'product_type_name' => ['product_type_name', ['CPU', 'GPU', 'RAM']],
        ];
    }

    // ทดสอบ index sort เริ่มต้น
    public function test_filter_groups_are_sorted_by_id_asc_by_default(): void
    {
        $this->createFilterGroupsForSort();

        $response = $this->getJson('/api/filter-groups');

        $response->assertStatus(200);
        $this->assertSame(['RAM', 'CPU', 'GPU'], array_column($response->json('data'), 'product_type_name'));
    }

    // สร้างข้อมูลที่เรียงตาม id และตามชื่อแล้วได้ลำดับไม่ซ้ำกัน
    private function createFilterGroupsForSort(): void
    {
        $this->createFilterGroup('RAM');
        $this->createFilterGroup('CPU');
        $this->createFilterGroup('GPU');
    }

    // ทดสอบ index ใช้ search, sort และ pagination ร่วมกัน
    public function test_can_combine_search_sort_and_pagination(): void
    {
        $this->createFilterGroup('CPU');
        $this->createFilterGroup('RAM');
        $this->createFilterGroup('GPU');

        // รายการที่ตรงเรียงแบบ desc ได้ GPU, CPU
        $this->getJson('/api/filter-groups?search=pu&sort_by=product_type_name&sort_order=desc&per_page=1&page=2')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product_type_name', 'CPU')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2);
    }

    // ทดสอบ index validation fail
    #[DataProvider('invalidIndexQueryProvider')]
    public function test_cannot_fetch_filter_groups_with_invalid_query(string $field, string $value): void
    {
        $response = $this->getJson('/api/filter-groups?'.http_build_query([$field => $value]));

        $response->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame([$field], array_keys($response->json('errors')));
    }

    public static function invalidIndexQueryProvider(): array
    {
        return [
            'sort_by not allowed' => ['sort_by', 'name'],
            'sort_order not allowed' => ['sort_order', 'invalid'],
            'per_page below minimum' => ['per_page', '0'],
            'per_page not numeric' => ['per_page', 'abc'],
            'page below minimum' => ['page', '0'],
            'search too long' => ['search', str_repeat('a', 256)],
        ];
    }

    // ทดสอบ show
    public function test_can_fetch_single_filter_group(): void
    {
        $group = $this->createFilterGroup();

        $this->getJson("/api/filter-groups/{$group->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $group->id)
            ->assertJsonPath('data.product_type_id', $group->product_type_id)
            ->assertJsonPath('data.product_type_name', $group->productType->name)
            ->assertJsonPath('data.attrs', $this->payload($group)['attrs']);
    }

    // ทดสอบ N+1 จำนวน query ต้องไม่เพิ่มตามจำนวนข้อมูล
    public function test_query_count_does_not_grow_with_data(): void
    {
        $group = $this->createFilterGroup();
        $showQueries = $this->countQueries("/api/filter-groups/{$group->id}");
        $indexQueries = $this->countQueries('/api/filter-groups');

        foreach (['Series', 'Cache', 'TDP'] as $name) {
            $attr = $group->attrs()->create(['name' => $name]);
            $attr->options()->create(['name' => 'A']);
            $attr->options()->create(['name' => 'B']);
        }
        $this->createFilterGroup();
        $this->createFilterGroup();

        $this->assertSame($showQueries, $this->countQueries("/api/filter-groups/{$group->id}"));
        $this->assertSame($indexQueries, $this->countQueries('/api/filter-groups'));
    }

    // ทดสอบ 404
    public function test_returns_404_when_filter_group_not_found(): void
    {
        $this->getJson('/api/filter-groups/999999')->assertStatus(404)->assertJsonPath('success', false);
        $this->putJson('/api/filter-groups/999999', ['attrs' => []])->assertStatus(404);
        $this->getJson('/api/filter-groups/abc')->assertStatus(404);
    }

    public function test_returns_404_when_product_type_is_deleted(): void
    {
        $group = $this->createFilterGroup();
        $this->deleteJson("/api/product-types/{$group->product_type_id}")->assertStatus(200);
        $before = $this->snapshot();

        $this->getJson("/api/filter-groups/{$group->id}")->assertStatus(404);
        $this->putJson("/api/filter-groups/{$group->id}", ['attrs' => []])->assertStatus(404);

        $this->assertSame($before, $this->snapshot());
        $this->assertDatabaseHas('filter_groups', ['id' => $group->id]);
    }

    // ทดสอบ update ที่มีทั้งเพิ่ม แก้ และลบในครั้งเดียว
    public function test_can_create_update_and_delete_items_in_one_request(): void
    {
        $group = $this->createFilterGroup();
        $other = $this->createFilterGroup();
        [$core, $socket] = $group->attrs->all();
        [$six, $eight] = $core->options->all();

        $response = $this->putJson("/api/filter-groups/{$group->id}", ['attrs' => [
            ['id' => $core->id, 'name' => 'จำนวน Core', 'options' => [
                ['id' => $six->id, 'name' => '6 Cores'],
                ['name' => '12'],
            ]],
            ['name' => 'Series', 'options' => [['name' => 'Ryzen 7']]],
        ]]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Update Filter Group success')
            ->assertJsonPath('data.attrs', [
                ['id' => $core->id, 'name' => 'จำนวน Core', 'options' => [
                    ['id' => $six->id, 'name' => '6 Cores'],
                    ['id' => $response->json('data.attrs.0.options.1.id'), 'name' => '12'],
                ]],
                ['id' => $response->json('data.attrs.1.id'), 'name' => 'Series', 'options' => [
                    ['id' => $response->json('data.attrs.1.options.0.id'), 'name' => 'Ryzen 7'],
                ]],
            ]);
        $this->assertIsInt($response->json('data.attrs.0.options.1.id'));
        $this->assertIsInt($response->json('data.attrs.1.id'));
        $this->assertIsInt($response->json('data.attrs.1.options.0.id'));

        $this->assertDatabaseMissing('filter_attrs', ['id' => $socket->id]);
        $this->assertDatabaseMissing('filter_options', ['id' => $socket->options[0]->id]);
        $this->assertDatabaseMissing('filter_options', ['id' => $eight->id]);

        $this->getJson("/api/filter-groups/{$group->id}")->assertJsonPath('data.attrs', $response->json('data.attrs'));
        $this->getJson("/api/filter-groups/{$other->id}")->assertJsonPath('data.attrs', $this->payload($other)['attrs']);
    }

    public function test_saving_unchanged_payload_keeps_all_items(): void
    {
        $group = $this->createFilterGroup();
        [, $attrs, $options] = $this->snapshot();

        $this->putJson("/api/filter-groups/{$group->id}", $this->payload($group))->assertStatus(200);

        $this->assertSame([$attrs, $options], array_slice($this->snapshot(), 1));
    }

    // ทดสอบสลับชื่อ
    public function test_can_swap_names(): void
    {
        $group = $this->createFilterGroup();
        $payload = $this->payload($group);
        $payload['attrs'][0]['name'] = 'Socket';
        $payload['attrs'][1]['name'] = 'Core';
        $payload['attrs'][0]['options'][0]['name'] = '8';
        $payload['attrs'][0]['options'][1]['name'] = '6';

        $this->putJson("/api/filter-groups/{$group->id}", $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.attrs', $payload['attrs']);
    }

    // ทดสอบใช้ชื่อเดิมของรายการที่ถูกลบหรือถูกเปลี่ยนชื่อในครั้งเดียวกัน
    public function test_new_items_can_reuse_released_names(): void
    {
        $group = $this->createFilterGroup();
        [$core, $socket] = $group->attrs->all();

        $response = $this->putJson("/api/filter-groups/{$group->id}", ['attrs' => [
            ['name' => 'Core', 'options' => []],
            ['name' => 'Socket', 'options' => []],
            ['id' => $core->id, 'name' => 'Cores', 'options' => []],
        ]]);

        $response->assertStatus(200);
        $this->assertSame(['Cores', 'Core', 'Socket'], array_column($response->json('data.attrs'), 'name'));
        $this->assertDatabaseMissing('filter_attrs', ['id' => $socket->id]);
    }

    public function test_can_change_only_the_case_of_a_name(): void
    {
        $group = $this->createFilterGroup();
        $payload = $this->payload($group);
        $payload['attrs'][0]['name'] = 'CORE';

        $this->putJson("/api/filter-groups/{$group->id}", $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.attrs', $payload['attrs']);
    }

    public function test_same_option_name_is_allowed_in_different_attrs(): void
    {
        $group = $this->createFilterGroup();
        $payload = $this->payload($group);
        $payload['attrs'][1]['options'][0]['name'] = '6';

        $this->putJson("/api/filter-groups/{$group->id}", $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.attrs', $payload['attrs']);
    }

    // ทดสอบ trim
    public function test_names_are_trimmed(): void
    {
        $group = ProductType::factory()->create()->filterGroup()->create();

        $this->putJson("/api/filter-groups/{$group->id}", ['attrs' => [
            ['name' => '  Socket ', 'options' => [['name' => ' AM5  ']]],
        ]])
            ->assertStatus(200)
            ->assertJsonPath('data.attrs.0.name', 'Socket')
            ->assertJsonPath('data.attrs.0.options.0.name', 'AM5');
    }

    // ทดสอบ array ว่าง
    #[DataProvider('emptyArrayProvider')]
    public function test_empty_array_removes_all_items_at_that_level(string $path, int $attrs, int $options): void
    {
        $group = $this->createFilterGroup();
        $payload = $this->payload($group);
        Arr::set($payload, $path, []);

        $this->putJson("/api/filter-groups/{$group->id}", $payload)
            ->assertStatus(200)
            ->assertJsonPath("data.{$path}", []);

        $this->assertDatabaseHas('filter_groups', ['id' => $group->id]);
        $this->assertDatabaseCount('filter_attrs', $attrs);
        $this->assertDatabaseCount('filter_options', $options);
    }

    public static function emptyArrayProvider(): array
    {
        return [
            'attrs' => ['attrs', 0, 0],
            'options' => ['attrs.0.options', 2, 1],
        ];
    }

    // ทดสอบ validation fail
    #[DataProvider('missingArrayProvider')]
    public function test_missing_array_key_is_rejected(string $path): void
    {
        $group = $this->createFilterGroup();
        $payload = $this->payload($group);
        Arr::forget($payload, $path);

        $this->assertRejectedWithoutChanges($group, $payload, $path);
    }

    public static function missingArrayProvider(): array
    {
        return [
            'attrs' => ['attrs'],
            'options' => ['attrs.0.options'],
        ];
    }

    #[DataProvider('invalidValueProvider')]
    public function test_invalid_value_is_rejected(string $path, mixed $value): void
    {
        $group = $this->createFilterGroup();
        $payload = $this->payload($group);
        Arr::set($payload, $path, $value);

        $this->assertRejectedWithoutChanges($group, $payload, $path);
    }

    public static function invalidValueProvider(): array
    {
        return [
            'unknown attr id' => ['attrs.0.id', 999999],
            'unknown option id' => ['attrs.0.options.0.id', 999999],
            'non-integer id' => ['attrs.0.id', 'abc'],
            'null id' => ['attrs.0.id', null],
            'attrs not an array' => ['attrs', 'abc'],
            'attr not an array' => ['attrs.0', 'abc'],
            'options not an array' => ['attrs.0.options', 'abc'],
            'blank attr name' => ['attrs.0.name', '   '],
            'blank option name' => ['attrs.0.options.0.name', ''],
            'attr name too long' => ['attrs.0.name', str_repeat('a', 256)],
            'option name too long' => ['attrs.0.options.0.name', str_repeat('a', 256)],
        ];
    }

    // ทดสอบชื่อซ้ำ
    #[DataProvider('duplicateNameProvider')]
    public function test_duplicate_name_is_rejected(string $path, string $name): void
    {
        $group = $this->createFilterGroup();
        $payload = $this->payload($group);
        $items = Arr::get($payload, $path);
        $items[] = ['name' => $name, 'options' => []];
        Arr::set($payload, $path, $items);

        $this->assertRejectedWithoutChanges($group, $payload, $path.'.'.array_key_last($items).'.name');
    }

    public static function duplicateNameProvider(): array
    {
        return [
            'attr' => ['attrs', 'Core'],
            'attr in another case' => ['attrs', 'cORE'],
            'attr with spaces' => ['attrs', ' core '],
            'numeric option' => ['attrs.0.options', '6'],
            'option in another case' => ['attrs.1.options', 'am5'],
        ];
    }

    #[DataProvider('itemPathProvider')]
    public function test_duplicate_id_is_rejected(string $path): void
    {
        $group = $this->createFilterGroup();
        $payload = $this->payload($group);
        $items = Arr::get($payload, $path);
        $items[] = ['name' => 'Another name'] + $items[0];
        Arr::set($payload, $path, $items);

        $this->assertRejectedWithoutChanges($group, $payload, "{$path}.0.id");
    }

    #[DataProvider('itemPathProvider')]
    public function test_id_from_another_group_is_rejected(string $path): void
    {
        $group = $this->createFilterGroup();
        $other = $this->createFilterGroup();
        $payload = $this->payload($group);
        Arr::set($payload, "{$path}.0.id", Arr::get($this->payload($other), "{$path}.0.id"));

        $this->assertRejectedWithoutChanges($group, $payload, "{$path}.0.id");
    }

    public static function itemPathProvider(): array
    {
        return [
            'attr' => ['attrs'],
            'option' => ['attrs.0.options'],
        ];
    }

    public function test_option_id_under_another_attr_is_rejected(): void
    {
        $group = $this->createFilterGroup();
        $payload = $this->payload($group);
        $payload['attrs'][1]['options'][] = array_pop($payload['attrs'][0]['options']);

        $this->assertRejectedWithoutChanges($group, $payload, 'attrs.1.options.1.id');
    }

    public function test_existing_option_id_under_new_attr_is_rejected(): void
    {
        $group = $this->createFilterGroup();
        $payload = $this->payload($group);
        unset($payload['attrs'][0]['id']);

        $this->assertRejectedWithoutChanges($group, $payload, 'attrs.0.options.0.id');
    }

    public function test_deleted_id_is_rejected(): void
    {
        $group = $this->createFilterGroup();
        $payload = $this->payload($group);
        $this->putJson("/api/filter-groups/{$group->id}", ['attrs' => []])->assertStatus(200);

        $this->assertRejectedWithoutChanges($group, $payload, 'attrs.0.id');
    }

    // ทดสอบ unauthenticated
    public function test_unauthenticated_user_cannot_access_filter_groups(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/filter-groups')->assertStatus(401);
        $this->getJson('/api/filter-groups/1')->assertStatus(401);
        $this->putJson('/api/filter-groups/1', ['attrs' => []])->assertStatus(401);
    }
}
