@extends('supply.layout')@section('content')
<form method="get" class="card"><input name="q" value="{{ $q }}" placeholder="Search product / পণ্য খুঁজুন / SKU"><button>Search</button>
<div><a class="badge" href="{{ route('supply.home') }}">All</a>@foreach($categories as $c)<a class="badge" href="{{ route('supply.home',['category'=>$c->id]) }}">{{ $c->name }}</a>@endforeach</div></form>
@if($lastOrder)<form method="post" action="{{ route('supply.repeat') }}">@csrf<button class="secondary">Repeat last order (#{{ $lastOrder->id }})</button></form>@endif
<a class="promo-banner" href="#products"><img src="https://upokoron.com/banners/supply-big-deals.webp" alt="Big Deals — bulk electronics, free delivery" loading="lazy"></a>
<a class="promo-banner" href="#products"><img src="https://upokoron.com/banners/supply-flash-sale.webp" alt="Flash Sale — top gadgets, limited stock" loading="lazy"></a>
<a class="promo-banner" href="#products"><img src="https://upokoron.com/banners/supply-free-delivery.webp" alt="Free Delivery — every order" loading="lazy"></a>
<div class="shortcuts"><div><i><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="8" width="18" height="4"/><path d="M5 12v9h14v-9M12 8v13M12 8s-4 0-4-2.5S12 3 12 8zm0 0s4 0 4-2.5S12 3 12 8z"/></svg></i>Offers</div><div><i><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9V7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a3 3 0 0 0 0 6v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a3 3 0 0 0 0-6z"/><path d="M13 5v2m0 4v2m0 4v2"/></svg></i>Coupons</div><div><i><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 4 14h6l-1 8 9-12h-6l1-8z"/></svg></i>Flash Sale</div><div><i><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg></i>Categories</div></div>
<div class="sec" id="products"><h2>Today's Deals</h2><a href="#">See All →</a></div>
<div class="grid">@foreach($products as $p)<div class="card"><img loading="lazy" src="{{ $p->imageUrl() ?: 'https://upokoron.com/banners/banner-accessories.webp' }}" alt="{{ $p->name() }}">
<span class="heart"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20.5S3 15 3 8.8A4.8 4.8 0 0 1 12 6a4.8 4.8 0 0 1 9 2.8C21 15 12 20.5 12 20.5z"/></svg></span><strong class="p-title">{{ $p->name() }}</strong>@if(($frequent[$p->id]??0)>0)<span class="badge">Frequent</span>@endif
@if($p->bulk_price>0)<div class="price">৳{{ number_format($p->bulk_price,2) }}</div>@else<div class="price">Call for price</div>@endif<div class="muted">{{ $p->available()>0 ? 'In stock' : 'Out of stock' }} · {{ $p->variation?->sku }}</div>
@if($p->bulk_price>0)<form method="post" action="{{ route('supply.cart.add') }}">@csrf<input type="hidden" name="supply_product_id" value="{{ $p->id }}">
<input name="quantity" type="number" min="1" value="1" id="qty-{{ $p->id }}">
<div class="qtybtns">@foreach([10,20,50,100] as $n)<button type="button" onclick="document.getElementById('qty-{{ $p->id }}').value={{ $n }}">+{{ $n }}</button>@endforeach</div>
<button>Add to cart</button></form>@else<a class="btn secondary" href="tel:01928835756">Call 01928835756</a>@endif</div>@endforeach</div>
{{ $products->links() }}
@if($cart)<div class="sticky"><h3>Cart</h3><form method="post" action="{{ route('supply.cart.set') }}">@csrf
@php($total=0)
@foreach($cart as $id=>$qty)@php($p=\App\Models\SupplyProduct::find($id)) @php($total += $p ? $p->bulk_price*$qty : 0)
@if($p)<div>{{ $p->name() }} — ৳{{ number_format($p->bulk_price,2) }} × <input style="width:90px;display:inline" type="number" min="0" name="qty[{{ $id }}]" value="{{ $qty }}"></div>@endif
@endforeach
<button class="secondary">Update cart</button></form>
<div class="price">Total: ৳{{ number_format($total,2) }} · Delivery: Free</div>
<form method="post" action="{{ route('supply.checkout') }}">@csrf<input name="note" placeholder="Note (optional)"><button style="width:100%">Place order</button></form></div>@endif
@endsection