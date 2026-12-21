@extends('supply.layout')@section('content')
<h1 style="text-align:center">Create Vendor Account</h1>
<p class="muted" style="text-align:center">Register your shop. Your account will be activated after approval.</p>
<form method="post" enctype="multipart/form-data" action="{{ route('supply.register.post') }}" class="card">@csrf
<label>Shop name<input name="shop_name" required value="{{ old('shop_name') }}"></label>
<label>Owner name<input name="owner_name" value="{{ old('owner_name') }}"></label>
<label>Mobile number<input name="mobile" inputmode="tel" required value="{{ old('mobile') }}" placeholder="01XXXXXXXXX"></label>
<label>WhatsApp number<input name="whatsapp" inputmode="tel" value="{{ old('whatsapp') }}" placeholder="01XXXXXXXXX"></label>
<label>District<select name="district"><option value="">Select district</option>@foreach($districts as $d)<option value="{{ $d }}" @selected(old('district')===$d)>{{ $d }}</option>@endforeach</select></label>
<label>Thana / Upazila<input name="thana" value="{{ old('thana') }}"></label>
<label>Shop address<textarea name="address">{{ old('address') }}</textarea></label>
<label>Profile image (optional)<input type="file" name="profile_image" accept="image/*"></label>
<label>Set PIN<input name="pin" type="password" inputmode="numeric" required minlength="4" placeholder="Minimum 4 digits"></label>
<label>Confirm PIN<input name="pin_confirmation" type="password" inputmode="numeric" required></label>
<button style="width:100%">Register</button>
<p class="muted" style="text-align:center">Already registered? <a href="{{ route('supply.login') }}">Login</a></p>
</form>@endsection
