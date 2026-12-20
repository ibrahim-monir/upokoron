@extends('supply.layout')@section('content')
<div class="card"><h1>Invoice / Order #{{ $order->id }}</h1>
<p><strong>Upokoron</strong><br>Owner: Ibrahim Monir<br>Phone: <a href="tel:01928835756">01928835756</a><br>Bason, Gazipur City<br><a href="https://www.upokoron.com">www.upokoron.com</a></p>
<p>Vendor: {{ $order->vendor->shop_name }} ({{ $order->vendor->mobile }})<br>Status: <span class="badge">{{ ucwords(str_replace('_',' ',$order->status)) }}</span></p>
@php($steps=['pending'=>'Order','confirmed'=>'Confirm','packing'=>'Packing','delivered'=>'Delivery'])
<p>@foreach($steps as $k=>$label)<span class="badge" @if($order->status===$k || ($k==='delivered'&&$order->status==='partially_delivered')) style="background:#0b2a5b;color:#fff" @endif>{{ $label }}</span> → @endforeach</p>
<table><tr><th>Product</th><th>Price</th><th>Qty</th><th>Delivered</th><th>Remaining</th>@if($isAdmin)<th>Deliver now</th>@endif</tr>
@foreach($order->items as $i)<tr><td>{{ $i->product_name }}<div class="muted">{{ $i->sku }}</div></td><td>৳{{ number_format($i->unit_price,2) }}</td><td>{{ $i->quantity }}</td><td>{{ $i->delivered_quantity }}</td><td>{{ $i->quantity-$i->delivered_quantity }}</td>
@if($isAdmin)<td><input form="deliver-form" style="width:80px" type="number" min="0" max="{{ $i->quantity-$i->delivered_quantity }}" name="deliver[{{ $i->id }}]" value="{{ $i->quantity-$i->delivered_quantity }}"></td>@endif</tr>@endforeach</table>
<p>Order total: <strong>৳{{ number_format($order->total,2) }}</strong><br>Delivered total: <strong>৳{{ number_format($order->delivered_total,2) }}</strong><br>Paid: ৳{{ number_format($order->paid(),2) }}<br>Due: <strong>৳{{ number_format($order->due(),2) }}</strong>@if($order->due_date) (due {{ $order->due_date->format('d M Y') }})@endif<br>Delivery charge: Free</p>
@if($order->note)<p>Note: {{ $order->note }}</p>@endif</div>
@if($isAdmin)
<div class="card"><h3>Actions</h3>
<form method="post" action="{{ route('supply.admin.order.action',$order) }}">@csrf<button name="action" value="confirm">Confirm (reserve stock)</button><button name="action" value="pack" class="secondary">Packing</button><button name="action" value="cancel" style="background:#b00020">Cancel</button></form>
<form id="deliver-form" method="post" action="{{ route('supply.admin.order.action',$order) }}">@csrf<input type="hidden" name="action" value="deliver"><button class="green">Record delivery (partial allowed)</button></form>
<a class="btn green" target="_blank" href="https://wa.me/{{ str_starts_with($order->vendor->whatsapp?:$order->vendor->mobile,'0') ? '88'.($order->vendor->whatsapp?:$order->vendor->mobile) : ($order->vendor->whatsapp?:$order->vendor->mobile) }}?text={{ urlencode('Upokoron Supply Order #'.$order->id.' status: '.$order->status.'. Total Tk '.number_format($order->total,2).', Due Tk '.number_format($order->due(),2)) }}">WhatsApp vendor</a></div>
<div class="card"><h3>Record payment</h3><form method="post" action="{{ route('supply.admin.order.payment',$order) }}">@csrf<input name="amount" type="number" step="0.01" required placeholder="Amount"><select name="method"><option>cash</option><option>bkash</option><option>nagad</option><option>bank</option></select><input name="note" placeholder="Note"><button>Save payment</button></form></div>
<div class="card"><h3>Edit order</h3><form method="post" action="{{ route('supply.admin.order.edit',$order) }}">@csrf
@foreach($order->items as $i)<div>{{ $i->product_name }} Qty <input style="width:80px;display:inline" type="number" name="items[{{ $i->id }}][quantity]" value="{{ $i->quantity }}"> Price <input style="width:100px;display:inline" type="number" step="0.01" name="items[{{ $i->id }}][unit_price]" value="{{ $i->unit_price }}"></div>@endforeach
<select name="status">@foreach(['pending','confirmed','packing','partially_delivered','delivered','cancelled'] as $s)<option @selected($order->status===$s)>{{ $s }}</option>@endforeach</select>
<input name="note" value="{{ $order->note }}" placeholder="Note"><button>Save edit</button></form></div>
@endif
<div class="card"><h3>Exchange</h3>
@foreach($order->exchanges as $ex)<p>#{{ $ex->id }} {{ $ex->item->product_name }} × {{ $ex->quantity }} — <span class="badge">{{ ucwords($ex->status) }}</span> {{ $ex->reason }}
@if($isAdmin)<form method="post" action="{{ route('supply.admin.exchange.action',$ex) }}" style="display:inline">@csrf<button name="action" value="approve">Approve</button><button name="action" value="complete" class="green">Complete</button><button name="action" value="reject" class="secondary">Reject</button></form>@endif</p>@endforeach
@if(!$isAdmin && $order->items->sum('delivered_quantity')>0)<form method="post" action="{{ route('supply.exchange',$order) }}">@csrf
<select name="supply_order_item_id">@foreach($order->items->where('delivered_quantity','>',0) as $i)<option value="{{ $i->id }}">{{ $i->product_name }} (delivered {{ $i->delivered_quantity }})</option>@endforeach</select>
<input name="quantity" type="number" min="1" value="1"><input name="reason" required placeholder="Reason"><button>Request exchange</button></form>@endif</div>
@if($order->history)<div class="card"><h3>History</h3>@foreach($order->history as $h)<div class="muted">{{ $h['at'] }} — {{ $h['message'] }}</div>@endforeach</div>@endif
@endsection