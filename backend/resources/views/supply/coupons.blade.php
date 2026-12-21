@extends('supply.layout')@section('content')
@include('supply._back',['href'=>$vendor?route('supply.home'):route('supply.guest'),'label'=>$vendor?'Back to Home':'Back to Products'])
<h1 style="margin:6px 2px 2px">Coupons</h1>
<div class="card" style="text-align:center;padding:28px 18px">
<div style="display:grid;place-items:center;width:64px;height:64px;margin:0 auto 12px;border-radius:50%;background:#fff3e6;color:#e11d1d"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9V7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a3 3 0 0 0 0 6v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a3 3 0 0 0 0-6z"/><path d="M13 5v2m0 4v2m0 4v2"/></svg></div>
<strong style="font-size:17px">No coupons available right now</strong>
<p class="muted">There is no active coupon for vendor orders at the moment. Your bulk price already includes the vendor discount — see current offers and flash sale deals instead.</p>
<a class="btn" href="{{ route('supply.offers') }}">View Offers</a>
<a class="btn secondary" href="{{ route('supply.flash') }}">Flash Sale</a>
@unless($vendor)<p class="muted" style="margin-top:14px">Registered vendor? <a href="{{ route('supply.login') }}">Login</a> to see bulk prices.</p>@endunless
</div>
@endsection
