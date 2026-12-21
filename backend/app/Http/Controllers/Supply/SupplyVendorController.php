<?php
namespace App\Http\Controllers\Supply;
use App\Http\Controllers\Controller;
use App\Models\SupplyCategory;
use App\Models\SupplyExchange;
use App\Models\SupplyOrder;
use App\Models\SupplyProduct;
use App\Models\SupplyVendor;
use App\Services\SupplyPortal\SupplyCatalogueSync;
use App\Services\SupplyPortal\SupplyOrderService;
use App\Support\BangladeshAreas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
class SupplyVendorController extends Controller {
 public function loginForm(){ if(session('supply_vendor_id')) return redirect()->route('supply.home'); return view('supply.login'); }
 public function login(Request $r){
  $r->validate(['mobile'=>'required|string','pin'=>'required|string']);
  $vendor=SupplyVendor::where('mobile',preg_replace('/\D/','',$r->mobile))->orWhere('mobile',$r->mobile)->first();
  if($vendor && ($vendor->status??'approved')==='pending') return back()->withErrors(['mobile'=>'Your registration is pending approval. We will notify you on WhatsApp after approval.'])->withInput();
  if(!$vendor || !$vendor->is_active || !Hash::check($r->pin,$vendor->pin_hash)) return back()->withErrors(['mobile'=>'Mobile number or PIN is incorrect.'])->withInput();
  $r->session()->regenerate(); $r->session()->put('supply_vendor_id',$vendor->id);
  $vendor->last_login_at=now(); $token=Str::random(64); $vendor->remember_token_hash=hash('sha256',$token); $vendor->save();
  return redirect()->route('supply.home')->withCookie(cookie('supply_vendor_remember',$token,60*24*90,'/',null,true,true,false,'lax'));
 }
 public function registerForm(){ return view('supply.register',['districts'=>BangladeshAreas::districts(),'thanas'=>BangladeshAreas::thanas()]); }
 public function register(Request $r){
  $r->validate(['shop_name'=>'required|string|max:255','owner_name'=>'nullable|string|max:255','mobile'=>'required|string|max:30','whatsapp'=>'nullable|string|max:30','district'=>'nullable|string','thana'=>'nullable|string','address'=>'nullable|string|max:500','pin'=>'required|string|min:4|max:32|confirmed','profile_image'=>'nullable|image|max:4096']);
  $mobile=preg_replace('/\D/','',$r->mobile);
  if(SupplyVendor::where('mobile',$mobile)->exists()) return back()->withErrors(['mobile'=>'This mobile number is already registered. Login or call 01928835756.'])->withInput();
  $data=$r->only(['shop_name','owner_name','district','thana','address']);
  $data['mobile']=$mobile; $data['whatsapp']=$r->whatsapp?preg_replace('/\D/','',$r->whatsapp):$mobile;
  $data['pin_hash']=Hash::make($r->pin); $data['status']='pending'; $data['is_active']=false;
  if($r->hasFile('profile_image')) $data['profile_image']='https://upokoron.com/uploads/'.$r->file('profile_image')->store('supply-vendors','uploads');
  SupplyVendor::create($data);
  return redirect()->route('supply.login')->with('success','Registration received. Your account is pending approval — we will notify you on WhatsApp.');
 }
 public function forgotPinForm(){ return view('supply.forgot_pin'); }
 public function forgotPin(Request $r){
  $r->validate(['mobile'=>'required|string']);
  $vendor=SupplyVendor::where('mobile',preg_replace('/\D/','',$r->mobile))->first();
  if($vendor) $vendor->forceFill(['pin_reset_requested_at'=>now()])->save();
  return back()->with('success','PIN reset request sent. We will contact you on WhatsApp to set a new PIN.');
 }
 public function account(Request $r){ return view('supply.account',['vendor'=>$this->vendor($r),'districts'=>BangladeshAreas::districts(),'thanas'=>BangladeshAreas::thanas()]); }
 public function accountProfile(Request $r){ $vendor=$this->vendor($r);
  $r->validate(['shop_name'=>'required|string|max:255','owner_name'=>'nullable|string|max:255','whatsapp'=>'nullable|string|max:30','district'=>'nullable|string|max:100','thana'=>'nullable|string|max:100','address'=>'nullable|string|max:500','profile_image'=>'nullable|image|max:4096']);
  $data=$r->only(['shop_name','owner_name','district','thana','address']); $data['whatsapp']=$r->whatsapp?preg_replace('/\D/','',$r->whatsapp):$vendor->mobile;
  if($r->hasFile('profile_image')) $data['profile_image']='https://upokoron.com/uploads/'.$r->file('profile_image')->store('supply-vendors','uploads');
  $vendor->update($data); return back()->with('success','Profile updated.'); }
 public function accountPin(Request $r){ $vendor=$this->vendor($r);
  $r->validate(['current_pin'=>'required|string','pin'=>'required|string|min:4|max:32|confirmed']);
  if(!Hash::check($r->current_pin,$vendor->pin_hash)) return back()->withErrors(['current_pin'=>'Current PIN is incorrect.']);
  $vendor->forceFill(['pin_hash'=>Hash::make($r->pin),'pin_reset_requested_at'=>null])->save();
  return back()->with('success','PIN updated.'); }
 public function guest(Request $r){ app(SupplyCatalogueSync::class)->syncIfStale(); $q=trim((string)$r->query('q','')); $cat=$r->query('category');
  $products=SupplyProduct::with(['variation.product.primaryImage','variation.product.images','variation.inventory','category'])->where('is_active',true)
   ->when($cat,fn($x)=>$x->where('supply_category_id',$cat))
   ->when($q!=='',fn($x)=>$x->whereHas('variation',fn($v)=>$v->where('sku','like',"%$q%")->orWhereHas('product',fn($p)=>$p->where('name','like',"%$q%"))))
   ->orderByDesc('id')->paginate(60)->withQueryString();
  return view('supply.guest_products',['products'=>$products,'categories'=>SupplyCategory::where('is_active',true)->orderBy('name')->get(),'q'=>$q,'cat'=>$cat]); }
 public function guestApi(Request $r){ app(SupplyCatalogueSync::class)->syncIfStale(); $q=trim((string)$r->query('q','')); $cat=$r->query('category');
  $products=SupplyProduct::with(['variation.product.primaryImage','variation.product.images','variation.inventory','category'])->where('is_active',true)
   ->when($cat,fn($x)=>$x->where('supply_category_id',$cat))
   ->when($q!=='',fn($x)=>$x->whereHas('variation',fn($v)=>$v->where('sku','like',"%$q%")->orWhereHas('product',fn($p)=>$p->where('name','like',"%$q%"))))
   ->orderByDesc('id')->paginate(60)->withQueryString();
  return response()->json(['success'=>true,'data'=>collect($products->items())->map(fn($p)=>['id'=>$p->id,'name'=>$p->name(),'sku'=>$p->variation?->sku,'category'=>$p->category?->name,'image'=>$p->imageUrl(),'in_stock'=>$p->available()>0])->values(),
   'categories'=>SupplyCategory::where('is_active',true)->orderBy('name')->get(['id','name']),
   'meta'=>['current_page'=>$products->currentPage(),'last_page'=>$products->lastPage(),'total'=>$products->total()]]); }
 public function logout(Request $r){ $r->session()->forget(['supply_vendor_id','supply_cart']); return redirect()->route('supply.login')->withCookie(cookie()->forget('supply_vendor_remember')); }
 private function vendor(Request $r): SupplyVendor { return $r->attributes->get('supplyVendor'); }
 public function home(Request $r){ app(SupplyCatalogueSync::class)->syncIfStale();
  $vendor=$this->vendor($r); $q=trim((string)$r->query('q','')); $cat=$r->query('category');
  $products=SupplyProduct::with(['variation.product.primaryImage','variation.product.images','variation.inventory','category'])->where('is_active',true)
   ->when($cat,fn($x)=>$x->where('supply_category_id',$cat))
   ->when($q!=='',fn($x)=>$x->whereHas('variation',fn($v)=>$v->where('sku','like',"%$q%")->orWhereHas('product',fn($p)=>$p->where('name','like',"%$q%"))))
   ->orderByDesc('id')->paginate(60)->withQueryString();
  $frequent=\App\Models\SupplyOrderItem::whereHas('order',fn($o)=>$o->where('supply_vendor_id',$vendor->id))->selectRaw('supply_product_id, SUM(quantity) as total_qty')->groupBy('supply_product_id')->orderByDesc('total_qty')->pluck('total_qty','supply_product_id');
  $due=SupplyOrder::with('payments')->where('supply_vendor_id',$vendor->id)->where('delivered_total','>',0)->get()->sum(fn($o)=>$o->due());
  $last=SupplyOrder::where('supply_vendor_id',$vendor->id)->latest()->first();
  return view('supply.vendor_home',['vendor'=>$vendor,'products'=>$products,'categories'=>SupplyCategory::where('is_active',true)->orderBy('name')->get(),'cart'=>session('supply_cart',[]),'frequent'=>$frequent,'due'=>$due,'lastOrder'=>$last,'q'=>$q,'cat'=>$cat]);
 }
 public function cartAdd(Request $r){ $r->validate(['supply_product_id'=>'required|exists:supply_products,id','quantity'=>'required|integer|min:1|max:100000']); $p=SupplyProduct::findOrFail($r->supply_product_id); if(!$p->is_active || (float)$p->bulk_price<=0) return back()->withErrors(['cart'=>'Price is not set for this product yet. Please call 01928835756.']); $cart=session('supply_cart',[]); $id=(int)$r->supply_product_id; $cart[$id]=($cart[$id]??0)+(int)$r->quantity; session(['supply_cart'=>$cart]); return back()->with('success','Added to cart.'); }
 public function cartSet(Request $r){ $cart=[]; foreach((array)$r->input('qty',[]) as $id=>$qty){ if((int)$qty>0) $cart[(int)$id]=(int)$qty; } session(['supply_cart'=>$cart]); return back()->with('success','Cart updated.'); }
 public function repeat(Request $r){ $vendor=$this->vendor($r); $last=SupplyOrder::with('items')->where('supply_vendor_id',$vendor->id)->latest()->first(); if($last){ $cart=[]; foreach($last->items as $i){ if($i->supply_product_id && (float)($i->unit_price)>0) $cart[$i->supply_product_id]=$i->quantity; } session(['supply_cart'=>$cart]); } return redirect()->route('supply.home')->with('success','Last order added to cart.'); }
 public function checkout(Request $r, SupplyOrderService $svc){ $cart=session('supply_cart',[]); if(!$cart) return back()->withErrors(['cart'=>'Cart is empty.']);
  $lines=collect($cart)->map(fn($qty,$id)=>['supply_product_id'=>$id,'quantity'=>$qty])->values()->all();
  try{ $order=$svc->createOrder($this->vendor($r),$lines,'vendor',$r->input('note')); }catch(\Throwable $e){ return back()->withErrors(['cart'=>$e->getMessage()]); }
  session()->forget('supply_cart'); return redirect()->route('supply.order',$order)->with('success','Order placed. We will confirm and deliver.'); }
 public function orders(Request $r){ $vendor=$this->vendor($r); $orders=SupplyOrder::with(['items','payments'])->where('supply_vendor_id',$vendor->id)->latest()->paginate(30); return view('supply.vendor_orders',['vendor'=>$vendor,'orders'=>$orders]); }
 public function order(Request $r, SupplyOrder $order){ $vendor=$this->vendor($r); abort_unless($order->supply_vendor_id===$vendor->id,404); $order->load(['vendor','items','payments','exchanges.item']); return view('supply.order_detail',['vendor'=>$vendor,'order'=>$order,'isAdmin'=>false]); }
 public function exchange(Request $r, SupplyOrder $order){ $vendor=$this->vendor($r); abort_unless($order->supply_vendor_id===$vendor->id,404);
  $r->validate(['supply_order_item_id'=>'required|integer','quantity'=>'required|integer|min:1','reason'=>'required|string|max:500']);
  $item=$order->items()->findOrFail($r->supply_order_item_id); abort_if($r->quantity>$item->delivered_quantity,422,'Exchange quantity is more than delivered quantity.');
  SupplyExchange::create(['supply_vendor_id'=>$vendor->id,'supply_order_id'=>$order->id,'supply_order_item_id'=>$item->id,'quantity'=>$r->quantity,'reason'=>$r->reason,'status'=>'requested']);
  return back()->with('success','Exchange request sent.'); }

