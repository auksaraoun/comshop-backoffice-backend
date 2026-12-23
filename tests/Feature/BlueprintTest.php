<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\BlueprintProductAttrGroup;
use App\Models\ProductType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BlueprintTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = [
        'blueprint_product_attr_groups',
        'blueprint_product_attr_titles',
        'blueprint_product_attrs',
        'blueprint_product_attr_options',
    ];

    private AdminUser $authUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->authUser = AdminUser::factory()->create();
        $this->actingAs($this->authUser, 'web');
    }

    /**
     * One title with a select attr (Black, White) and a text attr.
     */
    private function createBlueprint(): BlueprintProductAttrGroup
    {
        $group = ProductType::factory()->create()->blueprintProductAttrGroup()->create();
        $title = $group->titles()->create(['name' => 'Product Details']);
        $color = $title->attrs()->create(['name' => 'Color', 'type' => 'select']);
        $color->options()->create(['name' => 'Black']);
        $color->options()->create(['name' => 'White']);
        $title->attrs()->create(['name' => 'Material', 'type' => 'text']);

        return $group->load('titles.attrs.options');
    }

    /**
     * A PUT payload describing the current state of the group.
     */
    private function payload(BlueprintProductAttrGroup $group): array
    {
        return [
            'product_type_id' => $group->product_type_id,
            'titles' => $group->titles->map(fn ($title) => [
                'id' => $title->id,
                'name' => $title->name,
                'attrs' => $title->attrs->map(fn ($attr) => [
                    'id' => $attr->id,
                    'name' => $attr->name,
                    'type' => $attr->type,
                    'options' => $attr->options->map->only(['id', 'name'])->all(),
                ])->all(),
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

    private function assertRejectedWithoutChanges(BlueprintProductAttrGroup $group, array $payload, string $errorKey): void
    {
        // A valid change that must not be persisted either.
        if (isset($payload['titles'][0]['name'])) {
            $payload['titles'][0]['name'] = 'Should not be saved';
        }

        $before = $this->snapshot();

        $response = $this->putJson("/api/blueprints/{$group->id}", $payload);

        $response->assertStatus(422)->assertJsonPath('success', false);
        $this->assertArrayHasKey($errorKey, $response->json('errors'));
        $this->assertSame($before, $this->snapshot());
    }

    // ทดสอบ index
    public function test_can_fetch_blueprints_of_active_product_types(): void
    {
        $active = $this->createBlueprint();
        $deleted = $this->createBlueprint();
        $deleted->productType->delete();

        $response = $this->getJson('/api/blueprints');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.titles.0.attrs.0.options.0.name', 'Black')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => ['id', 'product_type_id', 'product_type_name', 'titles', 'created_at', 'updated_at'],
                ],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ]);
    }

    public function test_can_paginate_blueprints(): void
    {
        $this->createBlueprint();
        $second = $this->createBlueprint();

        $this->getJson('/api/blueprints?per_page=1&page=2')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('meta.last_page', 2);
    }

    // ทดสอบ show
    public function test_can_fetch_single_blueprint(): void
    {
        $group = $this->createBlueprint();

        $this->getJson("/api/blueprints/{$group->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $group->id)
            ->assertJsonPath('data.product_type_id', $group->product_type_id)
            ->assertJsonPath('data.product_type_name', $group->productType->name)
            ->assertJsonPath('data.titles', $this->payload($group)['titles']);
    }

    // ทดสอบ 404
    public function test_returns_404_when_blueprint_not_found(): void
    {
        $this->getJson('/api/blueprints/999999')->assertStatus(404)->assertJsonPath('success', false);
        $this->putJson('/api/blueprints/999999', ['titles' => []])->assertStatus(404);
        $this->getJson('/api/blueprints/abc')->assertStatus(404);
    }

    public function test_returns_404_when_product_type_is_deleted(): void
    {
        $group = $this->createBlueprint();
        $group->productType->delete();
        $before = $this->snapshot();

        $this->getJson("/api/blueprints/{$group->id}")->assertStatus(404);
        $this->putJson("/api/blueprints/{$group->id}", ['titles' => []])->assertStatus(404);

        $this->assertSame($before, $this->snapshot());
    }

    // ทดสอบ update
    public function test_can_create_nested_items(): void
    {
        $group = ProductType::factory()->create()->blueprintProductAttrGroup()->create();

        $response = $this->putJson("/api/blueprints/{$group->id}", [
            'titles' => [[
                'name' => 'Memory',
                'attrs' => [
                    ['name' => 'Type', 'type' => 'select', 'options' => [['name' => 'DDR4'], ['name' => 'DDR5']]],
                    ['name' => 'Note', 'type' => 'text', 'options' => []],
                ],
            ]],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.titles.0.name', 'Memory')
            ->assertJsonPath('data.titles.0.attrs.0.type', 'select')
            ->assertJsonPath('data.titles.0.attrs.0.options.1.name', 'DDR5')
            ->assertJsonPath('data.titles.0.attrs.1.type', 'text')
            ->assertJsonPath('data.titles.0.attrs.1.options', []);

        $this->assertDatabaseCount('blueprint_product_attr_groups', 1);
        $this->assertDatabaseHas('blueprint_product_attr_titles', ['name' => 'Memory', 'group_id' => $group->id]);
        $this->assertDatabaseCount('blueprint_product_attrs', 2);
        $this->assertDatabaseCount('blueprint_product_attr_options', 2);
    }

    public function test_can_update_existing_items_and_add_new_ones(): void
    {
        $group = $this->createBlueprint();
        $other = $this->createBlueprint();
        $payload = $this->payload($group);

        $payload['titles'][0]['name'] = 'Details';
        $payload['titles'][0]['attrs'][0]['name'] = 'Colour';
        $payload['titles'][0]['attrs'][0]['options'][0]['name'] = 'Jet Black';
        $payload['titles'][0]['attrs'][0]['options'][] = ['name' => 'Red'];
        $payload['titles'][0]['attrs'][] = ['name' => 'Weight', 'type' => 'text', 'options' => []];
        $payload['titles'][] = ['name' => 'Warranty', 'attrs' => []];

        $response = $this->putJson("/api/blueprints/{$group->id}", $payload)->assertStatus(200);

        // Fill in the generated IDs; everything else must match the payload, with existing IDs preserved.
        $payload['titles'][0]['attrs'][0]['options'][2]['id'] = $response->json('data.titles.0.attrs.0.options.2.id');
        $payload['titles'][0]['attrs'][2]['id'] = $response->json('data.titles.0.attrs.2.id');
        $payload['titles'][1]['id'] = $response->json('data.titles.1.id');
        $this->assertEquals($payload['titles'], $response->json('data.titles'));

        $this->getJson("/api/blueprints/{$group->id}")->assertJsonPath('data.titles', $response->json('data.titles'));
        $this->getJson("/api/blueprints/{$other->id}")->assertJsonPath('data.titles', $this->payload($other)['titles']);
    }

    // ทดสอบลบรายการที่ไม่ได้ส่งมา
    public function test_omitted_title_is_deleted_with_descendants(): void
    {
        $group = $this->createBlueprint();
        $title = $group->titles[0];

        $this->putJson("/api/blueprints/{$group->id}", [
            'titles' => [['name' => 'Replacement', 'attrs' => []]],
        ])->assertStatus(200)->assertJsonCount(1, 'data.titles');

        $this->assertDatabaseMissing('blueprint_product_attr_titles', ['id' => $title->id]);
        $this->assertDatabaseCount('blueprint_product_attr_titles', 1);
        $this->assertDatabaseCount('blueprint_product_attrs', 0);
        $this->assertDatabaseCount('blueprint_product_attr_options', 0);
    }

    public function test_omitted_attr_is_deleted_with_options(): void
    {
        $group = $this->createBlueprint();
        [$color, $material] = $group->titles[0]->attrs->all();
        $payload = $this->payload($group);
        $payload['titles'][0]['attrs'] = [$payload['titles'][0]['attrs'][1]];

        $this->putJson("/api/blueprints/{$group->id}", $payload)->assertStatus(200);

        $this->assertDatabaseMissing('blueprint_product_attrs', ['id' => $color->id]);
        $this->assertDatabaseHas('blueprint_product_attrs', ['id' => $material->id]);
        $this->assertDatabaseCount('blueprint_product_attr_options', 0);
    }

    public function test_omitted_option_is_deleted(): void
    {
        $group = $this->createBlueprint();
        [$black, $white] = $group->titles[0]->attrs[0]->options->all();
        $payload = $this->payload($group);
        $payload['titles'][0]['attrs'][0]['options'] = [['id' => $white->id, 'name' => 'White']];

        $this->putJson("/api/blueprints/{$group->id}", $payload)->assertStatus(200);

        $this->assertDatabaseMissing('blueprint_product_attr_options', ['id' => $black->id]);
        $this->assertDatabaseHas('blueprint_product_attr_options', ['id' => $white->id]);
    }

    public function test_changing_select_to_text_deletes_options(): void
    {
        $group = $this->createBlueprint();
        $color = $group->titles[0]->attrs[0];
        $payload = $this->payload($group);
        $payload['titles'][0]['attrs'][0]['type'] = 'text';
        $payload['titles'][0]['attrs'][0]['options'] = [];

        $this->putJson("/api/blueprints/{$group->id}", $payload)->assertStatus(200);

        $this->assertDatabaseHas('blueprint_product_attrs', ['id' => $color->id, 'type' => 'text']);
        $this->assertDatabaseCount('blueprint_product_attr_options', 0);
    }

    // ทดสอบ array ว่าง
    #[DataProvider('emptyArrayProvider')]
    public function test_empty_array_removes_all_items_at_that_level(string $path, int $titles, int $attrs): void
    {
        $group = $this->createBlueprint();
        $payload = $this->payload($group);
        Arr::set($payload, $path, []);

        $this->putJson("/api/blueprints/{$group->id}", $payload)
            ->assertStatus(200)
            ->assertJsonPath("data.{$path}", []);

        $this->assertDatabaseHas('blueprint_product_attr_groups', ['id' => $group->id]);
        $this->assertDatabaseCount('blueprint_product_attr_titles', $titles);
        $this->assertDatabaseCount('blueprint_product_attrs', $attrs);
        $this->assertDatabaseCount('blueprint_product_attr_options', 0);
    }

    public static function emptyArrayProvider(): array
    {
        return [
            'titles' => ['titles', 0, 0],
            'attrs' => ['titles.0.attrs', 1, 0],
            'options' => ['titles.0.attrs.0.options', 1, 2],
        ];
    }

    // ทดสอบ validation fail
    #[DataProvider('missingArrayProvider')]
    public function test_missing_array_key_is_rejected(string $path): void
    {
        $group = $this->createBlueprint();
        $payload = $this->payload($group);
        Arr::forget($payload, $path);

        $this->assertRejectedWithoutChanges($group, $payload, $path);
    }

    public static function missingArrayProvider(): array
    {
        return [
            'titles' => ['titles'],
            'attrs' => ['titles.0.attrs'],
            'options' => ['titles.0.attrs.0.options'],
            'options of text attr' => ['titles.0.attrs.1.options'],
        ];
    }

    #[DataProvider('invalidValueProvider')]
    public function test_invalid_value_is_rejected(string $path, mixed $value, ?string $errorKey = null): void
    {
        $group = $this->createBlueprint();
        $payload = $this->payload($group);
        Arr::set($payload, $path, $value);

        $this->assertRejectedWithoutChanges($group, $payload, $errorKey ?? $path);
    }

    public static function invalidValueProvider(): array
    {
        return [
            'unknown title id' => ['titles.0.id', 999999],
            'unknown attr id' => ['titles.0.attrs.0.id', 999999],
            'unknown option id' => ['titles.0.attrs.0.options.0.id', 999999],
            'non-integer id' => ['titles.0.id', 'abc'],
            'null id' => ['titles.0.id', null],
            'type option' => ['titles.0.attrs.0.type', 'option'],
            'type null' => ['titles.0.attrs.0.type', null],
            'text attr with options' => ['titles.0.attrs.1.options', [['name' => 'Steel']]],
            'select to text keeping options' => ['titles.0.attrs.0.type', 'text', 'titles.0.attrs.0.options'],
            'titles not an array' => ['titles', 'abc'],
            'blank option name' => ['titles.0.attrs.0.options.0.name', ''],
            'mismatched product type' => ['product_type_id', 999999],
        ];
    }

    #[DataProvider('itemPathProvider')]
    public function test_duplicate_id_is_rejected(string $path): void
    {
        $group = $this->createBlueprint();
        $payload = $this->payload($group);
        $items = Arr::get($payload, $path);
        $items[] = $items[0];
        Arr::set($payload, $path, $items);

        $this->assertRejectedWithoutChanges($group, $payload, "{$path}.0.id");
    }

    #[DataProvider('itemPathProvider')]
    public function test_id_from_another_group_is_rejected(string $path): void
    {
        $group = $this->createBlueprint();
        $other = $this->createBlueprint();
        $payload = $this->payload($group);
        Arr::set($payload, "{$path}.0.id", Arr::get($this->payload($other), "{$path}.0.id"));

        $this->assertRejectedWithoutChanges($group, $payload, "{$path}.0.id");
    }

    public static function itemPathProvider(): array
    {
        return [
            'title' => ['titles'],
            'attr' => ['titles.0.attrs'],
            'option' => ['titles.0.attrs.0.options'],
        ];
    }

    public function test_attr_id_under_another_title_is_rejected(): void
    {
        $group = $this->createBlueprint();
        $group->titles()->create(['name' => 'Second']);
        $payload = $this->payload($group->load('titles.attrs.options'));
        $payload['titles'][1]['attrs'][] = array_pop($payload['titles'][0]['attrs']);

        $this->assertRejectedWithoutChanges($group, $payload, 'titles.1.attrs.0.id');
    }

    public function test_option_id_under_another_attr_is_rejected(): void
    {
        $group = $this->createBlueprint();
        $group->titles[0]->attrs()->create(['name' => 'Accent', 'type' => 'select']);
        $payload = $this->payload($group->load('titles.attrs.options'));
        $payload['titles'][0]['attrs'][2]['options'][] = array_pop($payload['titles'][0]['attrs'][0]['options']);

        $this->assertRejectedWithoutChanges($group, $payload, 'titles.0.attrs.2.options.0.id');
    }

    public function test_existing_child_id_under_new_parent_is_rejected(): void
    {
        $group = $this->createBlueprint();
        $payload = $this->payload($group);
        unset($payload['titles'][0]['id']);

        $this->assertRejectedWithoutChanges($group, $payload, 'titles.0.attrs.0.id');
    }

    public function test_deleted_id_is_rejected(): void
    {
        $group = $this->createBlueprint();
        $payload = $this->payload($group);
        $this->putJson("/api/blueprints/{$group->id}", ['titles' => []])->assertStatus(200);

        $this->assertRejectedWithoutChanges($group, $payload, 'titles.0.id');
    }

    // ทดสอบ unauthenticated
    public function test_unauthenticated_user_cannot_access_blueprints(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/blueprints')->assertStatus(401);
        $this->getJson('/api/blueprints/1')->assertStatus(401);
        $this->putJson('/api/blueprints/1', ['titles' => []])->assertStatus(401);
    }
}
