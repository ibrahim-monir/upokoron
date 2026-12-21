@extends('supply.layout')@section('content')
<h1 style="text-align:center">My Account</h1>
<div class="card" style="text-align:center">
@if($vendor->profile_image)<img src="{{ $vendor->profile_image }}" alt="{{ $vendor->shop_name }}" style="width:96px;height:96px;border-radius:50%;object-fit:cover">@endif
<h2 style="margin:8px 0 2px">{{ $vendor->shop_name }}</h2>
<div class="muted">{{ $vendor->owner_name }} · {{ $vendor->mobile }}</div>
<div class="muted">{{ $vendor->thana }}, {{ $vendor->district }}</div>
</div>
<form method="post" enctype="multipart/form-data" action="{{ route('supply.account.profile') }}" class="card">@csrf
<h3>Profile</h3>
<label>Shop name<input name="shop_name" required value="{{ $vendor->shop_name }}"></label>
<label>Owner name<input name="owner_name" value="{{ $vendor->owner_name }}"></label>
<label>WhatsApp number<input name="whatsapp" inputmode="tel" value="{{ $vendor->whatsapp }}"></label>
@include('supply._district_thana',['districtValue'=>old('district',$vendor->district),'thanaValue'=>old('thana',$vendor->thana)])
<label>Shop address<textarea name="address">{{ $vendor->address }}</textarea></label>
<label>Profile image<input type="file" name="profile_image" accept="image/*"></label>
<button style="width:100%">Save profile</button>
</form>
<form method="post" action="{{ route('supply.account.pin') }}" class="card">@csrf
<h3>Change PIN</h3>
<label>Current PIN<input name="current_pin" type="password" inputmode="numeric" required></label>
<label>New PIN<input name="pin" type="password" inputmode="numeric" required minlength="4"></label>
<label>Confirm new PIN<input name="pin_confirmation" type="password" inputmode="numeric" required></label>
<button style="width:100%">Update PIN</button>
</form>
<div class="card"><a href="{{ route('supply.orders') }}">My Orders</a></div>
<form method="post" action="{{ route('supply.logout') }}">@csrf<button class="secondary" style="width:100%">Logout</button></form>
@endsection
