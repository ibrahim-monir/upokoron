<?php
namespace Tests\Feature\Supply;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\SupplyExchange;
use App\Models\SupplyOrder;
use App\Models\SupplyProduct;
use App\Models\SupplyVendor;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use App\Services\Inventory\InventoryService;
use App\Services\SupplyPortal\SupplyCatalogueSync;
use App\Services\SupplyPortal\SupplyOrderService;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\FiscalYearSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
class SupplyPortalTest extends TestCase {
 use RefreshDatabase;
 private $variation; private SupplyVendor $vendor; private SupplyProduct $supply;
 protected function setUp(): void { parent::setUp();
  $this->seed(UnitSeeder::class); $this->seed(ChartOfAccountsSeeder::class); $this->seed(FiscalYearSeeder::class);
  $product=Product::factory()->create(['name'=>'কেবল Cable Test']);
  $this->variation=$product->variations()->firstOrFail(); $this->variation->update(['sku'=>'PORTAL-1','selling_price'=>'500.00','supply_visible'=>true]);
  app(InventoryService::class)->receive($this->variation,'20','2000.00',counterAccount:'accounts_payable');
  $this->vendor=SupplyVendor::create(['shop_name'=>'Test Shop','mobile'=>'01700000001','whatsapp'=>'01700000001','pin_hash'=>Hash::make('1234'),'district'=>'Gazipur','thana'=>'Bason']);
  $this->supply=SupplyProduct::create(['product_variation_id'=>$this->variation->id,'bulk_price'=>300]);
 }
 private function stock(): Inventory { return Inventory::where('product_variation_id',$this->variation->id)->firstOrFail(); }
 public function test_vendor_login_and_isolation(): void {
  $other=SupplyVendor::create(['shop_name'=>'Other','mobile'=>'01700000002','pin_hash'=>Hash::make('9999')]);
  $svc=app(SupplyOrderService::class); $mine=$svc->createOrder($this->vendor,[['supply_product_id'=>$this->supply->id,'quantity'=>2]],'vendor');
  $theirs=$svc->createOrder($other,[['supply_product_id'=>$this->supply->id,'quantity'=>1]],'vendor');
  $this->call('POST','http://supply.upokoron.com/login',['mobile'=>'01700000001','pin'=>'1234'])->assertRedirect('http://supply.upokoron.com/home');
  $this->call('GET','http://supply.upokoron.com/orders/'.$mine->id)->assertOk()->assertSee('কেবল');
  $this->call('GET','http://supply.upokoron.com/orders/'.$theirs->id)->assertNotFound();
  $this->call('GET','http://supply.upokoron.com/home',['q'=>'কেবল'])->assertOk()->assertSee('কেবল');
 }
 public function test_confirm_partial_deliver_cancel_and_due(): void {
  $svc=app(SupplyOrderService::class); $order=$svc->createOrder($this->vendor,[['supply_product_id'=>$this->supply->id,'quantity'=>10]],'vendor');
  $svc->confirm($order->fresh('items')); $this->assertSame('10.000',(string)$this->stock()->reserved_quantity);
  $item=$order->items()->first(); $svc->deliver($order->fresh('items'),[$item->id=>4]);
  $order->refresh(); $this->assertSame('partially_delivered',$order->status); $this->assertSame('1200.00',(string)$order->delivered_total);
  $this->assertSame(now()->addDays(7)->toDateString(),$order->due_date->toDateString());
  $this->assertSame('16.000',(string)$this->stock()->quantity);
  $svc->cancel($order->fresh('items')); $this->assertSame('0.000',(string)$this->stock()->reserved_quantity);
 }
 public function test_insufficient_stock_blocks_confirm(): void {
  $svc=app(SupplyOrderService::class); $order=$svc->createOrder($this->vendor,[['supply_product_id'=>$this->supply->id,'quantity'=>100]],'vendor');
  $this->expectException(\Throwable::class); $svc->confirm($order->fresh('items'));
 }
 public function test_exchange_ready_and_complete(): void {
  $svc=app(SupplyOrderService::class); $order=$svc->createOrder($this->vendor,[['supply_product_id'=>$this->supply->id,'quantity'=>2]],'vendor');
  $svc->confirm($order->fresh('items')); $item=$order->items()->first(); $svc->deliver($order->fresh('items'),[$item->id=>2]);
  $ex=SupplyExchange::create(['supply_vendor_id'=>$this->vendor->id,'supply_order_id'=>$order->id,'supply_order_item_id'=>$item->id,'quantity'=>1,'reason'=>'Faulty']);
  $svc->approveExchange($ex->fresh('item')); $this->assertSame('ready',$ex->fresh()->status);
  $svc->completeExchange($ex->fresh('item')); $ex->refresh(); $this->assertSame('completed',$ex->status); $this->assertSame(1,$ex->defective_quantity);
  $this->assertSame('17.000',(string)$this->stock()->quantity);
 }