 private function currentVendor(): ?SupplyVendor { $id=session('supply_vendor_id'); if(!$id) return null; $v=SupplyVendor::find($id); return ($v && $v->is_active) ? $v : null; }
 private function discountQuery(){ return SupplyProduct::with(['variation.product.primaryImage','variation.product.images','variation.inventory','category'])
  ->join('product_variations','product_variations.id','=','supply_products.product_variation_id')
  ->where('supply_products.is_active',true)->where('supply_products.bulk_price','>',0)
  ->whereColumn('product_variations.selling_price','>','supply_products.bulk_price')
  ->select('supply_products.*'); }
 public function offers(){ app(SupplyCatalogueSync::class)->syncIfStale();
  $products=$this->discountQuery()->orderByDesc('supply_products.id')->paginate(60);
  return view('supply.product_list',['vendor'=>$this->currentVendor(),'products'=>$products,'title'=>'Offers','subtitle'=>'Products with a vendor bulk price below the retail price.']); }
 public function flashSale(){ app(SupplyCatalogueSync::class)->syncIfStale();
  $products=$this->discountQuery()->orderByRaw('(1 - supply_products.bulk_price / product_variations.selling_price) desc')->paginate(60);
  return view('supply.product_list',['vendor'=>$this->currentVendor(),'products'=>$products,'title'=>'Flash Sale','subtitle'=>'Biggest vendor discounts first, sorted by discount percentage.']); }
 public function coupons(){ return view('supply.coupons',['vendor'=>$this->currentVendor()]); }
 public function categories(){ app(SupplyCatalogueSync::class)->syncIfStale();
  $categories=SupplyCategory::where('is_active',true)->withCount(['products'=>fn($q)=>$q->where('is_active',true)])->orderBy('name')->get();
  return view('supply.categories',['vendor'=>$this->currentVendor(),'categories'=>$categories]); }
 public function category(SupplyCategory $category){ abort_unless($category->is_active,404); app(SupplyCatalogueSync::class)->syncIfStale();
  $products=SupplyProduct::with(['variation.product.primaryImage','variation.product.images','variation.inventory','category'])
   ->where('is_active',true)->where('supply_category_id',$category->id)->orderByDesc('id')->paginate(60);
  return view('supply.product_list',['vendor'=>$this->currentVendor(),'products'=>$products,'title'=>$category->name,'subtitle'=>'Products in this category.']); }
 public function manifest(){ return response()->json(['name'=>'Upokoron Supply','short_name'=>'Upokoron Supply','start_url'=>'/','display'=>'standalone','background_color'=>'#ffffff','theme_color'=>'#ff2e1f','icons'=>[['src'=>'https://upokoron.com/brand/upokoron-icon-512.png','sizes'=>'512x512','type'=>'image/png','purpose'=>'any']]]); }
 public function serviceWorker(){ return response("self.addEventListener('fetch',e=>{});",200,['Content-Type'=>'application/javascript']); }
}
