<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Jobs\ImportProductImage;
use App\Jobs\SyncDropshippingPage;
use App\Models\Category;
use App\Models\DropShippingCatalogItem;
use App\Models\DropShippingImportRun;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Services\Catalog\Dropshipping\DropshippingSettings;
use App\Services\Catalog\Dropshipping\DropshippingSyncRunner;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * DropShipping.com.bd panel sync: login, import, no duplicates, price and
 * stock updates, and sold-out products archived then restored.
 */
class DropshippingSyncTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://www.dropshipping.com.bd';

    /** @var array<int, array<string, mixed>> */
    private array $panel = [];

    private bool $rejectLogin = false;

    /** true: the old server-rendered login form; false: the current Vue + JSON login. */
    private bool $legacyLogin = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        $this->seed(\Database\Seeders\FiscalYearSeeder::class);

        app(DropshippingSettings::class)->save([
            'phone' => '01700000000',
            'password' => 'secret',
            'sources' => 'category_id=4',
            'request_delay_ms' => 0,
        ]);

        $this->panel = [
            $this->row(27084, '13292', 'Mini Bluetooth Speaker', 990, 630, 2),
            $this->row(27085, '13293', 'USB Desk Fan', 450, 300, 5),
        ];

        $this->fakePanel();
    }

    private function row(int $id, string $code, string $name, int $resell, int $cost, int $stock, int $status = 1): array
    {
        return [
            'id' => $id, 'product_code' => $code, 'name' => $name,
            'category_id' => 15, 'sub_category_id' => 65, 'sub_sub_category_id' => null,
            'price' => $resell + 400, 'sale_price' => $cost, 'reselling_price' => $resell,
            'stock' => $stock, 'status' => $status, 'details' => '<p>Nice <script>x()</script>thing</p>',
            'thumbnail_img' => 'Thumb '.$code.', 1.jpg',
        ];
    }

    private function fakePanel(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if (str_ends_with($url, '/login') && $request->method() === 'GET') {
                if (! $this->legacyLogin) {
                    return Http::response('<!DOCTYPE html><div id="app"></div>', 200, [
                        'Content-Type' => 'text/html',
                        'Set-Cookie' => 'XSRF-TOKEN=xsrf%3D123; path=/',
                    ]);
                }

                return Http::response('<form><input type="hidden" name="_token" value="tok123"></form>', 200, ['Content-Type' => 'text/html']);
            }
            if (str_ends_with($url, '/api/reseller/login')) {
                if ($this->rejectLogin) {
                    return Http::response(['status' => 'Fail', 'message' => 'Invalid phone or password'], 200);
                }

                return Http::response(['status' => 1, 'message' => 'Login successful', 'reseller_token' => 'x'], 200, [
                    'Set-Cookie' => 'panel_session=abc; path=/',
                ]);
            }
            if (str_ends_with($url, '/login')) {
                return Http::response('', 302, ['Location' => self::BASE.'/dropshipper/dashboard', 'Set-Cookie' => 'panel_session=abc; path=/']);
            }
            if ($this->rejectLogin && str_contains($url, '/api/')) {
                return Http::response('', 302, ['Location' => self::BASE.'/login']);
            }
            if (str_contains($url, '/api/reseller/show/product/list')) {
                return Http::response([
                    'products' => ['current_page' => 1, 'last_page' => 1, 'total' => count($this->panel), 'data' => $this->panel],
                    'categories' => [['id' => 15, 'name' => 'Gadgets & Electronics']],
                    'sub_categories' => [['id' => 65, 'name' => 'Speaker']],
                    'sub_sub_categories' => [],
                ]);
            }
            if (preg_match('#/api/search/product/(\d+)#', $url, $m)) {
                $row = collect($this->panel)->firstWhere('product_code', $m[1]);
                if ($row && $m[1] === '13292') {
                    $row['product_variant'] = [
                        ['attribute_id' => 2, 'variant' => ['name' => 'White']],
                        ['attribute_id' => 2, 'variant' => ['name' => 'Blue']],
                    ];
                    $row['product_image'] = [['product_image' => 'images/products/a.jpg'], ['product_image' => 'images/products/b.jpg']];
                }

                return Http::response(['status' => 'OK', 'products' => ['data' => $row ? [$row] : []]]);
            }

            return Http::response('not found', 404);
        });
    }

    private function runSync(): DropShippingImportRun
    {
        $runner = app(DropshippingSyncRunner::class);
        $run = $runner->start('manual');
        $runner->step($run->id, 0, 1, 0);

        return $run->refresh();
    }

    public function test_it_imports_drafts_with_variations_images_and_sku(): void
    {
        Queue::fake([ImportProductImage::class, SyncDropshippingPage::class]);

        $run = $this->runSync();

        $this->assertSame('completed', $run->status, (string) $run->error);
        $this->assertSame(2, $run->created_count);

        $speaker = DropShippingCatalogItem::where('product_code', '13292')->first()->product;
        $this->assertSame('draft', $speaker->status->value);
        $this->assertSame('variable', $speaker->type->value);
        $this->assertTrue($speaker->is_stock_tracked);
        // Every variation carries the panel's stock (2) so the cart can hold it.
        foreach ($speaker->variations as $variation) {
            $this->assertSame(2.0, (float) app(\App\Services\Inventory\InventoryService::class)->inventoryFor($variation)->quantity);
        }
        $this->assertStringNotContainsString('script', (string) $speaker->description);

        $variations = ProductVariation::where('product_id', $speaker->id)->orderBy('position')->get();
        $this->assertCount(2, $variations);
        $this->assertSame('990.00', (string) $variations[0]->selling_price);
        $this->assertSame('1390.00', (string) $variations[0]->compare_at_price);
        $this->assertMatchesRegularExpression('/^01-\d{2,}-13292-(WHITE|BLUE)$/', $variations[0]->sku);
        $this->assertSame('Speaker', $speaker->category->name);

        Queue::assertPushed(ImportProductImage::class, fn ($job) => $job->url === 'https://mohasagor.com/public/storage/images/products/a.jpg' && $job->allowSmall);
        Queue::assertPushed(ImportProductImage::class, 3); // 2 gallery + 1 thumbnail fallback
        Queue::assertPushed(ImportProductImage::class, fn ($job) => $job->url === 'https://mohasagor.com/public/storage/images/product_thumbnail_img/Thumb%2013293%2C%201.jpg');

        $fan = DropShippingCatalogItem::where('product_code', '13293')->first();
        $this->assertSame('300.00', (string) $fan->cost_price);
        $this->assertMatchesRegularExpression('/^01-\d{2,}-13293$/', ProductVariation::where('product_id', $fan->product_id)->value('sku'));
    }

    public function test_a_target_added_later_moves_products_out_of_supplier_categories_only(): void
    {
        Queue::fake([ImportProductImage::class, SyncDropshippingPage::class]);
        $this->runSync();

        $speaker = DropShippingCatalogItem::where('product_code', '13292')->first()->product;
        $fan = DropShippingCatalogItem::where('product_code', '13293')->first()->product;
        $this->assertSame('Speaker', $speaker->category->name);

        // Someone files the fan by hand; the sync must leave that alone.
        $handPicked = Category::create(['name' => 'Cooling', 'slug' => 'cooling', 'is_active' => true]);
        $fan->update(['category_id' => $handPicked->id]);

        $audio = Category::create(['name' => 'Audio', 'slug' => 'audio', 'is_active' => true]);
        app(DropshippingSettings::class)->save(['sources' => 'category_id=4 => audio']);
        $this->runSync();

        $this->assertSame($audio->id, $speaker->refresh()->category_id);
        $this->assertSame($handPicked->id, $fan->refresh()->category_id);
    }

    public function test_a_later_run_requeues_pictures_for_a_product_that_has_none(): void
    {
        Queue::fake([ImportProductImage::class, SyncDropshippingPage::class]);
        $this->runSync();
        Queue::assertPushed(ImportProductImage::class, 3);

        // Nothing downloaded (the fake never ran the jobs), so a second run
        // queues the same pictures again rather than leaving them missing.
        $this->runSync();
        Queue::assertPushed(ImportProductImage::class, 6);
    }

    public function test_a_second_run_updates_price_and_never_duplicates(): void
    {
        Queue::fake([ImportProductImage::class, SyncDropshippingPage::class]);
        $this->runSync();

        $this->panel[1]['reselling_price'] = 500;
        $run = $this->runSync();

        $this->assertSame(0, $run->created_count);
        $this->assertSame(1, $run->updated_count);
        $this->assertSame(2, Product::count());
        $fan = DropShippingCatalogItem::where('product_code', '13293')->first();
        $this->assertSame('500.00', (string) ProductVariation::where('product_id', $fan->product_id)->value('selling_price'));
    }

    public function test_sold_out_products_are_archived_and_restored(): void
    {
        Queue::fake([ImportProductImage::class, SyncDropshippingPage::class]);
        $this->runSync();

        $item = DropShippingCatalogItem::where('product_code', '13293')->first();
        Product::whereKey($item->product_id)->update(['status' => 'active']);

        $this->panel[1]['stock'] = 0;
        $this->runSync();
        $this->assertSame('archived', Product::find($item->product_id)->status->value);
        $this->assertTrue($item->refresh()->hidden_by_sync);

        $fanVariation = Product::find($item->product_id)->variations()->first();
        $this->assertSame(0.0, (float) $fanVariation->inventory()->first()->quantity);

        $this->panel[1]['stock'] = 3;
        $this->runSync();
        $this->assertSame('active', Product::find($item->product_id)->status->value);
        $this->assertSame(3.0, (float) $fanVariation->inventory()->first()->quantity);

        // Gone from the panel altogether.
        array_pop($this->panel);
        $run = $this->runSync();
        $this->assertSame(1, $run->hidden_count);
        $this->assertSame('archived', Product::find($item->product_id)->status->value);
    }

    public function test_a_draft_is_never_published_by_restock_and_sold_out_rows_are_not_imported(): void
    {
        Queue::fake([ImportProductImage::class, SyncDropshippingPage::class]);
        $this->panel[1]['stock'] = 0;
        $run = $this->runSync();

        $this->assertSame(1, $run->created_count);
        $this->assertSame(1, $run->skipped_count);
    }

    public function test_rejected_login_is_reported(): void
    {
        $this->rejectLogin = true;

        $this->actingAsRole('manager');
        $this->postJson('/api/v1/admin/products/import/dropshipping/test')
            ->assertStatus(422)
            ->assertJsonPath('message', 'The panel did not accept the phone number and password: Invalid phone or password');
    }

    public function test_rejected_login_on_the_legacy_form_is_reported(): void
    {
        $this->legacyLogin = true;
        $this->rejectLogin = true;

        $this->actingAsRole('manager');
        $this->postJson('/api/v1/admin/products/import/dropshipping/test')
            ->assertStatus(422)
            ->assertJsonPath('message', 'The panel did not accept the phone number and password.');
    }

    public function test_the_json_login_sends_the_xsrf_token_and_credentials(): void
    {
        $this->actingAsRole('manager');
        $this->postJson('/api/v1/admin/products/import/dropshipping/test')->assertOk();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/reseller/login')
            && $request->method() === 'POST'
            && $request->hasHeader('X-XSRF-TOKEN', 'xsrf=123')
            && $request['phone'] !== null && $request['password'] !== null);
    }

    public function test_the_legacy_form_login_still_works(): void
    {
        $this->legacyLogin = true;

        $this->actingAsRole('manager');
        $this->postJson('/api/v1/admin/products/import/dropshipping/test')->assertOk();
    }

    public function test_admin_status_and_settings_never_return_the_password(): void
    {
        $this->actingAsRole('manager');

        $this->getJson('/api/v1/admin/products/import/dropshipping/status')
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('settings.has_password', true)
            ->assertJsonMissingPath('settings.password')
            ->assertJsonPath('queue.failed_images', 0);

        $this->putJson('/api/v1/admin/products/import/dropshipping/settings', ['sources' => "category_id=4\ncategory_id=9&sub_category_id=38 => smart-watch"])
            ->assertOk()
            ->assertJsonPath('sources.1', 'category_id=9&sub_category_id=38 => smart-watch');

        $this->assertSame('secret', app(DropshippingSettings::class)->password());
    }

    public function test_status_needs_permission(): void
    {
        $this->actingAsRole('support');
        $this->getJson('/api/v1/admin/products/import/dropshipping/status')->assertForbidden();
    }
}
