@extends('supply.layout')@section('content')<h1>Vendors</h1><div style="display:flex;justify-content:space-between;align-items:center;gap:10px"><a class="btn" href="{{ route('supply.admin.vendor.create') }}">Add vendor</a><button type="button" class="btn secondary" onclick="document.getElementById('vendor-import-export').style.display='flex'">Import / Export</button></div>
<!-- vendors-import-export-popup-v1 --><div id="vendor-import-export" role="dialog" aria-modal="true" aria-labelledby="vendor-import-export-title" style="display:none;position:fixed;inset:0;z-index:100;background:rgba(15,23,42,.55);align-items:center;justify-content:center;padding:18px;box-sizing:border-box" onclick="if(event.target===this)this.style.display='none'">
<div class="card" style="width:100%;max-width:420px;max-height:90dvh;overflow:auto;margin:0;position:relative">
<button type="button" aria-label="Close" onclick="document.getElementById('vendor-import-export').style.display='none'" style="position:absolute;top:8px;right:8px;background:#eef2f7;color:#14213d;width:36px;height:36px;padding:0;margin:0;font-size:20px;line-height:1">&times;</button>
<h3 id="vendor-import-export-title" style="margin:4px 44px 16px 0">Import / Export</h3>
<a class="btn secondary" href="{{ route('supply.admin.export','vendors') }}">Export vendors CSV</a>
<form method="post" enctype="multipart/form-data" action="{{ route('supply.admin.import') }}" style="margin-top:14px">@csrf<input type="hidden" name="type" value="vendors"><input type="file" name="file" accept=".csv" required><button>Import vendors CSV</button><div class="muted">Columns: shop_name,owner_name,mobile,whatsapp,district,thana,address,pin</div></form>
</div></div>
<script>document.addEventListener('keydown',function(e){if(e.key==='Escape')document.getElementById('vendor-import-export').style.display='none'});</script>
<form method="get" class="card"><input name="q" value="{{ $q }}" placeholder="Search shop / mobile"><button>Search</button></form>
@if(session('wa_link'))<div class="card"><a class="btn green" target="_blank" href="{{ session('wa_link') }}">Send approval message on WhatsApp</a></div>@endif
@foreach($vendors as $v)<div class="card"><a href="{{ route('supply.admin.vendor',$v) }}"><strong>{{ $v->shop_name }}</strong></a><div>{{ $v->owner_name }} · {{ $v->mobile }} · WhatsApp {{ $v->whatsapp }}<br>{{ $v->address }} {{ $v->thana }}, {{ $v->district }}<br><span class="muted">Registered {{ optional($v->created_at)->format('d M Y') }} · {{ ucfirst($v->status ?? 'approved') }}</span></div><a class="btn secondary" href="{{ route('supply.admin.vendor',$v) }}">View details</a>
@if(($v->status??'approved')==='pending')<span class="badge">Pending approval</span>
<form method="post" action="{{ route('supply.admin.vendor.approve',$v) }}" style="display:inline">@csrf<button class="green">Approve</button></form>
<form method="post" action="{{ route('supply.admin.vendor.reject',$v) }}" style="display:inline" onsubmit="return confirm('Reject this registration?')">@csrf<button class="secondary">Reject</button></form>@endif
@if($v->pin_reset_requested_at)<span class="badge">PIN reset requested</span>@endif
</div>@endforeach{{ $vendors->links() }}
@endsection
<!-- vendor-details-v2 -->
<!-- vendor-details-v3 -->
