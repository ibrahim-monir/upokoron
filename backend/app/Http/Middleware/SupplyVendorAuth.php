<?php
namespace App\Http\Middleware;
use App\Models\SupplyVendor;
use Closure;
use Illuminate\Http\Request;
class SupplyVendorAuth {
 public function handle(Request $request, Closure $next) {
  $vendor=null;
  if($id=$request->session()->get('supply_vendor_id')) $vendor=SupplyVendor::find($id);
  if(!$vendor && $token=$request->cookie('supply_vendor_remember')){
    $vendor=SupplyVendor::where('remember_token_hash',hash('sha256',$token))->first();
    if($vendor) $request->session()->put('supply_vendor_id',$vendor->id);
  }
  if(!$vendor || !$vendor->is_active) return redirect()->route('supply.login');
  $request->attributes->set('supplyVendor',$vendor);
  view()->share('supplyVendor',$vendor);
  return $next($request);
 }
}
