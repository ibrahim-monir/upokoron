@extends('supply.layout')@section('content')
@include('supply._back',['href'=>$vendor?route('supply.home'):route('supply.guest'),'label'=>$vendor?'Back to Home':'Back to Products'])
<h1 style="margin:6px 2px 2px">{{ $title }}</h1>
<p class="muted" style="margin:0 2px 12px">{{ $subtitle }}@unless($vendor) Login as a vendor to see bulk price and order.@endunless</p>
@if($products->isEmpty())
<div class="card" style="text-align:center"><strong>No products here yet.</strong><p class="muted">New vendor offers are added as bulk prices are set. Call <a href="tel:01928835756">01928835756</a> for help.</p><a class="btn secondary" href="{{ $vendor?route('supply.home'):route('supply.guest') }}">Browse all products</a></div>
@else
<div class="grid">@foreach($products as $p)@php($retail=(float)($p->variation?->selling_price ?? 0))@php($off=($p->bulk_price>0 && $retail>$p->bulk_price) ? round((1-$p->bulk_price/$retail)*100) : 0)<div class="card p-card"><div class="p-imgwrap">@if($off>0)<span class="p-badge">− {{ $off }}%</span>@endif<img loading="lazy" src="{{ $p->imageUrl() ?: 'https://upokoron.com/banners/banner-accessories.webp' }}" alt="{{ $p->name() }}"></div><strong class="p-title">{{ $p->name() }}</strong>
@if($vendor)
@if($p->bulk_price>0)<div class="price">৳{{ number_format($p->bulk_price,2) }}@if($retail>$p->bulk_price)<span class="old">৳{{ number_format($retail,2) }}</span>@endif</div>@else<div class="price">Call for price</div>@endif
@else
<div class="price">Vendor price after login</div>
@endif
<div class="muted">{{ $p->available()>0 ? 'In stock' : 'Out of stock' }} · {{ $p->variation?->sku }}@if($p->category) · {{ $p->category->name }}@endif</div>
@if($vendor && $p->bulk_price>0)<form method="post" action="{{ route('supply.cart.add') }}">@csrf<input type="hidden" name="supply_product_id" value="{{ $p->id }}">
<div class="qty-stepper"><button type="button" aria-label="Decrease quantity" onclick="var i=document.getElementById('qty-{{ $p->id }}');i.value=Math.max(1,(parseInt(i.value)||1)-1)">−</button><input name="quantity" type="number" min="1" value="1" id="qty-{{ $p->id }}" inputmode="numeric"><button type="button" aria-label="Increase quantity" onclick="var i=document.getElementById('qty-{{ $p->id }}');i.value=(parseInt(i.value)||0)+1">+</button></div>
<div class="qtybtns">@foreach([10,20,50,100] as $n)<button type="button" onclick="document.getElementById('qty-{{ $p->id }}').value={{ $n }}">+{{ $n }}</button>@endforeach</div>
<button>Add to cart</button></form>
@elseif($vendor)<a class="btn secondary p-cta" href="tel:01928835756">Call 01928835756</a>
@else<a class="btn p-cta" href="{{ route('supply.login') }}">Login to see price</a>@endif
</div>@endforeach</div>
{{ $products->links() }}
@endif
@endsection
