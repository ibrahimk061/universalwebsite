<?php

namespace Tests\Feature\Content;

use App\Domain\Content\Enums\PageStatus;
use App\Domain\Content\Exceptions\PageRuleViolation;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Services\BlogPostService;
use App\Domain\Identity\Enums\StaffRole;
use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Filament\Resources\BlogPosts\Pages\CreateBlogPost;
use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class BlogPostTest extends TestCase
{
    use RefreshDatabase;

    private BlogPostService $posts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['store.storefront_url' => 'https://shop.example']);
        $this->posts = app(BlogPostService::class);
        Filament::setCurrentPanel('admin');
    }

    private function signIn(StaffRole $role): User
    {
        $user = User::factory()->staff($role)->create();
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($user);

        return $user;
    }

    public function test_only_published_posts_whose_time_has_come_are_public(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 25)->setTime(6, 0));
        $live = $this->posts->create(['title' => 'Choosing a baby stroller', 'status' => 'published', 'excerpt' => 'What to check', 'body_html' => '<p>'.str_repeat('word ', 450).'</p><script>alert(1)</script>']);
        $this->posts->create(['title' => 'Old news', 'status' => 'published', 'published_at' => now()->subDays(3)]);
        $this->posts->create(['title' => 'Coming soon', 'status' => 'published', 'published_at' => now()->addDay()]);
        $this->posts->create(['title' => 'Draft idea']);

        $this->assertNotNull($live->published_at);
        $this->getJson('/api/v1/blog')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.slug', 'choosing-a-baby-stroller')
            ->assertJsonPath('data.0.url', '/blog/choosing-a-baby-stroller/')
            ->assertJsonPath('data.1.slug', 'old-news');

        $body = $this->getJson('/api/v1/blog/choosing-a-baby-stroller')->assertOk()
            ->assertJsonPath('data.seo.description', 'What to check')
            ->assertJsonPath('data.seo.canonical', 'https://shop.example/blog/choosing-a-baby-stroller/')
            ->assertJsonPath('data.reading_minutes', 3)
            ->json('data.body_html');
        $this->assertStringNotContainsString('<script', $body);

        $this->getJson('/api/v1/blog/coming-soon')->assertNotFound();
        $this->getJson('/api/v1/blog/draft-idea')->assertNotFound();

        $urls = collect($this->getJson('/api/v1/sitemap')->json('data.posts'))->pluck('url')->all();
        $this->assertSame(['/blog/choosing-a-baby-stroller/', '/blog/old-news/'], $urls);

        // The scheduled post appears once its time passes.
        $this->travel(2)->days();
        $this->getJson('/api/v1/blog/coming-soon')->assertOk();
    }

    public function test_slug_rename_leaves_a_301_and_duplicates_are_refused(): void
    {
        $post = $this->posts->create(['title' => 'Bath time tips', 'status' => 'published']);
        try {
            $this->posts->create(['title' => 'Bath time tips']);
            $this->fail('Duplicate slug should be refused');
        } catch (PageRuleViolation $e) {
            $this->assertSame('slug', $e->field);
        }

        $this->posts->update($post, ['slug' => 'baby-bath-tips']);
        $this->getJson('/api/v1/resolve?path=/blog/bath-time-tips/')->assertOk()
            ->assertJsonPath('data.type', 'redirect')
            ->assertJsonPath('data.redirect_to', '/blog/baby-bath-tips/');

        // A new post at the old URL makes it live again; deleting removes redirects to it.
        $this->posts->create(['title' => 'Bath time tips']);
        $this->getJson('/api/v1/resolve?path=/blog/bath-time-tips/')->assertNotFound();
        $this->posts->delete($post->fresh());
        $this->getJson('/api/v1/blog/baby-bath-tips')->assertNotFound();
    }

    public function test_content_editor_writes_posts_in_admin_and_other_staff_cannot(): void
    {
        $this->signIn(StaffRole::ContentEditor);
        $this->get(BlogPostResource::getUrl('index'))->assertOk();

        Livewire::test(CreateBlogPost::class)
            ->fillForm([
                'title' => 'Newborn checklist',
                'status' => 'published',
                'author_name' => 'Store team',
                'body_html' => '<p>Things to buy</p>',
                'faqs' => [['question' => 'When to start?', 'answer_html' => '<p>Early</p>', 'is_active' => true]],
                'seo' => ['meta_title' => 'Newborn checklist | Store'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $post = BlogPost::query()->where('slug', 'newborn-checklist')->sole();
        $this->assertSame(PageStatus::Published, $post->status);
        $this->assertSame('When to start?', $post->faqs()->value('question'));
        $this->getJson('/api/v1/blog/newborn-checklist')->assertOk()
            ->assertJsonPath('data.seo.title', 'Newborn checklist | Store')
            ->assertJsonPath('data.faqs.0.question', 'When to start?')
            ->assertJsonPath('data.author_name', 'Store team');

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->fillForm(['status' => 'draft'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->getJson('/api/v1/blog/newborn-checklist')->assertNotFound();
        $this->assertTrue(Activity::query()->where('log_name', 'content')->where('subject_type', 'blog_post')->exists());

        $this->signIn(StaffRole::OrderSupport);
        $this->get(BlogPostResource::getUrl('index'))->assertForbidden();
    }
}