 public function test_catalogue_sync_imports_website_products_price_pending(): void {
  SupplyProduct::query()->delete();
  $result=app(SupplyCatalogueSync::class)->sync();
  $this->assertSame(1,$result['synced']);
  $sp=SupplyProduct::firstOrFail();
  $this->assertSame($this->variation->id,$sp->product_variation_id);
  $this->assertSame('0.00',(string)$sp->bulk_price);
  $this->assertTrue($sp->is_active);
  // Idempotent: second sync creates no duplicate and keeps admin bulk price.
  $sp->update(['bulk_price'=>250]);
  app(SupplyCatalogueSync::class)->sync();
  $this->assertSame(1,SupplyProduct::count());
  $this->assertSame('250.00',(string)SupplyProduct::firstOrFail()->bulk_price);
  // Guest API shows product without price or exact stock.
  $this->call('GET','http://supply.upokoron.com/api/products')->assertOk()
   ->assertJsonPath('meta.total',1)->assertJsonPath('data.0.in_stock',true)
   ->assertJsonMissingPath('data.0.bulk_price')->assertJsonMissingPath('data.0.stock');
 }
 public function test_products_hidden_from_vendors_by_default_until_enabled(): void {
  // New variations default to hidden from Supply.
  $fresh=Product::factory()->create(['name'=>'Hidden Default']);
  $this->assertFalse((bool)$fresh->variations()->firstOrFail()->supply_visible);
  // Hiding everything deactivates the synced catalogue: guest API shows 0.
  $this->variation->update(['supply_visible'=>false]);
  $result=app(SupplyCatalogueSync::class)->sync();
  $this->assertSame(0,$result['synced']);
  $this->assertFalse($this->supply->fresh()->is_active);
  $this->call('GET','http://supply.upokoron.com/api/products')->assertOk()->assertJsonPath('meta.total',0);
  // Manually enabling brings it back on the next sync.
  $this->variation->update(['supply_visible'=>true]);
  app(SupplyCatalogueSync::class)->sync();
  $this->assertTrue($this->supply->fresh()->is_active);
  $this->call('GET','http://supply.upokoron.com/api/products')->assertOk()->assertJsonPath('meta.total',1);
 }
 public function test_price_pending_product_cannot_be_ordered(): void {
  $this->supply->update(['bulk_price'=>0]);
  $this->expectException(\InvalidArgumentException::class);
  app(SupplyOrderService::class)->createOrder($this->vendor,[['supply_product_id'=>$this->supply->id,'quantity'=>1]],'vendor');
 }

