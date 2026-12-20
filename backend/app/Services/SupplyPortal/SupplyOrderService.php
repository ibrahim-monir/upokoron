<?php
namespace App\Services\SupplyPortal;
use App\Models\SupplyExchange;
use App\Models\SupplyOrder;
use App\Models\SupplyProduct;
use App\Models\SupplyVendor;
use App\Services\Supply\SupplySyncService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class SupplyOrderService {
 public function __construct(private SupplySyncService $stock) {}
 public function createOrder(SupplyVendor $vendor, array $lines, string $source, ?string $note=null): SupplyOrder {
  return DB::transaction(function() use ($vendor,$lines,$source,$note){
   $order=SupplyOrder::create(['supply_vendor_id'=>$vendor->id,'status'=>'pending','source'=>$source,'note'=>$note]);
   $total=0;
   foreach($lines as $line){ $p=SupplyProduct::with('variation.product')->findOrFail($line['supply_product_id']); if(!$p->is_active) throw new \InvalidArgumentException($p->name().' is not available for supply order.'); if((float)$p->bulk_price<=0) throw new \InvalidArgumentException('Bulk price is not set for '.$p->name().' yet. Please call 01928835756.'); $qty=(int)$line['quantity']; if($qty<1) continue;
    $order->items()->create(['supply_product_id'=>$p->id,'product_variation_id'=>$p->product_variation_id,'product_name'=>$p->name(),'sku'=>$p->variation?->sku,'unit_price'=>$p->bulk_price,'quantity'=>$qty]);
    $total += (float)$p->bulk_price*$qty; }
   if($order->items()->count()===0) throw new \InvalidArgumentException('Add at least one product.');
   $order->total=$total; $order->log('Order created ('.$source.')'); $order->save();
   return $order->fresh(['items','vendor']);
  });
 }
 private function key(string $a,$id): string { return 'portal-'.$a.'-'.$id.'-'.Str::uuid(); }
 public function confirm(SupplyOrder $order): void {
  DB::transaction(function() use ($order){
   foreach($order->items as $item){ $need=$item->quantity-$item->delivered_quantity-$item->reserved_quantity; if($need>0){
     $this->stock->reserve(['idempotency_key'=>$this->key('reserve',$item->id),'reference'=>'supply-order-'.$order->id,'variation_id'=>$item->product_variation_id,'quantity'=>$need,'reason'=>'Supply order confirm'], request()?->ip());
     $item->reserved_quantity += $need; $item->save(); } }
   if($order->status==='pending'){ $order->status='confirmed'; }
   $order->log('Confirmed, stock reserved'); $order->save();
  });
 }
 public function pack(SupplyOrder $order): void { if($order->status==='pending') $this->confirm($order->fresh('items')); $order->status='packing'; $order->log('Packing'); $order->save(); }
 public function deliver(SupplyOrder $order, array $deliverQty): void {
  DB::transaction(function() use ($order,$deliverQty){
   foreach($order->items as $item){ $qty=(int)($deliverQty[$item->id]??0); $qty=min($qty,$item->quantity-$item->delivered_quantity); if($qty<1) continue;
     $res=$this->stock->deduct(['idempotency_key'=>$this->key('deduct',$item->id),'reference'=>'supply-order-'.$order->id,'variation_id'=>$item->product_variation_id,'quantity'=>$qty,'reason'=>'Supply delivery'], request()?->ip());
     $item->delivered_quantity += $qty; $item->reserved_quantity=max(0,$item->reserved_quantity-$qty);
     $item->cost_total=(float)$item->cost_total+(float)($res['total_cost']??0); $item->save(); }
   $order->refresh(); $order->load('items');
   $order->delivered_total=$order->items->sum(fn($i)=>(float)$i->unit_price*$i->delivered_quantity);
   $order->cost_total=$order->items->sum('cost_total');
   $all=$order->items->every(fn($i)=>$i->delivered_quantity>=$i->quantity);
   $any=$order->items->sum('delivered_quantity')>0;
   $order->status=$all?'delivered':($any?'partially_delivered':$order->status);
   if($any && !$order->due_date){ $order->due_date=now()->addDays(7)->toDateString(); }
   if($all) $order->delivered_at=now();
   $order->log('Delivery recorded, status '.$order->status); $order->save();
  });
 }
 public function cancel(SupplyOrder $order): void {
  DB::transaction(function() use ($order){
   foreach($order->items as $item){ if($item->reserved_quantity>0){
     $this->stock->release(['idempotency_key'=>$this->key('release',$item->id),'reference'=>'supply-order-'.$order->id,'variation_id'=>$item->product_variation_id,'quantity'=>$item->reserved_quantity,'reason'=>'Supply order cancelled'], request()?->ip());
     $item->reserved_quantity=0; $item->save(); } }
   $order->status='cancelled'; $order->log('Cancelled, reservation released'); $order->save();
  });
 }
 public function approveExchange(SupplyExchange $ex): void {
  try { $this->stock->reserve(['idempotency_key'=>$this->key('ex-reserve',$ex->id),'reference'=>'supply-exchange-'.$ex->id,'variation_id'=>$ex->item->product_variation_id,'quantity'=>$ex->quantity,'reason'=>'Exchange replacement'], request()?->ip());
    $ex->status='ready'; } catch(\Throwable $e){ $ex->status='waiting'; $ex->note=$e->getMessage(); }
  $ex->save();
 }
 public function completeExchange(SupplyExchange $ex): void {
  DB::transaction(function() use ($ex){
   if($ex->status==='waiting'||$ex->status==='requested'){ $this->approveExchange($ex); $ex->refresh(); if($ex->status!=='ready') throw new \RuntimeException('Replacement stock is not available yet.'); }
   $this->stock->deduct(['idempotency_key'=>$this->key('ex-deduct',$ex->id),'reference'=>'supply-exchange-'.$ex->id,'variation_id'=>$ex->item->product_variation_id,'quantity'=>$ex->quantity,'reason'=>'Exchange replacement delivered'], request()?->ip());
   $ex->defective_quantity=$ex->quantity; $ex->status='completed'; $ex->save();
  });
 }
}
