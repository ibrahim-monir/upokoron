@extends('supply.layout')@section('content')
@include('supply._back',['href'=>$vendor?route('supply.admin.vendor',$vendor):route('supply.admin.vendors'),'label'=>$vendor?'Back to Vendor':'Back to Vendors'])<h1>{{ $vendor?'Edit Vendor':'Add Vendor' }}</h1>
<form method="post" action="{{ $vendor?route('supply.admin.vendor.update',$vendor):route('supply.admin.vendor.store') }}" class="card">@csrf
<label>Shop name<input name="shop_name" required value="{{ old('shop_name',$vendor->shop_name??'') }}"></label>
<label>Owner name<input name="owner_name" value="{{ old('owner_name',$vendor->owner_name??'') }}"></label>
<label>Mobile (login)<input name="mobile" required value="{{ old('mobile',$vendor->mobile??'') }}"></label>
<label>WhatsApp<input name="whatsapp" value="{{ old('whatsapp',$vendor->whatsapp??'') }}"></label>
@include('supply._district_thana',['districtValue'=>old('district',$vendor->district??''),'thanaValue'=>old('thana',$vendor->thana??'')])
<label>Address<input name="address" value="{{ old('address',$vendor->address??'') }}"></label>
<label>{{ $vendor?'Reset PIN (leave blank to keep)':'PIN / Password' }}<input name="pin" {{ $vendor?'':'required' }}></label>
@if($vendor)<label><input type="checkbox" name="is_active" value="1" @checked($vendor->is_active) style="width:auto"> Active</label>@endif
<button>Save vendor</button></form>
@endsection