 public function test_admin_sso_one_time_token(): void {
  Permission::findOrCreate('admin.access');
  $admin=User::factory()->create(['is_active'=>true]); $admin->givePermissionTo('admin.access');
  $res=$this->actingAs($admin,'sanctum')->postJson('/api/v1/admin/supply-sso')->assertOk();
  $url=$res->json('url'); $this->assertStringContainsString('/admin/sso?token=',$url);
  $path=parse_url($url,PHP_URL_PATH).'?'.parse_url($url,PHP_URL_QUERY);
  $this->call('GET','http://supply.upokoron.com'.$path)->assertRedirect('http://supply.upokoron.com/admin');
  $this->assertAuthenticatedAs($admin);
  // Single-use: second consume falls back to password login.
  auth()->logout();
  $this->call('GET','http://supply.upokoron.com'.$path)->assertRedirect('http://supply.upokoron.com/admin/login');
  $this->assertGuest();
 }
 public function test_pending_vendors_endpoint_counts_registrations(): void {
  Permission::findOrCreate('admin.access');
  $admin=User::factory()->create(['is_active'=>true]); $admin->givePermissionTo('admin.access');
  SupplyVendor::create(['shop_name'=>'Pending Shop','mobile'=>'01700000099','pin_hash'=>bcrypt('1234'),'status'=>'pending','is_active'=>false]);
  $this->actingAs($admin,'sanctum')->getJson('/api/v1/admin/supply-pending-vendors')->assertOk()->assertJsonPath('count',1)->assertJsonPath('vendors.0.shop_name','Pending Shop');
  $pending=SupplyVendor::where('status','pending')->firstOrFail();
  $this->actingAs($admin,'sanctum')->postJson('/api/v1/admin/supply-vendors/'.$pending->id.'/approve')->assertOk()->assertJsonPath('vendor.status','approved');
  $this->assertSame('approved',$pending->fresh()->status); $this->assertTrue($pending->fresh()->is_active);
 }
 public function test_forgot_pin_admin_sets_new_pin_manually(): void {
  Permission::findOrCreate('admin.access');
  $admin=User::factory()->create(['is_active'=>true]); $admin->givePermissionTo('admin.access');
  $this->vendor->forceFill(['owner_name'=>'Test Owner','status'=>'approved','is_active'=>true])->save();
  $this->call('POST','http://supply.upokoron.com/forgot-pin',['mobile'=>'01700000001'])->assertSessionHas('success');
  $this->assertNotNull($this->vendor->fresh()->pin_reset_requested_at);
  $this->actingAs($admin,'sanctum')->getJson('/api/v1/admin/supply-pending-vendors')->assertOk()->assertJsonPath('pin_reset_count',1)->assertJsonPath('pin_reset_vendors.0.id',$this->vendor->id);
  $res=$this->actingAs($admin,'sanctum')->postJson('/api/v1/admin/supply-vendors/'.$this->vendor->id.'/set-pin',['pin'=>'5678'])->assertOk()->assertJsonPath('vendor.pin_reset_requested_at',null);
  $this->assertStringNotContainsString('5678',urldecode($res->json('wa_link')));
  $this->assertNull($this->vendor->fresh()->pin_reset_requested_at);
  auth()->logout();
  $this->call('POST','http://supply.upokoron.com/login',['mobile'=>'01700000001','pin'=>'5678'])->assertRedirect('http://supply.upokoron.com/home');
 }
 public function test_admin_sso_rejects_non_admin(): void {
  $user=User::factory()->create(['is_active'=>true]);
  $this->actingAs($user,'sanctum')->postJson('/api/v1/admin/supply-sso')->assertForbidden();
 }
 public function test_vendor_order_detail_renders_invoice(): void {
  $svc=app(SupplyOrderService::class); $order=$svc->createOrder($this->vendor,[['supply_product_id'=>$this->supply->id,'quantity'=>1]],'vendor');
  $order->forceFill(['history'=>[['at'=>'2026-12-21 10:00:00','message'=>'Order created']],'due_date'=>'2026-12-28'])->save();
  $this->call('POST','http://supply.upokoron.com/login',['mobile'=>'01700000001','pin'=>'1234'])->assertRedirect('http://supply.upokoron.com/home');
  $this->call('GET','http://supply.upokoron.com/orders/'.$order->id)->assertOk()->assertSee('Invoice / Order #'.$order->id)->assertSee('Test Shop')->assertSee('Remaining');
 }
 public function test_admin_products_page_loads_paginated(): void {
  Permission::findOrCreate('admin.access');
  $admin=User::factory()->create(['is_active'=>true]); $admin->givePermissionTo('admin.access');
  $this->actingAs($admin)->call('GET','http://supply.upokoron.com/admin/products')->assertOk()->assertSee('Wholesale Products');
 }
}
