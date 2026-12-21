@extends('supply.layout')@section('content')
<form method="get" class="card search-card"><div class="searchbar"><input name="q" value="{{ $q }}" placeholder="Search product / পণ্য খুঁজুন / SKU"><button>Search</button></div>
<div class="cat-scroll"><a class="badge {{ empty($cat)?'on':'' }}" href="{{ route('supply.home') }}">All</a>@foreach($categories as $c)<a class="badge {{ ($cat??null)==$c->id?'on':'' }}" href="{{ route('supply.home',['category'=>$c->id]) }}">{{ $c->name }}</a>@endforeach</div></form>
@if($lastOrder)<form method="post" action="{{ route('supply.repeat') }}">@csrf<button class="secondary">Repeat last order (#{{ $lastOrder->id }})</button></form>@endif
<div class="shortcuts"><div><i><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="8" width="18" height="4"/><path d="M5 12v9h14v-9M12 8v13M12 8s-4 0-4-2.5S12 3 12 8zm0 0s4 0 4-2.5S12 3 12 8z"/></svg></i>Offers</div><div><i><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9V7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a3 3 0 0 0 0 6v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a3 3 0 0 0 0-6z"/><path d="M13 5v2m0 4v2m0 4v2"/></svg></i>Coupons</div><div><i><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 4 14h6l-1 8 9-12h-6l1-8z"/></svg></i>Flash Sale</div><div><i><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg></i>Categories</div></div>
<div class="sec" id="products"><h2>Today's Deals</h2><a href="#">See All →</a></div>
<div class="grid">@foreach($products as $p)@php($retail=(float)($p->variation?->selling_price ?? 0))@php($off=($p->bulk_price>0 && $retail>$p->bulk_price) ? round((1-$p->bulk_price/$retail)*100) : 0)<div class="card p-card"><div class="p-imgwrap">@if($off>0)<span class="p-badge">− {{ $off }}%</span>@endif<img loading="lazy" src="{{ $p->imageUrl() ?: 'https://upokoron.com/banners/banner-accessories.webp' }}" alt="{{ $p->name() }}"><span class="heart"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20.5S3 15 3 8.8A4.8 4.8 0 0 1 12 6a4.8 4.8 0 0 1 9 2.8C21 15 12 20.5 12 20.5z"/></svg></span></div><strong class="p-title">{{ $p->name() }}</strong>@if(($frequent[$p->id]??0)>0)<span class="badge" style="margin:4px 12px 0;align-self:flex-start">Frequent</span>@endif
@if($p->bulk_price>0)<div class="price">৳{{ number_format($p->bulk_price,2) }}@if($retail>$p->bulk_price)<span class="old">৳{{ number_format($retail,2) }}</span>@endif</div>@else<div class="price">Call for price</div>@endif<div class="muted">{{ $p->available()>0 ? 'In stock' : 'Out of stock' }} · {{ $p->variation?->sku }}</div>
<div class="p-rating"><svg viewBox="0 0 24 24" fill="{{ ($p->variation?->product?->rating_avg ?? 0)>0 ? '#fbbf24' : 'none' }}" stroke="{{ ($p->variation?->product?->rating_avg ?? 0)>0 ? '#fbbf24' : '#cbd5e1' }}" stroke-width="2" aria-hidden="true"><path d="M12 2l2.9 6.3 6.9.8-5.1 4.7 1.4 6.8L12 17.2 5.9 20.6l1.4-6.8L2.2 9.1l6.9-.8z"/></svg><span>{{ number_format($p->variation?->product?->rating_avg ?? 0,1) }}/5 ({{ $p->variation?->product?->rating_count ?? 0 }})</span></div>
@if($p->bulk_price>0)<form method="post" action="{{ route('supply.cart.add') }}">@csrf<input type="hidden" name="supply_product_id" value="{{ $p->id }}">
<div class="qty-stepper"><button type="button" aria-label="Decrease quantity" onclick="var i=document.getElementById('qty-{{ $p->id }}');i.value=Math.max(1,(parseInt(i.value)||1)-1)">−</button><input name="quantity" type="number" min="1" value="1" id="qty-{{ $p->id }}" inputmode="numeric"><button type="button" aria-label="Increase quantity" onclick="var i=document.getElementById('qty-{{ $p->id }}');i.value=(parseInt(i.value)||0)+1">+</button></div>
<div class="qtybtns">@foreach([10,20,50,100] as $n)<button type="button" onclick="document.getElementById('qty-{{ $p->id }}').value={{ $n }}">+{{ $n }}</button>@endforeach</div>
<button>Add to cart</button></form>@else<a class="btn secondary p-cta" href="tel:01928835756">Call 01928835756</a>@endif</div>@endforeach</div>
{{ $products->links() }}
@if($cart)
<div class="cart-sheet" id="vendor-cart">
<div class="cart-head"><h3>Your Cart</h3><span class="cart-count">{{ array_sum($cart) }} pcs</span><span class="cart-free">Delivery Free</span></div>
<form method="post" action="{{ route('supply.cart.set') }}">@csrf
@php($total=0)
@foreach($cart as $id=>$qty)
@php($p=\App\Models\SupplyProduct::find($id))
@php($total += $p ? $p->bulk_price*$qty : 0)
@if($p)
<div class="cart-line">
<img loading="lazy" src="{{ $p->imageUrl() ?: 'https://upokoron.com/banners/banner-accessories.webp' }}" alt="{{ $p->name() }}">
<div class="cl-main">
<div class="cl-name">{{ $p->name() }}</div>
<div class="cl-unit">৳{{ number_format($p->bulk_price,2) }} / pc</div>
<div class="cl-sub" id="cart-sub-{{ $id }}">৳{{ number_format($p->bulk_price*$qty,2) }}</div>
</div>
<div class="cart-stepper">
<button type="button" aria-label="Decrease quantity" onclick="cartQty({{ $id }},-1)">−</button>
<input type="number" min="0" inputmode="numeric" name="qty[{{ $id }}]" value="{{ $qty }}" id="cart-qty-{{ $id }}" data-price="{{ $p->bulk_price }}" data-init="{{ $qty }}" oninput="cartRecalc()">
<button type="button" aria-label="Increase quantity" onclick="cartQty({{ $id }},1)">+</button>
</div>
</div>
@endif
@endforeach
<p class="cart-hint">Quantity change kore age Update cart chapun — 0 dile item remove hobe. Tarpor Place order.</p>
<button class="cart-update">Update cart</button>
</form>
<div class="cart-summary">
<div class="row"><span>Subtotal</span><b id="cart-subtotal">৳{{ number_format($total,2) }}</b></div>
<div class="row"><span>Delivery charge</span><span class="free">Free</span></div>
@if(($due??0)>0)
<div class="row"><span>Previous due</span><b>৳{{ number_format($due,2) }}</b></div>
@endif
<div class="row total"><span>Total</span><b id="cart-total">৳{{ number_format($total,2) }}</b></div>
</div>
<form method="post" action="{{ route('supply.checkout') }}" onsubmit="var b=this.querySelector('.cart-place');b.disabled=true;b.textContent='Placing order…';">@csrf
<div class="cart-note"><label for="cart-note">Order note (optional)</label><input id="cart-note" name="note" placeholder="Note (optional)"></div>
<div class="cart-placebar"><button class="cart-place">Place order · <span id="cart-place-total">৳{{ number_format($total,2) }}</span></button></div>
</form>
</div>
<script>
function cartFmt(n){return '৳'+n.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});}
function cartRecalc(){var total=0,dirty=false;document.querySelectorAll('#vendor-cart input[name^="qty["]').forEach(function(i){var q=Math.max(0,parseInt(i.value)||0);if(q!==(parseInt(i.dataset.init)||0))dirty=true;var sub=q*(parseFloat(i.dataset.price)||0);total+=sub;var el=document.getElementById('cart-sub-'+i.id.replace('cart-qty-',''));if(el)el.textContent=cartFmt(sub);});['cart-subtotal','cart-total','cart-place-total'].forEach(function(id){var e=document.getElementById(id);if(e)e.textContent=cartFmt(total);});var b=document.querySelector('#vendor-cart .cart-place');if(b){if(!b.dataset.label)b.dataset.label=b.innerHTML;if(dirty){b.disabled=true;b.textContent='Age Update cart chapun';}else{b.disabled=false;b.innerHTML=b.dataset.label;var e=document.getElementById('cart-place-total');if(e)e.textContent=cartFmt(total);}}}
function cartQty(id,d){var i=document.getElementById('cart-qty-'+id);if(!i)return;i.value=Math.max(0,(parseInt(i.value)||0)+d);cartRecalc();}
</script>
@endif
@endsection
