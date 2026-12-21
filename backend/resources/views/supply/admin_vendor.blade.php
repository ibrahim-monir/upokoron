@extends('supply.layout')@section('content')<div class="card">@if($vendor->profile_image)<img src="{{ $vendor->profile_image }}" alt="{{ $vendor->shop_name }}" style="width:88px;height:88px;object-fit:cover;border-radius:16px">@endif<h1>{{ $vendor->shop_name }}</h1>
<span class="badge">{{ ucfirst($vendor->status ?? 'approved') }}</span> @if($vendor->pin_reset_requested_at)<span class="badge">PIN reset requested</span>@endif
<table>
<tr><td><strong>Owner</strong></td><td>{{ $vendor->owner_name ?: '—' }}</td></tr>
<tr><td><strong>Mobile</strong></td><td><a href="tel:{{ $vendor->mobile }}">{{ $vendor->mobile }}</a></td></tr>
<tr><td><strong>WhatsApp</strong></td><td>{{ $vendor->whatsapp ?: '—' }}</td></tr>
<tr><td><strong>District</strong></td><td>{{ $vendor->district ?: '—' }}</td></tr>
<tr><td><strong>Thana / Upazila</strong></td><td>{{ $vendor->thana ?: '—' }}</td></tr>
<tr><td><strong>Shop address</strong></td><td>{{ $vendor->address ?: '—' }}</td></tr>
<tr><td><strong>Registered</strong></td><td>{{ optional($vendor->created_at)->format('d M Y, h:i A') }}</td></tr>
<tr><td><strong>Last login</strong></td><td>{{ $vendor->last_login_at ? $vendor->last_login_at->format('d M Y, h:i A') : 'Never' }}</td></tr>
<tr><td><strong>Orders</strong></td><td>{{ $vendor->orders->count() }} · Delivered sales ৳{{ number_format($vendor->orders->sum('delivered_total'),2) }} · Due ৳{{ number_format($vendor->orders->sum(fn($o)=>$o->due()),2) }}</td></tr>
</table>
@if(($vendor->status??'approved')==='pending')<form method="post" action="{{ route('supply.admin.vendor.approve',$vendor) }}" style="display:inline">@csrf<button class="green">Approve vendor</button></form>
<form method="post" action="{{ route('supply.admin.vendor.reject',$vendor) }}" style="display:inline" onsubmit="return confirm('Reject this registration?')">@csrf<button class="secondary">Reject</button></form>@endif
@if(session('pin_wa_link'))<a class="btn green" target="_blank" rel="noopener" href="{{ session('pin_wa_link') }}">Send WhatsApp notice (PIN not included)</a>@endif
<div class="card" style="border:2px solid {{ $vendor->pin_reset_requested_at ? '#dc2626' : '#e2e8f0' }}"><h3>Set new PIN manually</h3>
@if($vendor->pin_reset_requested_at)<p class="muted"><strong>PIN reset requested</strong> {{ $vendor->pin_reset_requested_at->format('d M Y, h:i A') }}. Set a new PIN below, then share it with the vendor personally. The PIN is never sent automatically.</p>@else<p class="muted">Set a new PIN for this vendor. Share it personally — it is never sent automatically.</p>@endif
<form method="post" action="{{ route('supply.admin.vendor.set-pin',$vendor) }}">@csrf<label>New PIN<input name="pin" type="password" inputmode="numeric" required minlength="4" maxlength="32" placeholder="Minimum 4 digits" autocomplete="new-password"></label><button>Set new PIN</button></form></div>
@if($approvalWaLink ?? null)<a class="btn green" target="_blank" rel="noopener" href="{{ $approvalWaLink }}">Send / Resend approval message on WhatsApp</a>@endif
<a class="btn secondary" href="{{ route('supply.admin.vendor.edit',$vendor) }}">Edit vendor / reset PIN</a>
@if($waLink)<a class="btn green" target="_blank" href="{{ $waLink }}">Send WhatsApp welcome (login + PIN)</a>@else<p class="muted">To resend login details, edit vendor and set a new PIN, then send WhatsApp welcome.</p>@endif</div>
<div class="card"><h3>Create order for this vendor</h3><form method="post" action="{{ route('supply.admin.order.create') }}">@csrf<input type="hidden" name="supply_vendor_id" value="{{ $vendor->id }}">
@foreach($products as $p)<div>{{ $p->name() }} — @if($p->bulk_price>0)৳{{ number_format($p->bulk_price,2) }} (stock {{ $p->available() }}) <input style="width:90px;display:inline" type="number" min="0" name="qty[{{ $p->id }}]" placeholder="Qty">@else<span class="badge" style="background:#fdecec;color:#b91c1c">Price pending — set bulk price in Products first</span>@endif</div>@endforeach
<input name="note" placeholder="Note"><button>Create order</button></form></div>
<h2>Orders</h2>@foreach($vendor->orders as $o)<div class="card"><a href="{{ route('supply.admin.order',$o) }}">Order #{{ $o->id }}</a> <span class="badge">{{ $o->status }}</span> Total ৳{{ number_format($o->total,2) }} Due ৳{{ number_format($o->due(),2) }}</div>@endforeach
<h2>Exchanges</h2>@foreach($vendor->exchanges as $ex)<div class="card">{{ $ex->item->product_name }} ×{{ $ex->quantity }} <span class="badge">{{ $ex->status }}</span> {{ $ex->reason }}</div>@endforeach@endsection