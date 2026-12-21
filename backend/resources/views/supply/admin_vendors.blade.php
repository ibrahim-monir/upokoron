@extends('supply.layout')@section('content')<h1>Vendors</h1><a class="btn" href="{{ route('supply.admin.vendor.create') }}">Add vendor</a>
<form method="get" class="card"><input name="q" value="{{ $q }}" placeholder="Search shop / mobile"><button>Search</button></form>
@if(session('wa_link'))<div class="card"><a class="btn green" target="_blank" href="{{ session('wa_link') }}">Send approval message on WhatsApp</a></div>@endif
@foreach($vendors as $v)<div class="card"><a href="{{ route('supply.admin.vendor',$v) }}"><strong>{{ $v->shop_name }}</strong></a><div>{{ $v->owner_name }} · {{ $v->mobile }} · WhatsApp {{ $v->whatsapp }}<br>{{ $v->address }} {{ $v->thana }}, {{ $v->district }}<br><span class="muted">Registered {{ optional($v->created_at)->format('d M Y') }} · {{ ucfirst($v->status ?? 'approved') }}</span></div><a class="btn secondary" href="{{ route('supply.admin.vendor',$v) }}">View details</a>
@if(($v->status??'approved')==='pending')<span class="badge">Pending approval</span>
<form method="post" action="{{ route('supply.admin.vendor.approve',$v) }}" style="display:inline">@csrf<button class="green">Approve</button></form>
<form method="post" action="{{ route('supply.admin.vendor.reject',$v) }}" style="display:inline" onsubmit="return confirm('Reject this registration?')">@csrf<button class="secondary">Reject</button></form>@endif
@if($v->pin_reset_requested_at)<span class="badge">PIN reset requested</span>@endif
</div>@endforeach{{ $vendors->links() }}
<div class="card"><h3>Import / Export</h3><a class="btn secondary" href="{{ route('supply.admin.export','vendors') }}">Export vendors CSV</a>
<form method="post" enctype="multipart/form-data" action="{{ route('supply.admin.import') }}">@csrf<input type="hidden" name="type" value="vendors"><input type="file" name="file" accept=".csv" required><button>Import vendors CSV</button><div class="muted">Columns: shop_name,owner_name,mobile,whatsapp,district,thana,address,pin</div></form></div>@endsection
<!-- vendor-details-v2 -->
<!-- vendor-details-v3 -->
