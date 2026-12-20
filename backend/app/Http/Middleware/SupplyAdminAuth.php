<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class SupplyAdminAuth {
 public function handle(Request $request, Closure $next) {
  $user=$request->user();
  if(!$user || !$user->canAccessAdmin()) return redirect()->route('supply.admin.login');
  view()->share('supplyAdmin',$user);
  return $next($request);
 }
}
