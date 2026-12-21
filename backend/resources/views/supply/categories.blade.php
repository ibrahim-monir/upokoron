@extends('supply.layout')@section('content')
@include('supply._back',['href'=>$vendor?route('supply.home'):route('supply.guest'),'label'=>$vendor?'Back to Home':'Back to Products'])
<h1 style="margin:6px 2px 2px">Categories</h1>
<p class="muted" style="margin:0 2px 12px">Tap a category to see its products.</p>
{{-- cat-card-fix-v1: wide promo banners carry baked-in text; object-fit:cover in a
     half-width card cropped that text ("ccessories", "ools & lectrical") and the
     inline .cb span clipped the count. Cards now use a no-text gradient initial
     tile, and name + count are block-level with wrapping room. --}}
<style>
.cat-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.cat-card{display:flex;flex-direction:column;min-width:0;background:#fff;border-radius:18px;overflow:hidden;text-decoration:none;color:#14213d;box-shadow:0 4px 14px rgba(15,23,42,.07)}
.cat-art{position:relative;height:76px;flex:0 0 76px;display:flex;align-items:center;justify-content:center;overflow:hidden}
.cat-art:before,.cat-art:after{content:"";position:absolute;border-radius:50%;background:rgba(255,255,255,.14)}
.cat-art:before{width:96px;height:96px;right:-34px;top:-46px}
.cat-art:after{width:58px;height:58px;left:-20px;bottom:-34px}
.cat-art i{position:relative;z-index:1;width:46px;height:46px;border-radius:50%;background:rgba(255,255,255,.22);border:1.5px solid rgba(255,255,255,.55);color:#fff;font-style:normal;font-weight:900;font-size:21px;display:flex;align-items:center;justify-content:center}
.cat-art svg{width:24px;height:24px}
.cat-card .cb{display:block;padding:11px 12px 12px;box-sizing:border-box}
.cat-card b{display:block;font-size:14px;line-height:1.3;min-height:36px;overflow-wrap:anywhere}
.cat-card .cnt{display:block;margin-top:3px;font-size:12px;line-height:1.35;color:#64748b;font-weight:700;overflow-wrap:anywhere}
</style>
@php($catGradients=['linear-gradient(135deg,#0b2a5b,#2563eb)','linear-gradient(135deg,#ff2e1f,#ff7a00)','linear-gradient(135deg,#0f766e,#22c55e)','linear-gradient(135deg,#7c3aed,#db2777)','linear-gradient(135deg,#b45309,#f59e0b)','linear-gradient(135deg,#0369a1,#06b6d4)'])
@if($categories->isEmpty())
<div class="card" style="text-align:center"><strong>No categories yet.</strong><p class="muted">Call <a href="tel:01928835756">01928835756</a> for help.</p></div>
@else
<div class="cat-grid">
<a class="cat-card" href="{{ $vendor?route('supply.home'):route('supply.guest') }}"><span class="cat-art" style="background:{{ $catGradients[1] }}"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.8"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.8"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.8"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.8"/></svg></i></span><span class="cb"><b>All Products</b><span class="cnt">Browse everything</span></span></a>
@foreach($categories as $c)<a class="cat-card" href="{{ route('supply.category',$c) }}"><span class="cat-art" style="background:{{ $catGradients[$loop->index % count($catGradients)] }}"><i>{{ mb_strtoupper(mb_substr(trim($c->name),0,1)) }}</i></span><span class="cb"><b>{{ $c->name }}</b><span class="cnt">{{ $c->products_count }} {{ $c->products_count===1?'product':'products' }}</span></span></a>@endforeach
</div>
@endif
@endsection
