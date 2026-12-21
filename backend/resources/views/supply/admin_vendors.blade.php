@extends('supply.layout')@section('content')
@include('supply._back',['href'=>route('supply.admin.dashboard'),'label'=>'Back to Dashboard'])
<style>
.v-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:2px 0 10px}
.v-head h1{font-size:22px;line-height:1.15;margin:0;color:#14213d}
.v-head p{margin:2px 0 0;font-size:11.5px;color:#64748b}
.v-actions{display:flex;gap:7px;flex-shrink:0}
.v-actions .btn,.v-actions button{font-size:12px;padding:9px 13px;margin:0;white-space:nowrap}
.v-search{display:flex;gap:7px;align-items:center;background:#fff;border-radius:14px;padding:8px;margin:0 0 10px;box-shadow:0 1px 4px rgba(15,23,42,.05)}
.v-search input{flex:1;min-width:0;margin:0;padding:10px 12px;font-size:13.5px;border-radius:10px}
.v-search button{margin:0;padding:10px 16px;font-size:12.5px;flex-shrink:0}
.v-card{background:#fff;border-radius:16px;padding:12px;margin:0 0 9px;box-shadow:0 1px 4px rgba(15,23,42,.05);border:1px solid #eef2f7}
.v-row{display:flex;gap:10px;align-items:flex-start}
.v-avatar{width:46px;height:46px;border-radius:50%;object-fit:cover;flex-shrink:0;background:#fff3e6;border:2px solid #ffe4cc}
.v-initials{width:46px;height:46px;border-radius:50%;flex-shrink:0;display:grid;place-items:center;background:linear-gradient(135deg,#ff2e1f,#ff7a00);color:#fff;font-size:15px;font-weight:800}
.v-main{flex:1;min-width:0}
.v-shop{font-size:15px;font-weight:800;line-height:1.25;color:#14213d;text-decoration:none;display:block;overflow-wrap:anywhere}
.v-meta{font-size:12px;line-height:1.45;color:#475569;margin-top:2px;overflow-wrap:anywhere}
.v-meta a{color:#475569;text-decoration:none}
.v-sub{font-size:11px;color:#94a3b8;margin-top:3px}
.v-status{flex-shrink:0;font-size:10.5px;font-weight:800;border-radius:999px;padding:4px 8px;line-height:1}
.v-status.approved{background:#e6f7ec;color:#15803d}
.v-status.pending{background:#fff7e6;color:#b45309}
.v-status.rejected{background:#fdecec;color:#b91c1c}
.v-status.other{background:#e8eefb;color:#0b2a5b}
.v-foot{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:10px;padding-top:10px;border-top:1px solid #f1f5f9}
.v-foot .btn,.v-foot button{font-size:12px;padding:8px 14px;margin:0}
.v-foot form{display:inline;margin:0}
.v-wa{background:#128c4a!important}
.v-badge{font-size:10.5px;font-weight:800;border-radius:999px;padding:5px 9px;background:#fff7e6;color:#b45309}
.v-badge.pin{background:#fdecec;color:#b91c1c}
.v-empty{background:#fff;border-radius:16px;padding:26px 16px;text-align:center;color:#64748b;font-size:13px}
.v-wa-card{padding:10px;margin:0 0 10px}
.v-wa-card .btn{font-size:12.5px;padding:10px 16px;margin:0}
</style>
<div class="v-head"><div><h1>Vendors</h1><p>{{ $vendors->total() }} vendor{{ $vendors->total() === 1 ? '' : 's' }}</p></div><div class="v-actions"><a class="btn" href="{{ route('supply.admin.vendor.create') }}">Add vendor</a><button type="button" class="secondary" onclick="document.getElementById('vendor-import-export').style.display='flex'">Import / Export</button></div></div>
<!-- vendors-import-export-popup-v1 --><div id="vendor-import-export" role="dialog" aria-modal="true" aria-labelledby="vendor-import-export-title" style="display:none;position:fixed;inset:0;z-index:100;background:rgba(15,23,42,.55);align-items:center;justify-content:center;padding:18px;box-sizing:border-box" onclick="if(event.target===this)this.style.display='none'">
<div class="card" style="width:100%;max-width:420px;max-height:90dvh;overflow:auto;margin:0;position:relative">
<button type="button" aria-label="Close" onclick="document.getElementById('vendor-import-export').style.display='none'" style="position:absolute;top:8px;right:8px;background:#eef2f7;color:#14213d;width:36px;height:36px;padding:0;margin:0;font-size:20px;line-height:1">&times;</button>
<h3 id="vendor-import-export-title" style="margin:4px 44px 16px 0;font-size:17px">Import / Export</h3>
<a class="btn secondary" href="{{ route('supply.admin.export','vendors') }}" style="font-size:13px;padding:11px 16px;margin:0">Export vendors CSV</a>
<form method="post" enctype="multipart/form-data" action="{{ route('supply.admin.import') }}" style="margin-top:14px">@csrf<input type="hidden" name="type" value="vendors"><input type="file" name="file" accept=".csv" required style="font-size:13px;padding:10px"><button style="font-size:13px;padding:11px 16px;margin:0">Import vendors CSV</button><div class="muted" style="font-size:11.5px;margin-top:8px">Columns: shop_name,owner_name,mobile,whatsapp,district,thana,address,pin</div></form>
</div></div>
<script>document.addEventListener('keydown',function(e){if(e.key==='Escape')document.getElementById('vendor-import-export').style.display='none'});</script>
<form method="get" class="v-search"><input name="q" value="{{ $q }}" placeholder="Search shop / mobile"><button>Search</button></form>
@if(session('wa_link'))<div class="card v-wa-card"><a class="btn green" target="_blank" href="{{ session('wa_link') }}">Send approval message on WhatsApp</a></div>@endif
@forelse($vendors as $v)
@php $status = $v->status ?? 'approved'; $initials = collect(preg_split('/\s+/', trim($v->owner_name ?: $v->shop_name)))->filter()->take(2)->map(fn($w) => mb_strtoupper(mb_substr($w,0,1)))->implode(''); @endphp
<div class="v-card">
<div class="v-row">
@if(!empty($v->profile_image))<img class="v-avatar" src="{{ $v->profile_image }}" alt="{{ $v->owner_name ?: $v->shop_name }}">@else<span class="v-initials">{{ $initials ?: 'V' }}</span>@endif
<div class="v-main">
<a class="v-shop" href="{{ route('supply.admin.vendor',$v) }}">{{ $v->shop_name }}</a>
<div class="v-meta">{{ $v->owner_name }} · <a href="tel:{{ $v->mobile }}">{{ $v->mobile }}</a>@if($v->whatsapp && $v->whatsapp !== $v->mobile) · WhatsApp {{ $v->whatsapp }}@endif</div>
<div class="v-meta">{{ $v->address }}@if($v->thana), {{ $v->thana }}@endif @if($v->district), {{ $v->district }}@endif</div>
<div class="v-sub">Registered {{ optional($v->created_at)->format('d M Y') }}</div>
</div>
<span class="v-status {{ in_array($status,['approved','pending','rejected']) ? $status : 'other' }}">{{ ucfirst($status) }}</span>
</div>
<div class="v-foot">
<a class="btn secondary" href="{{ route('supply.admin.vendor',$v) }}">View details</a>
@if($v->whatsapp)@php $waDigits = preg_replace('/\D+/','', $v->whatsapp); if (str_starts_with($waDigits,'0')) $waDigits = '88'.$waDigits; @endphp<a class="btn v-wa" target="_blank" rel="noopener" href="https://wa.me/{{ $waDigits }}">WhatsApp</a>@endif
@if($status==='pending')<span class="v-badge">Pending approval</span>
<form method="post" action="{{ route('supply.admin.vendor.approve',$v) }}">@csrf<button class="green" style="background:#128c4a">Approve</button></form>
<form method="post" action="{{ route('supply.admin.vendor.reject',$v) }}" onsubmit="return confirm('Reject this registration?')">@csrf<button class="secondary">Reject</button></form>@endif
@if($v->pin_reset_requested_at)<span class="v-badge pin">PIN reset requested</span>@endif
</div>
</div>
@empty
<div class="v-empty">No vendors found.</div>
@endforelse
{{ $vendors->links() }}
@endsection
<!-- vendors-ui-v2 redeploy -->
