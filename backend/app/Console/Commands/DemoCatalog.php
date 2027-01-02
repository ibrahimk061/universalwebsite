<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Media\Models\MediaFolder;
use App\Domain\Media\Services\MediaService;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Adds a small demo catalogue (categories + 10 products with placeholder
 * images) so a fresh staging store has something to show. Everything goes
 * through the normal services (slugs, rules, activity log) as the first
 * Owner. Products are clearly marked as demo; prices are placeholders, not
 * real prices. Safe to run twice: it stops if demo products already exist.
 *
 * Hide them later with --remove: archives the products whose code starts
 * with DEMO- (nothing else is touched).
 *
 * --list=mishtuki-50 adds the owner's 50-product test list
 * (database/data/demo-mishtuki-50.csv, 2027-01-02) the same way: codes
 * DEMO-<sku>, placeholder photos and demo prices, so --remove hides them too.
 */
class DemoCatalog extends Command
{
    protected $signature = 'store:demo-catalog
        {--list= : Add a larger demo list instead: "mishtuki-50" (50 products in 10 categories, from the owner\'s list)}
        {--remove : Archive the demo products (hide them from the shop)}';

    protected $description = 'Add (or remove) a demo catalogue of categories and 10 products for staging';

    public const CODE_PREFIX = 'DEMO-';

    private const FOLDER = 'Demo products';

    /** --list value => CSV in database/data (columns category,subcategory,name,sku,price_taka). */
    public const LISTS = ['mishtuki-50' => 'demo-mishtuki-50.csv'];

    /** Placeholder photo colours, one per category of a list (cycled). */
    private const LIST_COLOURS = [[244, 194, 194], [190, 214, 240], [205, 232, 210], [253, 230, 168], [230, 210, 245]];

    /** name => parent name (null = top level) */
    private const CATEGORIES = [
        'Baby' => null,
        'Clothing' => 'Baby',
        'Bath & Care' => 'Baby',
        'Feeding' => 'Baby',
        'Toys' => null,
        'Mother' => null,
    ];

    /** [name, category, regular price (taka), sale price or null, colour] */
    private const PRODUCTS = [
        ['Demo Cotton Romper', 'Clothing', 650, 550, [244, 194, 194]],
        ['Demo Knitted Baby Cap', 'Clothing', 350, null, [190, 214, 240]],
        ['Demo Muslin Swaddle', 'Clothing', 480, 420, [205, 232, 210]],
        ['Demo Hooded Bath Towel', 'Bath & Care', 720, null, [253, 230, 168]],
        ['Demo Baby Wash Cloth Set', 'Bath & Care', 300, 260, [230, 210, 245]],
        ['Demo Feeding Bottle', 'Feeding', 450, null, [200, 225, 250]],
        ['Demo Silicone Bib', 'Feeding', 280, 240, [250, 210, 190]],
        ['Demo Plush Bunny Toy', 'Toys', 520, null, [245, 200, 220]],
        ['Demo Stacking Rings Toy', 'Toys', 390, 350, [210, 240, 220]],
        ['Demo Nursing Pillow Cover', 'Mother', 890, null, [225, 215, 200]],
    ];

    public function handle(CategoryService $categories, ProductService $products, MediaService $media): int
    {
        $owner = User::query()->role(StaffRole::Owner->value)->where('is_active', true)->orderBy('id')->first();
        if ($owner === null) {
            $this->error('No active Owner account. Run store:create-owner first.');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            return $this->remove($owner, $products);
        }
        $list = $this->option('list');
        if ($list !== null) {
            return $this->addList((string) $list, $owner, $categories, $products, $media);
        }

        return $this->add($owner, $categories, $products, $media);
    }

    private function addList(string $list, User $owner, CategoryService $categories, ProductService $products, MediaService $media): int
    {
        if (! array_key_exists($list, self::LISTS)) {
            $this->error('Unknown list. Available: '.implode(', ', array_keys(self::LISTS)).'.');

            return self::FAILURE;
        }
        $rows = $this->readList(database_path('data/'.self::LISTS[$list]));

        $categoryIds = [];
        $subIds = [];
        $colours = [];
        foreach ($rows as $row) {
            $name = $row['category'];
            if (! isset($categoryIds[$name])) {
                $categoryIds[$name] = Category::query()->where('name', $name)->whereNull('parent_id')->value('id')
                    ?? $categories->create(['name' => $name, 'parent_id' => null])->id;
                $colours[$name] = self::LIST_COLOURS[count($colours) % count(self::LIST_COLOURS)];
            }
            $key = $name.' / '.$row['subcategory'];
            if ($row['subcategory'] !== '' && ! isset($subIds[$key])) {
                $subIds[$key] = Category::query()->where('name', $row['subcategory'])->where('parent_id', $categoryIds[$name])->value('id')
                    ?? $categories->create(['name' => $row['subcategory'], 'parent_id' => $categoryIds[$name]])->id;
            }
        }
        $this->info(count($categoryIds).' categories and '.count($subIds).' sub-categories ready.');

        $folder = MediaFolder::query()->where('name', self::FOLDER)->whereNull('parent_id')->first()
            ?? $media->createFolder(self::FOLDER, null);
        $canDraw = function_exists('imagecreatetruecolor');
        if (! $canDraw) {
            $this->warn('PHP GD is not available: products are added without images.');
        }

        $added = 0;
        $skipped = 0;
        foreach ($rows as $i => $row) {
            $code = self::CODE_PREFIX.$row['sku'];
            // Safe to run again: products already added (by code) are skipped.
            if (Product::query()->where('product_code', $code)->exists()) {
                $skipped++;

                continue;
            }
            $images = [];
            if ($canDraw) {
                $path = $this->drawImage($row['name'], $colours[$row['category']], $i);
                $item = $media->registerUpload($path, Str::slug($row['name']).'.png', $folder->id, $row['name'].' (demo photo)', $owner);
                $images = [['media_id' => $item->id, 'alt_text' => $row['name']]];
            }
            $products->create([
                'type' => 'simple',
                'status' => 'active',
                'name' => $row['name'],
                'product_code' => $code,
                // In the sub-category (its page) and the main category (its listing).
                'category_ids' => array_values(array_filter([$categoryIds[$row['category']], $subIds[$row['category'].' / '.$row['subcategory']] ?? null])),
                'primary_category_id' => $subIds[$row['category'].' / '.$row['subcategory']] ?? $categoryIds[$row['category']],
                'is_featured' => $i % 10 === 0,
                'short_description' => 'Demo product for testing the store. Replace it with a real product before launch.',
                'description_html' => '<p>This is a demo product added for testing. Its photo and price are placeholders, not real product information.</p>',
                'variant' => ['regular_price' => $row['price'] * 100, 'sale_price' => null],
                'images' => $images,
            ], $owner);
            $added++;
        }
        $this->info("{$added} demo products added, {$skipped} already there. Hide them later with --remove.");

        return self::SUCCESS;
    }

    /** @return list<array{category: string, subcategory: string, name: string, sku: string, price: int}> */
    private function readList(string $file): array
    {
        $handle = fopen($file, 'r');
        if ($handle === false) {
            throw new \RuntimeException("Cannot read {$file}.");
        }
        $rows = [];
        fgetcsv($handle, escape: '');
        while (($cols = fgetcsv($handle, escape: '')) !== false) {
            if (count($cols) < 5 || trim((string) $cols[2]) === '') {
                continue;
            }
            $rows[] = ['category' => trim((string) $cols[0]), 'subcategory' => trim((string) $cols[1]), 'name' => trim((string) $cols[2]), 'sku' => strtoupper(trim((string) $cols[3])), 'price' => (int) $cols[4]];
        }
        fclose($handle);

        return $rows;
    }

    private function add(User $owner, CategoryService $categories, ProductService $products, MediaService $media): int
    {
        if (Product::query()->where('product_code', 'like', self::CODE_PREFIX.'%')->exists()) {
            $this->warn('Demo products already exist. Nothing added.');

            return self::SUCCESS;
        }

        $ids = [];
        foreach (self::CATEGORIES as $name => $parent) {
            $existing = Category::query()->where('name', $name)
                ->where('parent_id', $parent === null ? null : ($ids[$parent] ?? 0))->first();
            $ids[$name] = $existing?->id ?? $categories->create(['name' => $name, 'parent_id' => $parent === null ? null : $ids[$parent]])->id;
        }
        $this->info(count($ids).' categories ready.');

        $folder = MediaFolder::query()->where('name', self::FOLDER)->whereNull('parent_id')->first()
            ?? $media->createFolder(self::FOLDER, null);
        $canDraw = function_exists('imagecreatetruecolor');
        if (! $canDraw) {
            $this->warn('PHP GD is not available: products are added without images.');
        }

        $created = [];
        foreach (self::PRODUCTS as $i => [$name, $category, $regular, $sale, $colour]) {
            $images = [];
            if ($canDraw) {
                $path = $this->drawImage($name, $colour, $i);
                $item = $media->registerUpload($path, Str::slug($name).'.png', $folder->id, $name.' (demo photo)', $owner);
                $images = [['media_id' => $item->id, 'alt_text' => $name]];
            }
            $created[] = $products->create([
                'type' => 'simple',
                'status' => 'active',
                'name' => $name,
                'product_code' => self::CODE_PREFIX.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                'category_ids' => [$ids[$category]],
                'primary_category_id' => $ids[$category],
                'is_featured' => $i < 4,
                'short_description' => 'Demo product for testing the store. Replace it with a real product before launch.',
                'description_html' => '<p>This is a demo product added for testing. Its name, photo and price are placeholders, not real product information.</p>',
                'variant' => ['regular_price' => $regular * 100, 'sale_price' => $sale === null ? null : $sale * 100],
                'images' => $images,
            ], $owner);
        }

        // A few links so the Frequently bought together, up-sell and cross-sell boxes have something to show.
        $products->update($created[0], ['links' => ['fbt' => [$created[1]->id, $created[2]->id], 'upsell' => [$created[2]->id], 'cross_sell' => [$created[6]->id]]], $owner);
        $products->update($created[5], ['links' => ['fbt' => [$created[6]->id], 'cross_sell' => [$created[4]->id]]], $owner);

        $this->info(count($created).' demo products added (codes '.self::CODE_PREFIX.'01 to '.self::CODE_PREFIX.'10).');

        return self::SUCCESS;
    }

    /** Archives the demo products (the store has no hard delete for products). Categories are left for staff to tidy in the admin. */
    private function remove(User $owner, ProductService $products): int
    {
        $demo = Product::query()->where('product_code', 'like', self::CODE_PREFIX.'%')->get();
        foreach ($demo as $product) {
            $products->update($product, ['status' => 'archived'], $owner);
        }
        $this->info($demo->count().' demo products archived (hidden from the shop). Delete the demo categories in the admin if you do not need them.');

        return self::SUCCESS;
    }

    /** @param array{0: int, 1: int, 2: int} $rgb */
    private function drawImage(string $name, array $rgb, int $seed): string
    {
        $size = 800;
        $img = imagecreatetruecolor($size, $size);
        $bg = imagecolorallocate($img, ...$rgb);
        imagefill($img, 0, 0, $bg);
        $dark = imagecolorallocate($img, (int) ($rgb[0] * 0.55), (int) ($rgb[1] * 0.55), (int) ($rgb[2] * 0.55));
        $light = imagecolorallocate($img, min(255, $rgb[0] + 30), min(255, $rgb[1] + 30), min(255, $rgb[2] + 30));
        imagefilledellipse($img, 250 + ($seed * 37) % 300, 320, 420, 420, $light);
        imagefilledellipse($img, 560, 560 - ($seed * 23) % 200, 300, 300, $dark);
        $text = imagecolorallocate($img, 40, 40, 40);
        imagestring($img, 5, 30, 760, 'DEMO - '.Str::limit($name, 60, ''), $text);
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        $path = 'media/demo/'.Str::slug($name).'-'.Str::random(6).'.png';
        Storage::disk(MediaService::DISK)->put($path, $png, 'public');

        return $path;
    }
}
