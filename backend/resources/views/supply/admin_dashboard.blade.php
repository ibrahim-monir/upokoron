@extends('supply.layout')@section('content')
<style>
.dash-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:14px 0}
.stat{display:block;background:#fff;border-radius:18px;padding:16px 14px;text-decoration:none;color:#14213d;box-shadow:0 6px 18px rgba(15,23,42,.08);border-top:4px solid #f97316}
.stat .ic{display:grid;place-items:center;width:42px;height:42px;border-radius:13px;background:#fff3e6;color:#ea580c;margin-bottom:10px}
.stat .ic svg{width:22px;height:22px}
.stat b{display:block;font-size:26px;line-height:1.1;font-weight:900}
.stat span{font-size:12.5px;font-weight:700;color:#64748b}
.stat.blue{border-top-color:#2563eb}.stat.blue .ic{background:#eff6ff;color:#2563eb}
.stat.green{border-top-color:#16a34a}.stat.green .ic{background:#f0fdf4;color:#16a34a}
.stat.purple{border-top-color:#9333ea}.stat.purple .ic{background:#faf5ff;color:#9333ea}
.stat.red{border-top-color:#dc2626}.stat.red .ic{background:#fef2f2;color:#dc2626}
.stat.alert{background:linear-gradient(135deg,#fff7ed,#ffedd5);outline:2px solid #f97316}
.dash-actions{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:14px 0}
.dash-actions a{margin:0;text-align:center;padding:14px 8px;font-size:14px}
.ro-head{display:flex;justify-content:space-between;align-items:center;margin:18px 2px 10px}.ro-head h2{margin:0;font-size:18px}.ro-head a{font-size:12px;color:#ff2e1f;font-weight:800;text-decoration:none}
.ro-card{display:block;background:#fff;border-radius:18px;padding:14px;margin:0 0 10px;text-decoration:none;color:#14213d;box-shadow:0 4px 14px rgba(15,23,42,.06)}
.ro-top{display:flex;justify-content:space-between;align-items:flex-start;gap:10px}
.ro-shop{font-size:15px;font-weight:900;line-height:1.3}
.ro-sub{font-size:12px;color:#64748b;font-weight:600;margin-top:2px}
.ro-amounts{display:flex;gap:10px;margin-top:12px}
.ro-amt{flex:1;background:#f8fafc;border:1px solid #e8eef6;border-radius:13px;padding:9px 12px}
.ro-amt span{display:block;font-size:11px;font-weight:800;color:#64748b;text-transform:uppercase;letter-spacing:.04em}
.ro-amt b{font-size:15px;font-weight:900}
.ro-amt.due-hot{background:#fef2f2;border-color:#fecaca}.ro-amt.due-hot b{color:#b91c1c}
.ro-amt.due-clear b{color:#15803d}
</style>
<h1>Dashboard</h1>
@if(($stats['pendingVendors']??0)>0)<div class="card" style="background:linear-gradient(135deg,#fff7ed,#ffedd5);border:2px solid #f97316"><strong>{{ $stats['pendingVendors'] }} vendor registration pending approval</strong><br><a class="btn" href="{{ route('supply.admin.vendors') }}">Review &amp; approve vendors</a></div>@endif
@if(($stats['pinResets']??0)>0)<div class="card" style="background:linear-gradient(135deg,#fef2f2,#fee2e2);border:2px solid #dc2626"><strong>{{ $stats['pinResets'] }} vendor PIN reset request</strong><br><span class="muted">Open the vendor and set a new PIN manually.</span><br><a class="btn" href="{{ route('supply.admin.vendors') }}">Review PIN reset requests</a></div>@endif
<div class="dash-grid">
<a class="stat {{ $stats['pending']>0?'alert':'' }}" href="{{ route('supply.admin.orders') }}"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.6"/><circle cx="17" cy="20" r="1.6"/><path d="M2 3h3l2.6 12.5a1 1 0 0 0 1 .5h8.9a1 1 0 0 0 1-.8L20 7H6"/></svg></span><b>{{ $stats['pending'] }}</b><span>Pending orders</span></a>
<a class="stat blue" href="{{ route('supply.admin.vendors') }}"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 3-5.5 6.5-5.5s6.5 1.9 6.5 5.5"/><path d="M16 5.5a3.5 3.5 0 0 1 0 6.6M18.5 14.9c2 .8 3 2.4 3 5.1"/></svg></span><b>{{ $stats['vendors'] }}</b><span>Vendors</span></a>
<a class="stat green" href="{{ route('supply.admin.products') }}"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/></svg></span><b>{{ $stats['products'] }}</b><span>Wholesale products</span></a>
<a class="stat purple" href="{{ route('supply.admin.tasks') }}"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h13M13 3l4 4-4 4M20 17H7M11 13l-4 4 4 4"/></svg></span><b>{{ $stats['exchanges'] }}</b><span>Open exchanges</span></a>
<a class="stat green" href="{{ route('supply.admin.reports') }}"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/></svg></span><b>৳{{ number_format($stats['sales'],0) }}</b><span>Sales (delivered)</span></a>
<a class="stat red {{ $stats['due']>0?'alert':'' }}" href="{{ route('supply.admin.reports') }}"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg></span><b>৳{{ number_format($stats['due'],0) }}</b><span>Total due</span></a>
</div>
<div class="dash-actions"><a class="btn" href="{{ route('supply.admin.vendor.create') }}">Add vendor</a><a class="btn secondary" href="{{ route('supply.admin.products') }}">Add wholesale product</a><a class="btn secondary" href="{{ route('supply.admin.reports') }}">Reports</a><a class="btn secondary" href="{{ route('supply.admin.categories') }}">Categories</a></div>
@include('supply._tasks',['tasks'=>$tasks])
<div class="ro-head"><h2>Recent orders</h2><a href="{{ route('supply.admin.orders') }}">View all →</a></div>
@forelse($orders as $o)<a class="ro-card" href="{{ route('supply.admin.order',$o) }}"><span class="ro-top"><span><span class="ro-shop">{{ $o->vendor?->shop_name ?? 'Vendor' }}</span><span class="ro-sub" style="display:block">Order #{{ $o->id }} · {{ $o->items->count() }} {{ $o->items->count()===1?'item':'items' }} · {{ $o->created_at?->format('d M Y, h:i A') }}</span></span><span class="st-badge st-{{ $o->status }}">{{ str_replace('_',' ',$o->status) }}</span></span><span class="ro-amounts"><span class="ro-amt"><span>Total</span><b>৳{{ number_format($o->total,2) }}</b></span><span class="ro-amt {{ $o->due()>0?'due-hot':'due-clear' }}"><span>Due</span><b>{{ $o->due()>0?'৳'.number_format($o->due(),2):'No due' }}</b></span></span></a>@empty<div class="card" style="text-align:center"><span class="muted">No orders yet.</span></div>@endforelse
@endsection
