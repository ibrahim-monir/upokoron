@extends('supply.layout')@section('content')
@php($isAdmin=$isAdmin??false)
@include('supply._back',['href'=>($isAdmin??false)?route('supply.admin.orders'):route('supply.orders'),'label'=>'Back to Orders'])
<div class="card"><h1 class="inv-title">Invoice / Order #{{ $order->id }}</h1>
<p><strong>Upokoron</strong><br><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/></svg> Ibrahim Monir<br><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px" aria-hidden="true"><path d="M12 21s-7-5.5-7-11a7 7 0 0 1 14 0c0 5.5-7 11-7 11z"/><circle cx="12" cy="10" r="3"/></svg> Bason, Gazipur City<br><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 2 .7 2.9a2 2 0 0 1-.5 2.1L8.1 10a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.9.5 2.9.7a2 2 0 0 1 1.6 1.9z"/></svg> <a href="tel:01928835756">01928835756</a><br><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg> <a href="https://www.upokoron.com">www.upokoron.com</a></p>
<p>Vendor: {{ $order->vendor?->shop_name ?? $vendor?->shop_name ?? 'Vendor' }} ({{ $order->vendor?->mobile ?? $vendor?->mobile ?? '' }})<br>Status: <span class="badge">{{ ucwords(str_replace('_',' ',$order->status)) }}</span></p>
@php($steps=['pending'=>'Order','confirmed'=>'Confirm','packing'=>'Packing','delivered'=>'Delivery'])
<div class="inv-steps">@foreach($steps as $k=>$label)<span class="badge" @if($order->status===$k || ($k==='delivered'&&$order->status==='partially_delivered')) style="background:#0b2a5b;color:#fff" @endif>{{ $label }}</span>@if(!$loop->last)<span class="arr">→</span>@endif @endforeach</div>
<div class="inv-items">
@foreach($order->items as $i)
<div class="inv-item">
<div class="inv-name">{{ $i->product_name }}</div>
@if($i->sku)<div class="inv-sku">{{ $i->sku }}</div>@endif
<div class="inv-meta">
<div><small>Price</small><b>৳{{ number_format((float)$i->unit_price,2) }}</b></div>
<div><small>Qty</small><b>{{ $i->quantity }}</b></div>
<div><small>Delivered</small><b>{{ $i->delivered_quantity }}</b></div>
<div class="remain {{ ($i->quantity-$i->delivered_quantity)<=0 ? 'done' : '' }}"><small>Remaining</small><b>{{ $i->quantity-$i->delivered_quantity }}</b></div>
</div>
@if($isAdmin)
<label class="inv-deliver">Deliver now <input form="deliver-form" type="number" min="0" max="{{ $i->quantity-$i->delivered_quantity }}" name="deliver[{{ $i->id }}]" value="{{ $i->quantity-$i->delivered_quantity }}"></label>
@endif
</div>
@endforeach
</div>
<div class="inv-totals">
<div class="row"><span>Order total</span><b>৳{{ number_format((float)$order->total,2) }}</b></div>
<div class="row"><span>Delivered total</span><b>৳{{ number_format((float)$order->delivered_total,2) }}</b></div>
<div class="row"><span>Paid</span><b>৳{{ number_format((float)$order->paid(),2) }}</b></div>
<div class="row"><span>Delivery charge</span><span class="free">Free</span></div>
<div class="row due"><span>Due@if($order->due_date) ({{ \Illuminate\Support\Carbon::parse($order->due_date)->format('d M Y') }})@endif</span><b>৳{{ number_format((float)$order->due(),2) }}</b></div>
</div>
@if($order->note)<p>Note: {{ $order->note }}</p>@endif</div>
@if($isAdmin)
<div class="card"><h3>Actions</h3>
<form method="post" action="{{ route('supply.admin.order.action',$order) }}">@csrf<button name="action" value="confirm">Confirm (reserve stock)</button><button name="action" value="pack" class="secondary">Packing</button><button name="action" value="cancel" style="background:#b00020">Cancel</button></form>
<form id="deliver-form" method="post" action="{{ route('supply.admin.order.action',$order) }}">@csrf<input type="hidden" name="action" value="deliver"><button class="green">Record delivery (partial allowed)</button></form>
<a class="btn green" target="_blank" href="https://wa.me/{{ str_starts_with(($order->vendor?->whatsapp?:$order->vendor?->mobile??''),'0') ? '88'.(($order->vendor?->whatsapp?:$order->vendor?->mobile??'')) : (($order->vendor?->whatsapp?:$order->vendor?->mobile??'')) }}?text={{ urlencode('Assalamu Alaikum '.($order->vendor?->owner_name?trim($order->vendor->owner_name).' bhai':($order->vendor?->shop_name??'Vendor')).', Upokoron Supply Order #'.$order->id.' status: '.$order->status.'. Total Tk '.number_format((float)$order->total,2).', Due Tk '.number_format((float)$order->due(),2)) }}">WhatsApp vendor</a></div>
<div class="card"><h3>Record payment</h3><form method="post" action="{{ route('supply.admin.order.payment',$order) }}">@csrf<input name="amount" type="number" step="0.01" required placeholder="Amount"><select name="method"><option>cash</option><option>bkash</option><option>nagad</option><option>bank</option></select><input name="note" placeholder="Note"><button>Save payment</button></form></div>
<div class="card"><h3>Edit order</h3><form method="post" action="{{ route('supply.admin.order.edit',$order) }}">@csrf
@foreach($order->items as $i)<div>{{ $i->product_name }} Qty <input style="width:80px;display:inline" type="number" name="items[{{ $i->id }}][quantity]" value="{{ $i->quantity }}"> Price <input style="width:100px;display:inline" type="number" step="0.01" name="items[{{ $i->id }}][unit_price]" value="{{ $i->unit_price }}"></div>@endforeach
<select name="status">@foreach(['pending','confirmed','packing','partially_delivered','delivered','cancelled'] as $s)<option @selected($order->status===$s)>{{ $s }}</option>@endforeach</select>
<input name="note" value="{{ $order->note }}" placeholder="Note"><button>Save edit</button></form></div>
@endif
<div class="card"><h3>Exchange</h3>
@foreach($order->exchanges as $ex)<p>#{{ $ex->id }} {{ $ex->item?->product_name ?? 'Product' }} × {{ $ex->quantity }} — <span class="badge">{{ ucwords($ex->status) }}</span> {{ $ex->reason }}
@if($isAdmin)<form method="post" action="{{ route('supply.admin.exchange.action',$ex) }}" style="display:inline">@csrf<button name="action" value="approve">Approve</button><button name="action" value="complete" class="green">Complete</button><button name="action" value="reject" class="secondary">Reject</button></form>@endif</p>@endforeach
@if(!$isAdmin && $order->items->sum('delivered_quantity')>0)<form method="post" action="{{ route('supply.exchange',$order) }}">@csrf
<select name="supply_order_item_id">@foreach($order->items->where('delivered_quantity','>',0) as $i)<option value="{{ $i->id }}">{{ $i->product_name }} (delivered {{ $i->delivered_quantity }})</option>@endforeach</select>
<input name="quantity" type="number" min="1" value="1"><input name="reason" required placeholder="Reason"><button>Request exchange</button></form>@endif</div>
@if(!empty($order->history) && is_array($order->history))<div class="card"><h3>History</h3>@foreach($order->history as $h)<div class="muted">{{ is_array($h)?($h['at']??''):'' }} — {{ is_array($h)?($h['message']??''): $h }}</div>@endforeach</div>@endif
@endsection