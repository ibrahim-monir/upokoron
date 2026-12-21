@php($taskTotal=$tasks['pendingOrders']->count()+$tasks['exchanges']->count()+$tasks['dueOrders']->count()+$tasks['lowStock']->count()+($tasks['pendingVendors']??0)+($tasks['pinResets']??0))
<style>
.tasks-card{padding:16px 14px}
.tasks-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px}
.tasks-head h2{margin:0;font-size:18px}
.tasks-total{background:#ff2e1f;color:#fff;border-radius:999px;padding:3px 12px;font-size:13px;font-weight:900}
.tasks-total.clear{background:#16a34a}
.task-chips{display:grid;grid-template-columns:repeat(3,1fr);gap:9px}
.task-chip{display:block;text-decoration:none;color:#14213d;background:#f8fafc;border:1.5px solid #e2e8f0;border-radius:16px;padding:11px 8px;text-align:center}
.task-chip .ic{display:grid;place-items:center;width:38px;height:38px;margin:0 auto 6px;border-radius:12px;background:#fff3e6;color:#ea580c}
.task-chip .ic svg{width:20px;height:20px}
.task-chip b{display:block;font-size:19px;line-height:1.1;font-weight:900}
.task-chip span{font-size:11px;font-weight:800;color:#64748b;line-height:1.25;display:block}
.task-chip.hot{background:#fff7ed;border-color:#f97316}
.task-chip.hot b{color:#c2410c}
.task-chip.blue .ic{background:#eff6ff;color:#2563eb}.task-chip.purple .ic{background:#faf5ff;color:#9333ea}
.task-chip.red .ic{background:#fef2f2;color:#dc2626}.task-chip.green .ic{background:#f0fdf4;color:#16a34a}
.task-sec{margin-top:16px}
.task-sec h3{margin:0 0 8px;font-size:14px;display:flex;justify-content:space-between;align-items:center}
.task-sec h3 a{font-size:12px;color:#ff2e1f;text-decoration:none;font-weight:800}
.task-row{display:flex;align-items:center;gap:10px;background:#f8fafc;border:1px solid #e8eef6;border-radius:14px;padding:10px 12px;margin-bottom:8px;text-decoration:none;color:#14213d}
.task-row .tr-main{flex:1;min-width:0}
.task-row b{display:block;font-size:13.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.task-row .tr-sub{font-size:12px;color:#64748b;font-weight:600}
.task-row .tr-amt{font-weight:900;font-size:13.5px;white-space:nowrap;text-align:right}
.task-row .tr-amt small{display:block;font-size:11px;color:#b91c1c;font-weight:800}
.task-wa{display:inline-block;background:#128c4a;color:#fff;border-radius:999px;padding:6px 12px;font-size:12px;font-weight:800;text-decoration:none;white-space:nowrap}
.st-badge{border-radius:999px;padding:3px 10px;font-size:11px;font-weight:900;text-transform:capitalize;white-space:nowrap;background:#e8eefb;color:#1e40af}
.st-pending{background:#fff7ed;color:#c2410c}.st-confirmed{background:#eff6ff;color:#1d4ed8}.st-packing{background:#faf5ff;color:#7e22ce}
.st-delivered{background:#f0fdf4;color:#15803d}.st-partially_delivered{background:#fefce8;color:#a16207}.st-cancelled{background:#fef2f2;color:#b91c1c}
.st-requested{background:#fff7ed;color:#c2410c}.st-waiting{background:#fefce8;color:#a16207}.st-ready{background:#eff6ff;color:#1d4ed8}.st-completed{background:#f0fdf4;color:#15803d}
</style>
<div class="card tasks-card">
<div class="tasks-head"><h2>Today's Tasks</h2><span class="tasks-total {{ $taskTotal===0?'clear':'' }}">{{ $taskTotal===0?'All clear':$taskTotal.' open' }}</span></div>
<div class="task-chips">
<a class="task-chip {{ $tasks['pendingOrders']->count()>0?'hot':'' }}" href="{{ route('supply.admin.orders') }}"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.6"/><circle cx="17" cy="20" r="1.6"/><path d="M2 3h3l2.6 12.5a1 1 0 0 0 1 .5h8.9a1 1 0 0 0 1-.8L20 7H6"/></svg></span><b>{{ $tasks['pendingOrders']->count() }}</b><span>Pending orders</span></a>
<a class="task-chip purple {{ $tasks['exchanges']->count()>0?'hot':'' }}" href="#task-exchanges"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h13M13 3l4 4-4 4M20 17H7M11 13l-4 4 4 4"/></svg></span><b>{{ $tasks['exchanges']->count() }}</b><span>Exchanges</span></a>
<a class="task-chip red {{ $tasks['dueOrders']->count()>0?'hot':'' }}" href="#task-due"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg></span><b>{{ $tasks['dueOrders']->count() }}</b><span>Due reminder</span></a>
<a class="task-chip blue {{ ($tasks['pendingVendors']??0)>0?'hot':'' }}" href="{{ route('supply.admin.vendors') }}"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 3-5.5 6.5-5.5s6.5 1.9 6.5 5.5"/><path d="M16 5.5a3.5 3.5 0 0 1 0 6.6M18.5 14.9c2 .8 3 2.4 3 5.1"/></svg></span><b>{{ $tasks['pendingVendors']??0 }}</b><span>Vendor approvals</span></a>
<a class="task-chip red {{ ($tasks['pinResets']??0)>0?'hot':'' }}" href="{{ route('supply.admin.vendors') }}"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="15" r="4.5"/><path d="m11.2 11.8 8.3-8.3M16 6l3 3M13.5 8.5l2.5 2.5"/></svg></span><b>{{ $tasks['pinResets']??0 }}</b><span>PIN resets</span></a>
<a class="task-chip green {{ $tasks['lowStock']->count()>0?'hot':'' }}" href="{{ route('supply.admin.products') }}"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/></svg></span><b>{{ $tasks['lowStock']->count() }}</b><span>Low stock</span></a>
</div>
@if($tasks['pendingOrders']->isNotEmpty())
<div class="task-sec" id="task-pending"><h3>Pending orders <a href="{{ route('supply.admin.orders') }}">View all →</a></h3>
@foreach($tasks['pendingOrders']->take(10) as $o)<a class="task-row" href="{{ route('supply.admin.order',$o) }}"><span class="tr-main"><b>#{{ $o->id }} · {{ $o->vendor?->shop_name ?? 'Vendor' }}</b><span class="tr-sub">{{ $o->vendor?->thana }} · {{ $o->created_at?->format('d M, h:i A') }}</span></span><span class="tr-amt">৳{{ number_format($o->total,2) }}</span><span class="st-badge st-{{ $o->status }}">{{ str_replace('_',' ',$o->status) }}</span></a>@endforeach
</div>@endif
@if($tasks['exchanges']->isNotEmpty())
<div class="task-sec" id="task-exchanges"><h3>Exchanges</h3>
@foreach($tasks['exchanges']->take(10) as $ex)<a class="task-row" href="{{ route('supply.admin.order',$ex->order_id) }}"><span class="tr-main"><b>{{ $ex->vendor?->shop_name ?? 'Vendor' }}</b><span class="tr-sub">Order #{{ $ex->order_id }} · {{ $ex->item?->product_name }} ×{{ $ex->quantity }}</span></span><span class="st-badge st-{{ $ex->status }}">{{ str_replace('_',' ',$ex->status) }}</span></a>@endforeach
</div>@endif
@if($tasks['dueOrders']->isNotEmpty())
<div class="task-sec" id="task-due"><h3>Due reminder <span style="font-size:12px;color:#64748b">due within 2 days / overdue</span></h3>
@foreach($tasks['dueOrders']->take(10) as $o)<div class="task-row"><a class="tr-main" style="text-decoration:none;color:#14213d" href="{{ route('supply.admin.order',$o) }}"><b>#{{ $o->id }} · {{ $o->vendor?->shop_name ?? 'Vendor' }}</b><span class="tr-sub">Due date {{ $o->due_date?->format('d M Y') }}</span></a><span class="tr-amt">৳{{ number_format($o->due(),2) }}<small>Due</small></span><a class="task-wa" target="_blank" href="https://wa.me/{{ str_starts_with($o->vendor?->whatsapp?:($o->vendor?->mobile??''),'0')?'88'.($o->vendor?->whatsapp?:$o->vendor?->mobile):($o->vendor?->whatsapp?:$o->vendor?->mobile) }}?text={{ urlencode('Assalamu Alaikum '.($o->vendor?->owner_name?trim($o->vendor->owner_name).' bhai':($o->vendor?->shop_name??'')).', Upokoron Supply due reminder for '.($o->vendor?->shop_name??'').': Order #'.$o->id.', Due Tk '.number_format($o->due(),2).', due date '.($o->due_date?->format('d M Y')??'').'. Thank you.') }}">WhatsApp</a></div>@endforeach
</div>@endif
@if($tasks['lowStock']->isNotEmpty())
<div class="task-sec" id="task-lowstock"><h3>Low stock <a href="{{ route('supply.admin.products') }}">Products →</a></h3>
@foreach($tasks['lowStock']->take(10) as $p)<a class="task-row" href="{{ route('supply.admin.products') }}"><span class="tr-main"><b>{{ $p->name() }}</b><span class="tr-sub">{{ $p->variation?->sku }}</span></span><span class="tr-amt">{{ $p->available() }}<small>left</small></span></a>@endforeach
@if($tasks['lowStock']->count()>10)<p class="muted" style="margin:4px 2px">+ {{ $tasks['lowStock']->count()-10 }} more low-stock products</p>@endif
</div>@endif
@if($taskTotal===0)<p class="muted" style="text-align:center;margin:14px 0 2px">No pending orders, exchanges, dues or approvals. All clear for today.</p>@endif
</div>
