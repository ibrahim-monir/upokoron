@extends('supply.layout')@section('content')
<form method="get" class="card"><input name="q" value="{{ $q }}" placeholder="Search product / পণ্য খুঁজুন / SKU"><button>Search</button>
<div><a class="badge" href="{{ route('supply.home') }}">All</a>@foreach($categories as $c)<a class="badge" href="{{ route('supply.home',['category'=>$c->id]) }}">{{ $c->name }}</a>@endforeach</div></form>
@if($lastOrder)<form method="post" action="{{ route('supply.repeat') }}">@csrf<button class="secondary">Repeat last order (#{{ $lastOrder->id }})</button></form>@endif
<div class="promo"><h2>Big Deals</h2><p>Bulk electronics, free delivery</p><a href="#products">Shop Now →</a></div>
<div class="shortcuts"><div><i>🎁</i>Offers</div><div><i>🎟️</i>Coupons</div><div><i>⚡</i>Flash Sale</div><div><i>▦</i>Categories</div></div>
<div class="sec" id="products"><h2>Today's Deals</h2><a href="#">See All →</a></div>
<div class="grid">@foreach($products as $p)<div class="card">@if($p->imageUrl())<img loading="lazy" src="{{ $p->imageUrl() }}" alt="{{ $p->name() }}">@endif
<span class="heart">♡</span><strong>{{ $p->name() }}</strong>@if(($frequent[$p->id]??0)>0)<span class="badge">★ Frequent</span>@endif
<div class="price">৳{{ number_format($p->bulk_price,2) }}</div><div class="muted">Stock: {{ rtrim(rtrim(number_format($p->available(),3),'0'),'.') }} · {{ $p->variation?->sku }}</div>
<form method="post" action="{{ route('supply.cart.add') }}">@csrf<input type="hidden" name="supply_product_id" value="{{ $p->id }}">
<input name="quantity" type="number" min="1" value="1" id="qty-{{ $p->id }}">
<div class="qtybtns">@foreach([10,20,50,100] as $n)<button type="button" onclick="document.getElementById('qty-{{ $p->id }}').value={{ $n }}">+{{ $n }}</button>@endforeach</div>
<button>Add to cart</button></form></div>@endforeach</div>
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