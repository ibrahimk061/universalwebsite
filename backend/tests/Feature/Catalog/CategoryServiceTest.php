<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Exceptions\CategoryRuleViolation;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Routing\Models\Redirect;
use App\Domain\Routing\Models\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private CategoryService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(CategoryService::class);
    }

    /**
     * @return array{0: Category, 1: Category, 2: Category}
     */
    private function threeLevels(): array
    {
        $baby = $this->service->create(['name' => 'Baby']);
        $clothing = $this->service->create(['name' => 'Clothing', 'parent_id' => $baby->id]);
        $rompers = $this->service->create(['name' => 'Rompers', 'parent_id' => $clothing->id]);

        return [$baby, $clothing, $rompers];
    }

    private function assertViolation(string $field, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected a CategoryRuleViolation');
        } catch (CategoryRuleViolation $e) {
            $this->assertSame($field, $e->field, $e->getMessage());
        }
    }

    public function test_three_levels_get_depth_and_full_paths(): void
    {
        [$baby, $clothing, $rompers] = $this->threeLevels();

        $this->assertSame([1, 'baby'], [$baby->depth, $baby->path]);
        $this->assertSame([2, 'baby/clothing'], [$clothing->depth, $clothing->path]);
        $this->assertSame([3, 'baby/clothing/rompers'], [$rompers->depth, $rompers->path]);
        $this->assertSame('/baby/clothing/rompers/', $rompers->url());
    }

    public function test_a_fourth_level_is_rejected(): void
    {
        [, , $rompers] = $this->threeLevels();

        $this->assertViolation('parent_id', fn () => $this->service->create(['name' => 'Too deep', 'parent_id' => $rompers->id]));
    }

    public function test_moving_a_subtree_deeper_than_three_levels_is_rejected(): void
    {
        [, $clothing] = $this->threeLevels();
        $toys = $this->service->create(['name' => 'Toys']);
        $soft = $this->service->create(['name' => 'Soft toys', 'parent_id' => $toys->id]);

        // clothing has one level below it; under "soft toys" (depth 2) it would reach depth 4.
        $this->assertViolation('parent_id', fn () => $this->service->update($clothing, ['parent_id' => $soft->id]));
        $this->assertSame('baby/clothing', $clothing->fresh()->path);
    }

    public function test_a_category_cannot_move_inside_its_own_subtree(): void
    {
        [$baby, $clothing] = $this->threeLevels();

        $this->assertViolation('parent_id', fn () => $this->service->update($baby, ['parent_id' => $clothing->id]));
    }

    public function test_top_level_slugs_share_the_root_namespace_and_reserved_words_are_blocked(): void
    {
        $baby = $this->service->create(['name' => 'Baby']);
        $this->assertTrue(Slug::query()->whereKey('baby')->where('sluggable_type', 'category')->where('sluggable_id', $baby->id)->exists());

        $this->assertViolation('slug', fn () => $this->service->create(['name' => 'Cart', 'slug' => 'cart']));

        // Another owner (e.g. a product) already holds the root slug.
        Slug::query()->create(['slug' => 'gift-sets', 'sluggable_type' => 'product', 'sluggable_id' => 99]);
        $this->assertViolation('slug', fn () => $this->service->create(['name' => 'Gift sets']));
    }

    public function test_sub_category_slugs_are_unique_only_within_their_parent(): void
    {
        $baby = $this->service->create(['name' => 'Baby']);
        $mother = $this->service->create(['name' => 'Mother']);
        $this->service->create(['name' => 'Clothing', 'parent_id' => $baby->id]);

        $this->assertSame('mother/clothing', $this->service->create(['name' => 'Clothing', 'parent_id' => $mother->id])->path);
        $this->assertViolation('slug', fn () => $this->service->create(['name' => 'Clothing', 'parent_id' => $baby->id]));
        // Sub-category slugs do not use the root namespace.
        $this->assertFalse(Slug::query()->whereKey('clothing')->exists());
    }

    public function test_changing_a_slug_rebuilds_descendant_paths_and_adds_301s(): void
    {
        [$baby, $clothing, $rompers] = $this->threeLevels();

        $this->service->update($baby, ['slug' => 'baby-care']);

        $this->assertSame('baby-care/clothing', $clothing->fresh()->path);
        $this->assertSame('baby-care/clothing/rompers', $rompers->fresh()->path);
        $this->assertSame([
            'baby' => 'baby-care',
            'baby/clothing' => 'baby-care/clothing',
            'baby/clothing/rompers' => 'baby-care/clothing/rompers',
        ], Redirect::query()->orderBy('from_path')->pluck('to_path', 'from_path')->all());
        $this->assertTrue(Slug::query()->whereKey('baby-care')->exists());
        $this->assertFalse(Slug::query()->whereKey('baby')->exists());
    }

    public function test_renaming_twice_collapses_redirect_chains(): void
    {
        $baby = $this->service->create(['name' => 'Baby']);
        $this->service->update($baby, ['slug' => 'babies']);
        $this->service->update($baby, ['slug' => 'baby-shop']);

        $this->assertSame([
            'babies' => 'baby-shop',
            'baby' => 'baby-shop',
        ], Redirect::query()->orderBy('from_path')->pluck('to_path', 'from_path')->all());
    }

    public function test_changing_the_name_alone_keeps_the_url(): void
    {
        $baby = $this->service->create(['name' => 'Baby']);
        $this->service->update($baby, ['name' => 'Baby & Toddler']);

        $this->assertSame('baby', $baby->fresh()->path);
        $this->assertSame(0, Redirect::query()->count());
    }

    public function test_reusing_an_old_url_removes_its_redirect(): void
    {
        $baby = $this->service->create(['name' => 'Baby']);
        $this->service->update($baby, ['slug' => 'babies']);
        $this->service->create(['name' => 'Baby']);

        $this->assertFalse(Redirect::query()->where('from_path', 'baby')->exists());
    }

    public function test_moving_between_root_and_child_updates_the_root_namespace(): void
    {
        $baby = $this->service->create(['name' => 'Baby']);
        $toys = $this->service->create(['name' => 'Toys']);

        $this->service->update($toys, ['parent_id' => $baby->id]);
        $this->assertFalse(Slug::query()->whereKey('toys')->exists());
        $this->assertSame('baby/toys', $toys->fresh()->path);

        $this->service->update($toys->fresh(), ['parent_id' => null]);
        $this->assertTrue(Slug::query()->whereKey('toys')->exists());
        $this->assertSame('toys', Redirect::query()->where('from_path', 'baby/toys')->value('to_path'));
    }

    public function test_bengali_names_get_a_transliterated_slug_and_symbol_only_names_need_one(): void
    {
        $this->assertSame('sisur-posak', $this->service->create(['name' => 'শিশুর পোশাক'])->path);

        $this->assertViolation('slug', fn () => $this->service->create(['name' => '★★★']));
        $this->assertSame('stars', $this->service->create(['name' => '★★★', 'slug' => 'stars'])->path);
    }

    public function test_invalid_slug_format_is_rejected(): void
    {
        $this->assertViolation('slug', fn () => $this->service->create(['name' => 'X', 'slug' => 'Bad Slug!']));
    }

    public function test_delete_requires_no_children_and_frees_the_url(): void
    {
        [$baby, $clothing, $rompers] = $this->threeLevels();
        $this->service->update($baby, ['slug' => 'babies']);

        $this->assertViolation('parent_id', fn () => $this->service->delete($baby->fresh()));

        $this->service->delete($rompers->fresh());
        $this->service->delete($clothing->fresh());
        $this->service->delete($baby->fresh());

        $this->assertSame(0, Category::query()->count());
        $this->assertSame(0, Slug::query()->count());
        $this->assertSame(0, Redirect::query()->count());
    }

    public function test_depth_and_path_cannot_be_mass_assigned(): void
    {
        $baby = $this->service->create(['name' => 'Baby', 'depth' => 3, 'path' => 'evil/path']);

        $this->assertSame([1, 'baby'], [$baby->depth, $baby->path]);
    }

    public function test_rich_text_is_sanitised_on_save(): void
    {
        $baby = $this->service->create([
            'name' => 'Baby',
            'intro_html' => '<p>Soft <script>alert(1)</script>cotton</p>',
            'bottom_content_html' => '<p></p>',
        ]);

        $this->assertSame('<p>Soft cotton</p>', $baby->intro_html);
        $this->assertNull($baby->bottom_content_html);
    }
}
