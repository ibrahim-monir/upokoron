<?php
namespace App\Services\SupplyPortal;
use App\Models\ProductVariation;
use App\Models\SupplyCategory;
use App\Models\SupplyProduct;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
/**
 * Connects the Supply catalogue to the main website catalogue.
 * Same Laravel app / shared stock: every active variation of a published
 * website product becomes a supply product (mapped by variation_id + sku,
 * real image/category/stock read live from the website product).
 * Bulk price is never invented: new items start at 0 = price pending,
 * vendor sees "Call for price" until admin sets a bulk price.
 */
class SupplyCatalogueSync {
 public function syncIfStale(): void {
  try {
   if (SupplyProduct::where('is_active',true)->count()===0) { $this->sync(); return; }
   if (Cache::add('supply_catalogue_sync', now()->toDateTimeString(), now()->addMinutes(10))) $this->sync();
  } catch (\Throwable $e) { Log::warning('Supply catalogue sync failed: '.$e->getMessage()); }
 }
 public function sync(): array {
  $syncedIds=[]; $created=0; $updated=0; $categories=[];
  ProductVariation::with(['product.category'])
   ->where('is_active',true)
   ->where('supply_visible',true)
   ->whereHas('product',fn($p)=>$p->published())
   ->orderBy('id')->chunkById(200,function($variations) use (&$syncedIds,&$created,&$updated,&$categories){
    foreach($variations as $v){
     $catId=null; $catName=trim((string)($v->product?->category?->name ?? ''));
     if($catName!==''){
      if(!isset($categories[$catName])) $categories[$catName]=SupplyCategory::firstOrCreate(['name'=>$catName],['is_active'=>true])->id;
      $catId=$categories[$catName];
     }
     $sp=SupplyProduct::firstOrNew(['product_variation_id'=>$v->id]);
     $isNew=!$sp->exists;
     $sp->bulk_price=$v->supply_price ?? 0; // single source: variation supply_price
     $sp->supply_category_id=$catId; $sp->is_active=true; $sp->save();
     $syncedIds[]=$sp->id; $isNew ? $created++ : $updated++;
    }
   });
  $deactivated=SupplyProduct::where('is_active',true)->whereNotIn('id',$syncedIds ?: [0])->update(['is_active'=>false]);
  Cache::put('supply_catalogue_sync', now()->toDateTimeString(), now()->addMinutes(10));
  return ['synced'=>count($syncedIds),'created'=>$created,'updated'=>$updated,'deactivated'=>$deactivated,'categories'=>count($categories)];
 }
}
