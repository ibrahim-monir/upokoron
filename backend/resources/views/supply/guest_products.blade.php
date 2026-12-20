@extends('supply.layout')@section('content')
<div class="card" style="text-align:center"><h1>Products</h1><p class="muted">Guest mode — view all products. Login to see price and place order.</p><a class="btn" href="{{ route('supply.login') }}">Vendor Login</a></div>
<form method="get" class="card"><input name="q" value="{{ $q }}" placeholder="Search product / পণ্য খুঁজুন / SKU"><button>Search</button>
<div><a class="badge" href="{{ route('supply.guest') }}">All</a>@foreach($categories as $c)<a class="badge" href="{{ route('supply.guest',['category'=>$c->id]) }}">{{ $c->name }}</a>@endforeach</div></form>
<div class="promo"><h2>Big Deals</h2><p>Bulk electronics, free delivery</p><a href="#products">Shop Now →</a></div>
<div class="shortcuts"><div><i>🎁</i>Offers</div><div><i>🎟️</i>Coupons</div><div><i>⚡</i>Flash Sale</div><div><i>▦</i>Categories</div></div>
<div class="sec" id="products"><h2>Today's Deals</h2><a href="#">See All →</a></div>
<div class="grid">@foreach($products as $p)<div class="card">@if($p->imageUrl())<img loading="lazy" src="{{ $p->imageUrl() }}" alt="{{ $p->name() }}">@endif
<span class="heart">♡</span><strong>{{ $p->name() }}</strong>
<div class="muted">{{ $p->available()>0 ? 'In stock' : 'Out of stock' }} · {{ $p->variation?->sku }}</div>
<div class="price">Login to see price</div></div>@endforeach</div>
@if($products->isEmpty())<div class="card" style="text-align:center">No products yet. Call <a href="tel:01928835756">01928835756</a></div>@endif
{{ $products->links() }}
@endsection
