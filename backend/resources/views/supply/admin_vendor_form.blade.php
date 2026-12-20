@extends('supply.layout')@section('content')<h1>{{ $vendor?'Edit Vendor':'Add Vendor' }}</h1>
<form method="post" action="{{ $vendor?route('supply.admin.vendor.update',$vendor):route('supply.admin.vendor.store') }}" class="card">@csrf
<label>Shop name<input name="shop_name" required value="{{ old('shop_name',$vendor->shop_name??'') }}"></label>
<label>Owner name<input name="owner_name" value="{{ old('owner_name',$vendor->owner_name??'') }}"></label>
<label>Mobile (login)<input name="mobile" required value="{{ old('mobile',$vendor->mobile??'') }}"></label>
<label>WhatsApp<input name="whatsapp" value="{{ old('whatsapp',$vendor->whatsapp??'') }}"></label>
<label>District<select name="district" id="district"><option value="">Select district</option>@foreach($districts as $d)<option @selected(($vendor->district??'')===$d)>{{ $d }}</option>@endforeach</select></label>
<label>Thana / Upazila<select name="thana" id="thana"><option value="">Select thana</option></select></label>
<label>Address<input name="address" value="{{ old('address',$vendor->address??'') }}"></label>
<label>{{ $vendor?'Reset PIN (leave blank to keep)':'PIN / Password' }}<input name="pin" {{ $vendor?'':'required' }}></label>
@if($vendor)<label><input type="checkbox" name="is_active" value="1" @checked($vendor->is_active) style="width:auto"> Active</label>@endif
<button>Save vendor</button></form>
<script>const thanas=@json($thanas);const current=@json($vendor->thana??'');function fill(){const d=document.getElementById('district').value;const sel=document.getElementById('thana');sel.innerHTML='<option value="">Select thana</option>';(thanas[d]||(d?[d+' Sadar']:[])).forEach(t=>{const o=document.createElement('option');o.textContent=t;o.value=t;if(t===current)o.selected=true;sel.appendChild(o);});}document.getElementById('district').addEventListener('change',fill);fill();</script>@endsection