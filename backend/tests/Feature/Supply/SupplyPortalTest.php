<?php
namespace Tests\Feature\Supply;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\SupplyExchange;
use App\Models\SupplyOrder;
use App\Models\SupplyProduct;
use App\Models\SupplyVendor;
use App\Services\Inventory\InventoryService;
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
  $this->variation=$product->variations()->firstOrFail(); $this->variation->update(['sku'=>'PORTAL-1','selling_price'=>'500.00']);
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
}
