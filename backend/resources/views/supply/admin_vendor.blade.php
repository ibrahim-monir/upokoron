@extends('supply.layout')@section('content')
@include('supply._back',['href'=>route('supply.admin.vendors'),'label'=>'Back to Vendors'])
<style>
.vd-card{background:#fff;border-radius:16px;padding:14px;margin:0 0 10px;box-shadow:0 1px 4px rgba(15,23,42,.05);border:1px solid #eef2f7;box-sizing:border-box;max-width:100%;overflow:hidden}
.vd-head{display:flex;gap:11px;align-items:center;min-width:0}
.vd-avatar{width:58px;height:58px;border-radius:50%;object-fit:cover;flex-shrink:0;background:#fff3e6;border:2px solid #ffe4cc}
.vd-initials{width:58px;height:58px;border-radius:50%;flex-shrink:0;display:grid;place-items:center;background:linear-gradient(135deg,#ff2e1f,#ff7a00);color:#fff;font-size:19px;font-weight:800}
.vd-title{min-width:0;flex:1}
.vd-title h1{font-size:19px;line-height:1.25;margin:0;color:#14213d;overflow-wrap:anywhere}
.vd-badges{display:flex;flex-wrap:wrap;gap:5px;margin-top:6px}
.vd-badge{font-size:10.5px;font-weight:800;border-radius:999px;padding:4px 9px;line-height:1.2}
.vd-badge.approved{background:#e6f7ec;color:#15803d}.vd-badge.pending{background:#fff7e6;color:#b45309}.vd-badge.rejected{background:#fdecec;color:#b91c1c}.vd-badge.other{background:#e8eefb;color:#0b2a5b}.vd-badge.pin{background:#fdecec;color:#b91c1c}
.vd-info{margin-top:12px;border-top:1px solid #f1f5f9}
.vd-row{display:flex;gap:12px;padding:8px 0;border-bottom:1px solid #f8fafc;font-size:12.5px;line-height:1.45}
.vd-row:last-child{border-bottom:0}
.vd-label{width:104px;flex-shrink:0;color:#94a3b8;font-weight:700}
.vd-value{flex:1;min-width:0;color:#1e293b;overflow-wrap:anywhere;word-break:break-word}
.vd-value a{color:#0b2a5b;text-decoration:none;font-weight:700}
.vd-actions{display:flex;flex-wrap:wrap;gap:6px;margin-top:12px}
.vd-actions .btn,.vd-actions button{font-size:12px;padding:9px 14px;margin:0;max-width:100%;white-space:normal;text-align:center;box-sizing:border-box}
.vd-actions form{display:inline;margin:0}
.vd-green{background:#128c4a!important}
.vd-pin{border:2px solid #e2e8f0}
.vd-pin.alert{border-color:#dc2626}
.vd-pin h3,.vd-card h3{font-size:15px;margin:0 0 6px;color:#14213d}
.vd-pin p{font-size:12px;line-height:1.5;color:#64748b;margin:0 0 10px}
.vd-pin label{font-size:12px;font-weight:700;color:#475569}
.vd-pin input{font-size:14px;padding:11px 12px;margin:5px 0 9px}
.vd-pin button{font-size:12.5px;padding:10px 16px;margin:0}
.vd-note{font-size:11.5px;color:#94a3b8;line-height:1.5;margin:10px 0 0}
.vd-sec{font-size:16px;margin:16px 2px 8px;color:#14213d}
.vd-prod{display:flex;gap:10px;align-items:center;padding:9px 0;border-bottom:1px solid #f1f5f9;font-size:12.5px;line-height:1.45}
.vd-prod:last-of-type{border-bottom:0}
.vd-prod-main{flex:1;min-width:0;overflow-wrap:anywhere}
.vd-prod-price{color:#64748b;font-size:11.5px}
.vd-prod input{width:72px;flex-shrink:0;margin:0;padding:9px;font-size:13px;text-align:center}
.vd-price-pending{display:inline-block;background:#fdecec;color:#b91c1c;font-size:10.5px;font-weight:800;border-radius:999px;padding:4px 8px}
.vd-order-form input[name=note]{font-size:13px;padding:11px 12px;margin:10px 0 9px}
.vd-order-form>button{font-size:12.5px;padding:10px 16px;margin:0}
.vd-item{display:flex;flex-wrap:wrap;gap:6px;align-items:center;font-size:12.5px;line-height:1.5}
.vd-item a{color:#0b2a5b;font-weight:800;text-decoration:none}
.vd-empty{font-size:12.5px;color:#94a3b8}
@media(max-width:380px){.vd-label{width:88px}.vd-title h1{font-size:17px}.vd-avatar,.vd-initials{width:50px;height:50px}}
</style>
@php $status = $vendor->status ?? 'approved'; $initials = collect(preg_split('/\s+/', trim($vendor->owner_name ?: $vendor->shop_name)))->filter()->take(2)->map(fn($w) => mb_strtoupper(mb_substr($w,0,1)))->implode(''); @endphp
<div class="vd-card">
<div class="vd-head">
@if($vendor->profile_image)<img class="vd-avatar" src="{{ $vendor->profile_image }}" alt="{{ $vendor->shop_name }}">@else<span class="vd-initials">{{ $initials ?: 'V' }}</span>@endif
<div class="vd-title"><h1>{{ $vendor->shop_name }}</h1>
<div class="vd-badges"><span class="vd-badge {{ in_array($status,['approved','pending','rejected']) ? $status : 'other' }}">{{ ucfirst($status) }}</span>@if($vendor->pin_reset_requested_at)<span class="vd-badge pin">PIN reset requested</span>@endif</div>
</div></div>
<div class="vd-info">
<div class="vd-row"><span class="vd-label">Owner</span><span class="vd-value">{{ $vendor->owner_name ?: '—' }}</span></div>
<div class="vd-row"><span class="vd-label">Mobile</span><span class="vd-value"><a href="tel:{{ $vendor->mobile }}">{{ $vendor->mobile }}</a></span></div>
<div class="vd-row"><span class="vd-label">WhatsApp</span><span class="vd-value">{{ $vendor->whatsapp ?: '—' }}</span></div>
<div class="vd-row"><span class="vd-label">District</span><span class="vd-value">{{ $vendor->district ?: '—' }}</span></div>
<div class="vd-row"><span class="vd-label">Thana / Upazila</span><span class="vd-value">{{ $vendor->thana ?: '—' }}</span></div>
<div class="vd-row"><span class="vd-label">Shop address</span><span class="vd-value">{{ $vendor->address ?: '—' }}</span></div>
<div class="vd-row"><span class="vd-label">Registered</span><span class="vd-value">{{ optional($vendor->created_at)->format('d M Y, h:i A') }}</span></div>
<div class="vd-row"><span class="vd-label">Last login</span><span class="vd-value">{{ $vendor->last_login_at ? $vendor->last_login_at->format('d M Y, h:i A') : 'Never' }}</span></div>
<div class="vd-row"><span class="vd-label">Orders</span><span class="vd-value">{{ $vendor->orders->count() }} · Delivered sales ৳{{ number_format($vendor->orders->sum('delivered_total'),2) }} · Due ৳{{ number_format($vendor->orders->sum(fn($o)=>$o->due()),2) }}</span></div>
</div>
<div class="vd-actions">
@if($status==='pending')
<form method="post" action="{{ route('supply.admin.vendor.approve',$vendor) }}">@csrf<button class="vd-green">Approve vendor</button></form>
<form method="post" action="{{ route('supply.admin.vendor.reject',$vendor) }}" onsubmit="return confirm('Reject this registration?')">@csrf<button class="secondary">Reject</button></form>
@endif
@if(session('pin_wa_link'))<a class="btn vd-green" target="_blank" rel="noopener" href="{{ session('pin_wa_link') }}">Send WhatsApp notice (PIN not included)</a>@endif
@if($approvalWaLink ?? null)<a class="btn vd-green" target="_blank" rel="noopener" href="{{ $approvalWaLink }}">Send / Resend approval message on WhatsApp</a>@endif
<a class="btn secondary" href="{{ route('supply.admin.vendor.edit',$vendor) }}">Edit vendor / reset PIN</a>
@if($waLink)<a class="btn vd-green" target="_blank" href="{{ $waLink }}">Send WhatsApp welcome (login + PIN)</a>@endif
</div>
@if(!$waLink)<p class="vd-note">To resend login details, edit vendor and set a new PIN, then send WhatsApp welcome.</p>@endif
</div>
<div class="vd-card vd-pin {{ $vendor->pin_reset_requested_at ? 'alert' : '' }}"><h3>Set new PIN manually</h3>
@if($vendor->pin_reset_requested_at)<p><strong>PIN reset requested</strong> {{ $vendor->pin_reset_requested_at->format('d M Y, h:i A') }}. Set a new PIN below, then share it with the vendor personally. The PIN is never sent automatically.</p>@else<p>Set a new PIN for this vendor. Share it personally — it is never sent automatically.</p>@endif
<form method="post" action="{{ route('supply.admin.vendor.set-pin',$vendor) }}">@csrf<label>New PIN<input name="pin" type="password" inputmode="numeric" required minlength="4" maxlength="32" placeholder="Minimum 4 digits" autocomplete="new-password"></label><button>Set new PIN</button></form></div>
<div class="vd-card"><h3>Create order for this vendor</h3><form class="vd-order-form" method="post" action="{{ route('supply.admin.order.create') }}">@csrf<input type="hidden" name="supply_vendor_id" value="{{ $vendor->id }}">
@forelse($products as $p)<div class="vd-prod"><div class="vd-prod-main">{{ $p->name() }}<br>@if($p->bulk_price>0)<span class="vd-prod-price">৳{{ number_format($p->bulk_price,2) }} · stock {{ $p->available() }}</span>@else<span class="vd-price-pending">Price pending — set bulk price in Products first</span>@endif</div>@if($p->bulk_price>0)<input type="number" min="0" name="qty[{{ $p->id }}]" placeholder="Qty">@endif</div>@empty<div class="vd-empty">No products available.</div>@endforelse
<input name="note" placeholder="Note"><button>Create order</button></form></div>
<h2 class="vd-sec">Orders</h2>
@forelse($vendor->orders as $o)<div class="vd-card vd-item"><a href="{{ route('supply.admin.order',$o) }}">Order #{{ $o->id }}</a><span class="vd-badge other">{{ $o->status }}</span><span>Total ৳{{ number_format($o->total,2) }} · Due ৳{{ number_format($o->due(),2) }}</span></div>@empty<div class="vd-card vd-empty">No orders yet.</div>@endforelse
<h2 class="vd-sec">Exchanges</h2>
@forelse($vendor->exchanges as $ex)<div class="vd-card vd-item"><span>{{ $ex->item->product_name }} ×{{ $ex->quantity }}</span><span class="vd-badge other">{{ $ex->status }}</span><span>{{ $ex->reason }}</span></div>@empty<div class="vd-card vd-empty">No exchanges.</div>@endforelse
@endsection
<!-- vendor-details-ui-v3 -->
