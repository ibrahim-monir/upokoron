<?php
namespace App\Http\Controllers\Supply;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ProductVariation;
use App\Models\SupplyCategory;
use App\Models\SupplyExchange;
use App\Models\SupplyOrder;
use App\Models\SupplyProduct;
use App\Models\SupplyVendor;
use App\Models\User;
use App\Services\SupplyPortal\SupplyCatalogueSync;
use App\Services\SupplyPortal\SupplyOrderService;
use App\Services\SupplyPortal\SupplyVendorUserLink;
use App\Support\BangladeshAreas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
class SupplyAdminController extends Controller {
 public function loginForm(){ if(Auth::check() && Auth::user()->canAccessAdmin()) return redirect()->route('supply.admin.dashboard'); return view('supply.admin_login'); }
 public function login(Request $r){ $r->validate(['identifier'=>'required|string','password'=>'required|string']);
  $user=User::findByIdentifier(trim($r->identifier));
  if(!$user || !Hash::check($r->password,$user->password) || !$user->canAccessAdmin()) return back()->withErrors(['identifier'=>'Admin login failed. Check email/phone and password.'])->withInput();
  Auth::login($user,true); $r->session()->regenerate(); return redirect()->route('supply.admin.dashboard'); }
 // SSO handoff from main admin: signed-in admin mints a one-time token
 // (<=2 min, single-use, stored hashed); supply side consumes it once.
 public function ssoToken(Request $r){ $user=$r->user();
  if(!$user || !$user->canAccessAdmin()) return response()->json(['message'=>'Admin access required.'],403);
  $token=Str::random(64);
  DB::table('supply_admin_sso_tokens')->insert(['user_id'=>$user->id,'token_hash'=>hash('sha256',$token),'expires_at'=>now()->addSeconds(300),'created_at'=>now(),'updated_at'=>now()]);
  $path=in_array($r->input('path'),['/admin','/admin/vendors'],true)?$r->input('path'):'/admin'; return response()->json(['url'=>'https://'.config('supply.domain').'/admin/sso?token='.$token.'&next='.urlencode($path)]);
 }
 public function ssoLogin(Request $r){ $token=(string)$r->query('token','');
  $row=$token!=='' ? DB::table('supply_admin_sso_tokens')->where('token_hash',hash('sha256',$token))->whereNull('used_at')->where('expires_at','>',now())->first() : null;
  if($row) DB::table('supply_admin_sso_tokens')->where('id',$row->id)->whereNull('used_at')->update(['used_at'=>now(),'updated_at'=>now()]);
  $user=$row ? User::find($row->user_id) : null;
  if(!$user || !$user->canAccessAdmin()){ Log::warning('Supply admin SSO failed',['has_token'=>$token!=='','found'=>(bool)$row]); return redirect()->route('supply.admin.login')->withErrors(['identifier'=>'SSO link expired or already used. Please login with password.']); }
  Auth::login($user,true); $r->session()->regenerate(); $next=in_array($r->query('next'),['/admin','/admin/vendors'],true)?$r->query('next'):'/admin'; return redirect('https://'.config('supply.domain').$next);
 }
 public function pendingVendors(Request $r){ if(!$r->user() || !$r->user()->canAccessAdmin()) return response()->json(['message'=>'Admin access required.'],403);
  $pending=SupplyVendor::with(['orders.payments'])->where('status','pending')->latest()->get()->map(fn($v)=>$this->vendorPayload($v));
  $approved=SupplyVendor::with(['orders.payments'])->where('status','approved')->latest('updated_at')->limit(50)->get()->map(fn($v)=>$this->vendorPayload($v));
  $pinResets=SupplyVendor::with(['orders.payments'])->whereNotNull('pin_reset_requested_at')->latest('pin_reset_requested_at')->get()->map(fn($v)=>$this->vendorPayload($v));
  return response()->json(['count'=>$pending->count(),'vendors'=>$pending,'approved'=>$approved,'pin_reset_count'=>$pinResets->count(),'pin_reset_vendors'=>$pinResets,'total_count'=>$pending->count()+$pinResets->count()]); }
 private function vendorPayload(SupplyVendor $v): array { $orders=$v->relationLoaded('orders')?$v->orders:$v->orders()->with('payments')->get();
  return ['id'=>$v->id,'shop_name'=>$v->shop_name,'owner_name'=>$v->owner_name,'mobile'=>$v->mobile,'whatsapp'=>$v->whatsapp,'district'=>$v->district,'thana'=>$v->thana,'address'=>$v->address,'profile_image'=>$v->profile_image,'status'=>$v->status??'approved','is_active'=>(bool)$v->is_active,'registered_at'=>optional($v->created_at)->toDateTimeString(),'last_login_at'=>optional($v->last_login_at)->toDateTimeString(),'pin_reset_requested_at'=>optional($v->pin_reset_requested_at)->toDateTimeString(),'orders_count'=>$orders->count(),'total_sales'=>(float)$orders->sum('delivered_total'),'total_due'=>(float)$orders->sum(fn($o)=>$o->due()),'wa_approval_link'=>($v->status??'approved')==='approved'?$this->approvalWaLink($v):null]; }
 private function approvalWaLink(SupplyVendor $vendor): string { $num=$vendor->whatsapp?:$vendor->mobile; if(str_starts_with($num,'0')) $num='88'.$num;
  $greet=$vendor->owner_name?trim($vendor->owner_name).' bhai':$vendor->shop_name;
  return 'https://wa.me/'.$num.'?text='.urlencode("Assalamu Alaikum {$greet}, your shop {$vendor->shop_name} Upokoron Supply vendor account is approved. Login here: https://supply.upokoron.com with your mobile number and PIN. Delivery is always free."); }
 private function approveVendor(SupplyVendor $vendor): string { $vendor->forceFill(['status'=>'approved','is_active'=>true])->save(); app(SupplyVendorUserLink::class)->link($vendor); return $this->approvalWaLink($vendor); }
 public function vendorApproveApi(Request $r, SupplyVendor $vendor){ if(!$r->user() || !$r->user()->canAccessAdmin()) return response()->json(['message'=>'Admin access required.'],403);
  $wa=$this->approveVendor($vendor); return response()->json(['message'=>'Vendor approved.','vendor'=>$this->vendorPayload($vendor->fresh()),'wa_link'=>$wa]); }
 public function vendorRejectApi(Request $r, SupplyVendor $vendor){ if(!$r->user() || !$r->user()->canAccessAdmin()) return response()->json(['message'=>'Admin access required.'],403);
  $vendor->forceFill(['status'=>'rejected','is_active'=>false])->save(); return response()->json(['message'=>'Vendor registration rejected.','vendor'=>$this->vendorPayload($vendor->fresh())]); }
 private function pinNotifyWaLink(SupplyVendor $vendor): string { $num=$vendor->whatsapp?:$vendor->mobile; if(str_starts_with($num,'0')) $num='88'.$num;
  $greet=$vendor->owner_name?trim($vendor->owner_name).' bhai':$vendor->shop_name;
  return 'https://wa.me/'.$num.'?text='.urlencode("Assalamu Alaikum {$greet}, your new PIN for {$vendor->shop_name} Upokoron Supply account has been set. We will share the PIN with you personally. Login here: https://supply.upokoron.com with your mobile number and new PIN."); }
 private function setVendorPin(SupplyVendor $vendor, string $pin): string { $vendor->forceFill(['pin_hash'=>Hash::make($pin),'pin_reset_requested_at'=>null,'remember_token_hash'=>null])->save(); return $this->pinNotifyWaLink($vendor); }
 public function vendorSetPinApi(Request $r, SupplyVendor $vendor){ if(!$r->user() || !$r->user()->canAccessAdmin()) return response()->json(['message'=>'Admin access required.'],403);
  $r->validate(['pin'=>'required|string|min:4|max:32']);
  $wa=$this->setVendorPin($vendor,$r->pin); return response()->json(['message'=>'New PIN set. Share it with the vendor personally.','vendor'=>$this->vendorPayload($vendor->fresh()),'wa_link'=>$wa]); }
 public function vendorSetPin(Request $r, SupplyVendor $vendor){ $r->validate(['pin'=>'required|string|min:4|max:32']);
  $wa=$this->setVendorPin($vendor,$r->pin);
  return redirect()->route('supply.admin.vendor',$vendor)->with('success','New PIN set. Share it with the vendor personally, then send the WhatsApp notice below.')->with('pin_wa_link',$wa); }
 public function logout(Request $r){ Auth::logout(); $r->session()->invalidate(); $r->session()->regenerateToken(); return redirect()->route('supply.admin.login'); }
 public function dashboard(){
  $orders=SupplyOrder::with(['vendor','items','payments'])->latest()->limit(20)->get();
  $stats=['pending'=>SupplyOrder::where('status','pending')->count(),'vendors'=>SupplyVendor::where('is_active',true)->count(),'pendingVendors'=>SupplyVendor::where('status','pending')->count(),'pinResets'=>SupplyVendor::whereNotNull('pin_reset_requested_at')->count(),'products'=>SupplyProduct::where('is_active',true)->count(),'exchanges'=>SupplyExchange::whereIn('status',['requested','waiting'])->count(),
   'sales'=>(float)SupplyOrder::sum('delivered_total'),'due'=>SupplyOrder::with('payments')->where('delivered_total','>',0)->get()->sum(fn($o)=>$o->due())];
  return view('supply.admin_dashboard',['orders'=>$orders,'stats'=>$stats,'tasks'=>$this->tasks()]);
 }
 private function tasks(): array {
  return ['pendingOrders'=>SupplyOrder::with('vendor')->where('status','pending')->latest()->get(),
   'exchanges'=>SupplyExchange::with(['vendor','item'])->whereIn('status',['requested','waiting','ready'])->latest()->get(),
   'dueOrders'=>SupplyOrder::with(['vendor','payments'])->where('delivered_total','>',0)->whereNotNull('due_date')->where('due_date','<=',now()->addDays(2)->toDateString())->get()->filter(fn($o)=>$o->due()>0),
   'pendingVendors'=>SupplyVendor::where('status','pending')->count(),'pinResets'=>SupplyVendor::whereNotNull('pin_reset_requested_at')->count(),'lowStock'=>SupplyProduct::with(['variation.product','variation.inventory'])->where('is_active',true)->get()->filter(fn($p)=>$p->available()<=5)];
 }
 public function tasksPage(){ return view('supply.admin_tasks',['tasks'=>$this->tasks()]); }
 // Vendors
 public function vendors(Request $r){ $q=trim((string)$r->query('q','')); $vendors=SupplyVendor::when($q,fn($x)=>$x->where('shop_name','like',"%$q%")->orWhere('mobile','like',"%$q%"))->orderBy('shop_name')->paginate(50)->withQueryString(); return view('supply.admin_vendors',['vendors'=>$vendors,'q'=>$q]); }
 public function vendorForm(?SupplyVendor $vendor=null){ return view('supply.admin_vendor_form',['vendor'=>$vendor,'districts'=>BangladeshAreas::districts(),'thanas'=>BangladeshAreas::thanas()]); }
 private function vendorData(Request $r, ?SupplyVendor $vendor=null): array { $r->validate(['shop_name'=>'required|string|max:255','owner_name'=>'nullable|string|max:255','mobile'=>'required|string|max:30','whatsapp'=>'nullable|string|max:30','district'=>'nullable|string','thana'=>'nullable|string','address'=>'nullable|string|max:500','pin'=>($vendor?'nullable':'required').'|string|min:4|max:32']);
  return $r->only(['shop_name','owner_name','mobile','whatsapp','district','thana','address']); }
 public function vendorStore(Request $r){ $data=$this->vendorData($r); $data['mobile']=preg_replace('/\D/','',$data['mobile']); $data['whatsapp']=$data['whatsapp']?preg_replace('/\D/','',$data['whatsapp']):$data['mobile']; $data['pin_hash']=Hash::make($r->pin);
  $vendor=SupplyVendor::create($data); app(SupplyVendorUserLink::class)->link($vendor); session(['supply_welcome_pin_'.$vendor->id=>$r->pin]);
  return redirect()->route('supply.admin.vendor',$vendor)->with('success','Vendor saved. Send the WhatsApp welcome message below.'); }
 public function vendorApprove(SupplyVendor $vendor){ $wa=$this->approveVendor($vendor);
  return redirect()->route('supply.admin.vendor',$vendor)->with('success','Vendor approved.')->with('wa_link',$wa); }
 public function vendorReject(SupplyVendor $vendor){ $vendor->forceFill(['status'=>'rejected','is_active'=>false])->save();
  return redirect()->route('supply.admin.vendors')->with('success','Vendor registration rejected.'); }
 public function vendorShow(SupplyVendor $vendor){ $vendor->load(['orders.items','orders.payments','exchanges.item']); $pin=session('supply_welcome_pin_'.$vendor->id); $wa=null;
  if($pin){ $greet=$vendor->owner_name?trim($vendor->owner_name).' bhai':$vendor->shop_name; $msg="Assalamu Alaikum {$greet}, welcome to Upokoron Supply. Your shop: {$vendor->shop_name}.\nOrder here: https://supply.upokoron.com\nLogin mobile: {$vendor->mobile}\nPIN: {$pin}\nDelivery is always free. For help call 01928835756.";
   $num=$vendor->whatsapp?:$vendor->mobile; if(str_starts_with($num,'0')) $num='88'.$num; $wa='https://wa.me/'.$num.'?text='.urlencode($msg); }
  return view('supply.admin_vendor',['vendor'=>$vendor,'waLink'=>$wa,'approvalWaLink'=>($vendor->status??'approved')==='approved'?$this->approvalWaLink($vendor):null,'products'=>SupplyProduct::with(['variation.product','variation.inventory'])->where('is_active',true)->orderByDesc('id')->get()]); }
 public function vendorUpdate(Request $r, SupplyVendor $vendor){ $data=$this->vendorData($r,$vendor); $data['mobile']=preg_replace('/\D/','',$data['mobile']); $data['whatsapp']=$data['whatsapp']?preg_replace('/\D/','',$data['whatsapp']):$data['mobile'];
  $pinWa=null;
  if($r->filled('pin')){ $data['pin_hash']=Hash::make($r->pin); $data['pin_reset_requested_at']=null; $data['remember_token_hash']=null; }
  $data['is_active']=$r->boolean('is_active',true); $vendor->update($data); app(SupplyVendorUserLink::class)->link($vendor);
  if($r->filled('pin')) $pinWa=$this->pinNotifyWaLink($vendor->fresh());
  return redirect()->route('supply.admin.vendor',$vendor)->with('success',$pinWa?'Vendor updated. New PIN set — share it personally, then send the WhatsApp notice below.':'Vendor updated.')->with('pin_wa_link',$pinWa); }
 // Products & categories
 public function products(Request $r){ app(SupplyCatalogueSync::class)->syncIfStale(); $q=trim((string)$r->query('q','')); $filter=$r->query('filter');
  $supply=SupplyProduct::with(['variation.product.primaryImage','variation.product.images','variation.inventory','category'])
   ->when($filter==='price_pending',fn($x)=>$x->where('bulk_price','<=',0)->where('is_active',true))
   ->when($q,fn($x)=>$x->whereHas('variation',fn($v)=>$v->where('sku','like',"%$q%")->orWhereHas('product',fn($pr)=>$pr->where('name','like',"%$q%"))))
   ->orderByRaw('CASE WHEN bulk_price<=0 THEN 0 ELSE 1 END')->orderByDesc('id')->paginate(50)->withQueryString();
  $pricePending=SupplyProduct::where('is_active',true)->where('bulk_price','<=',0)->count();
  $variations=ProductVariation::with(['product.category','inventory'])->where('is_active',true)->when($q,fn($x)=>$x->where('sku','like',"%$q%")->orWhereHas('product',fn($p)=>$p->where('name','like',"%$q%")))->orderByDesc('id')->limit(50)->get();
  return view('supply.admin_products',['supply'=>$supply,'variations'=>$variations,'categories'=>SupplyCategory::orderBy('name')->get(),'q'=>$q,'filter'=>$filter,'pricePending'=>$pricePending]); }
 public function productStore(Request $r){ $r->validate(['product_variation_id'=>'required|exists:product_variations,id','bulk_price'=>'required|numeric|min:0','supply_category_id'=>'nullable|exists:supply_categories,id']);
  SupplyProduct::updateOrCreate(['product_variation_id'=>$r->product_variation_id],['bulk_price'=>$r->bulk_price,'supply_category_id'=>$r->supply_category_id,'is_active'=>true]); ProductVariation::where('id',$r->product_variation_id)->update(['supply_price'=>$r->bulk_price>0?$r->bulk_price:null,'supply_visible'=>true]);
  return back()->with('success','Wholesale product saved.'); }
 public function productUpdate(Request $r, SupplyProduct $product){ $r->validate(['bulk_price'=>'required|numeric|min:0','supply_category_id'=>'nullable|exists:supply_categories,id']); $product->update(['bulk_price'=>$r->bulk_price,'supply_category_id'=>$r->supply_category_id,'is_active'=>$r->boolean('is_active')]); $product->variation?->update(['supply_price'=>$r->bulk_price>0?$r->bulk_price:null,'supply_visible'=>$r->boolean('is_active')]); return back()->with('success','Product updated.'); }
 public function categories(){ return view('supply.admin_categories',['categories'=>SupplyCategory::withCount('products')->orderBy('name')->get()]); }
 public function categoryStore(Request $r){ $r->validate(['name'=>'required|string|max:255']); SupplyCategory::create(['name'=>$r->name]); return back()->with('success','Category created.'); }
 public function categoryUpdate(Request $r, SupplyCategory $category){ $r->validate(['name'=>'required|string|max:255']); $category->update(['name'=>$r->name,'is_active'=>$r->boolean('is_active',true)]); return back()->with('success','Category updated.'); }
 public function categoryDelete(Request $r, SupplyCategory $category){ if($r->filled('move_to')){ SupplyProduct::where('supply_category_id',$category->id)->update(['supply_category_id'=>$r->move_to]); } else { SupplyProduct::where('supply_category_id',$category->id)->update(['supply_category_id'=>null]); } $category->delete(); return back()->with('success','Category deleted.'); }
 // Orders
 public function orders(Request $r){ $status=$r->query('status'); $orders=SupplyOrder::with(['vendor','items','payments'])->when($status,fn($x)=>$x->where('status',$status))->latest()->paginate(40)->withQueryString(); return view('supply.admin_orders',['orders'=>$orders,'status'=>$status]); }
 public function orderCreate(Request $r, SupplyOrderService $svc){ $r->validate(['supply_vendor_id'=>'required|exists:supply_vendors,id']); $lines=[];
  foreach((array)$r->input('qty',[]) as $id=>$qty){ if((int)$qty>0) $lines[]=['supply_product_id'=>(int)$id,'quantity'=>(int)$qty]; }
  if(!$lines) return back()->withErrors(['qty'=>'Enter quantity for at least one product.']);
  $order=$svc->createOrder(SupplyVendor::findOrFail($r->supply_vendor_id),$lines,'admin',$r->input('note'));
  return redirect()->route('supply.admin.order',$order)->with('success','Order created for vendor.'); }
 public function order(SupplyOrder $order){ $order->load(['vendor','items','payments','exchanges.item']); return view('supply.order_detail',['order'=>$order,'isAdmin'=>true,'vendor'=>$order->vendor]); }
 public function orderAction(Request $r, SupplyOrder $order, SupplyOrderService $svc){ $order->load('items');
  try{ match($r->input('action')){ 'confirm'=>$svc->confirm($order), 'pack'=>$svc->pack($order), 'deliver'=>$svc->deliver($order,(array)$r->input('deliver',[])), 'cancel'=>$svc->cancel($order), default=>throw new \InvalidArgumentException('Unknown action.') }; }
  catch(\Throwable $e){ return back()->withErrors(['action'=>$e->getMessage()]); }
  return back()->with('success','Order updated.'); }
 public function orderEdit(Request $r, SupplyOrder $order){ $order->load('items');
  foreach((array)$r->input('items',[]) as $id=>$vals){ $item=$order->items->firstWhere('id',(int)$id); if(!$item) continue;
   $item->quantity=max($item->delivered_quantity,(int)($vals['quantity']??$item->quantity)); $item->unit_price=(float)($vals['unit_price']??$item->unit_price); $item->save(); }
  $order->refresh(); $order->load('items'); $order->total=$order->items->sum(fn($i)=>(float)$i->unit_price*$i->quantity);
  $order->delivered_total=$order->items->sum(fn($i)=>(float)$i->unit_price*$i->delivered_quantity);
  if($r->filled('status')) $order->status=$r->status; $order->note=$r->input('note',$order->note); $order->log('Order edited by admin'); $order->save();
  return back()->with('success','Order edited. Confirm again to adjust stock reservation if quantity increased.'); }
 public function payment(Request $r, SupplyOrder $order){ $r->validate(['amount'=>'required|numeric|min:0.01','method'=>'nullable|string']); $order->payments()->create(['amount'=>$r->amount,'method'=>$r->method?:'cash','note'=>$r->note]); $order->log('Payment received: '.$r->amount); $order->save(); return back()->with('success','Payment recorded.'); }
 public function exchangeAction(Request $r, SupplyExchange $exchange, SupplyOrderService $svc){ $exchange->load('item');
  try{ if($r->action==='approve') $svc->approveExchange($exchange); elseif($r->action==='complete') $svc->completeExchange($exchange); elseif($r->action==='reject'){ $exchange->status='rejected'; $exchange->save(); } }
  catch(\Throwable $e){ return back()->withErrors(['exchange'=>$e->getMessage()]); }
  return back()->with('success','Exchange updated: '.$exchange->fresh()->status); }
 public function reports(){ $orders=SupplyOrder::with(['vendor','payments'])->where('delivered_total','>',0)->latest()->get();
  return view('supply.admin_reports',['orders'=>$orders,'sales'=>$orders->sum('delivered_total'),'cost'=>$orders->sum('cost_total'),'collection'=>$orders->sum(fn($o)=>$o->paid()),'due'=>$orders->sum(fn($o)=>$o->due()),'defective'=>SupplyExchange::with('item')->where('status','completed')->get()]); }
 public function export(string $type){ $rows=[]; $name=$type.'.csv';
  if($type==='vendors'){ $rows[]=['shop_name','owner_name','mobile','whatsapp','district','thana','address']; foreach(SupplyVendor::all() as $v) $rows[]=[$v->shop_name,$v->owner_name,$v->mobile,$v->whatsapp,$v->district,$v->thana,$v->address]; }
  elseif($type==='products'){ $rows[]=['sku','name','bulk_price','available']; foreach(SupplyProduct::with(['variation.product','variation.inventory'])->get() as $p) $rows[]=[$p->variation?->sku,$p->name(),$p->bulk_price,$p->available()]; }
  else { $rows[]=['order_id','vendor','status','total','delivered_total','due','due_date','created_at']; foreach(SupplyOrder::with(['vendor','payments'])->get() as $o) $rows[]=[$o->id,$o->vendor?->shop_name,$o->status,$o->total,$o->delivered_total,$o->due(),$o->due_date,$o->created_at]; }
  return response()->streamDownload(function() use ($rows){ $out=fopen('php://output','w'); foreach($rows as $row) fputcsv($out,$row); fclose($out); },$name,['Content-Type'=>'text/csv']); }
 public function import(Request $r){ $r->validate(['type'=>'required|in:vendors,products','file'=>'required|file']);
  $handle=fopen($r->file('file')->getRealPath(),'r'); $header=fgetcsv($handle); $count=0; $errors=[];
  while(($row=fgetcsv($handle))!==false){ $d=array_combine($header,$row); if(!$d) continue;
   try{ if($r->type==='vendors'){ if(empty($d['mobile'])||empty($d['shop_name'])) continue; SupplyVendor::updateOrCreate(['mobile'=>preg_replace('/\D/','',$d['mobile'])],['shop_name'=>$d['shop_name'],'owner_name'=>$d['owner_name']??null,'whatsapp'=>preg_replace('/\D/','',$d['whatsapp']??$d['mobile']),'district'=>$d['district']??null,'thana'=>$d['thana']??null,'address'=>$d['address']??null,'pin_hash'=>Hash::make($d['pin']??'1234')]); }
    else { $var=ProductVariation::where('sku',$d['sku']??'')->first(); if(!$var||!isset($d['bulk_price'])){ $errors[]='SKU not found: '.($d['sku']??''); continue; } SupplyProduct::updateOrCreate(['product_variation_id'=>$var->id],['bulk_price'=>$d['bulk_price'],'is_active'=>true]); }
    $count++; }catch(\Throwable $e){ $errors[]=$e->getMessage(); } }
  fclose($handle); return back()->with('success',"Imported $count rows. ".implode(' ',$errors)); }
}
