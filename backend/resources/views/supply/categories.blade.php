@extends('supply.layout')@section('content')
@include('supply._back',['href'=>$vendor?route('supply.home'):route('supply.guest'),'label'=>$vendor?'Back to Home':'Back to Products'])
<h1 style="margin:6px 2px 2px">Categories</h1>
<p class="muted" style="margin:0 2px 12px">Tap a category to see its products.</p>
<style>.cat-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.cat-card{display:block;background:#fff;border-radius:18px;overflow:hidden;text-decoration:none;color:#14213d;box-shadow:0 4px 14px rgba(15,23,42,.07)}.cat-card img{width:100%;height:92px;object-fit:cover;display:block}.cat-card .cb{padding:10px 12px}.cat-card b{display:block;font-size:14px;line-height:1.3}.cat-card span{font-size:12px;color:#64748b;font-weight:700}</style>
@if($categories->isEmpty())
<div class="card" style="text-align:center"><strong>No categories yet.</strong><p class="muted">Call <a href="tel:01928835756">01928835756</a> for help.</p></div>
@else
<div class="cat-grid">
<a class="cat-card" href="{{ $vendor?route('supply.home'):route('supply.guest') }}"><img loading="lazy" src="https://upokoron.com/banners/banner-accessories.webp" alt="All products"><span class="cb"><b>All Products</b><span>Browse everything</span></span></a>
@foreach($categories as $c)<a class="cat-card" href="{{ route('supply.category',$c) }}"><img loading="lazy" src="https://upokoron.com/banners/banner-{{ ['audio'=>'audio','mobile'=>'mobile-accessories','accessories'=>'accessories','lighting'=>'home-lighting','tools'=>'tools-electrical','computer'=>'computer-gaming','camera'=>'camera-content','components'=>'components'][collect(['audio','mobile','accessories','lighting','tools','computer','camera','components'])->first(fn($k)=>str_contains(strtolower($c->name),$k))] ?? 'accessories' }}.webp" alt="{{ $c->name }}"><span class="cb"><b>{{ $c->name }}</b><span>{{ $c->products_count }} {{ $c->products_count===1?'product':'products' }}</span></span></a>@endforeach
</div>
@endif
@endsection
