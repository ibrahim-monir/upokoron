@extends('supply.layout')@section('content')<h1>Wholesale Products</h1>
@foreach($supply as $p)<div class="card"><strong>{{ $p->name() }}</strong> <span class="muted">{{ $p->variation?->sku }} · Stock {{ $p->available() }} · Category {{ $p->category?->name ?? 'None' }}</span>
<form method="post" action="{{ route('supply.admin.product.update',$p) }}">@csrf<label>Bulk price<input name="bulk_price" type="number" step="0.01" value="{{ $p->bulk_price }}"></label>
<label>Category<select name="supply_category_id"><option value="">No category</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected($p->supply_category_id===$c->id)>{{ $c->name }}</option>@endforeach</select></label>
<label><input type="checkbox" name="is_active" value="1" @checked($p->is_active) style="width:auto"> Active</label><button>Save</button></form></div>@endforeach
<div class="card"><h2>Add from website products</h2><form method="get"><input name="q" value="{{ $q }}" placeholder="Search website product / SKU"><button>Search</button></form>
@foreach($variations as $v)<div style="border-bottom:1px solid #eee;padding:8px 0"><strong>{{ $v->product->name }}</strong> {{ $v->displayName() }} <span class="muted">{{ $v->sku }} · Retail ৳{{ $v->selling_price }} · Stock {{ $v->inventory?->available_quantity ?? 0 }}</span>
<form method="post" action="{{ route('supply.admin.product.store') }}">@csrf<input type="hidden" name="product_variation_id" value="{{ $v->id }}">
<input name="bulk_price" type="number" step="0.01" required placeholder="Bulk price" style="width:140px;display:inline">
<select name="supply_category_id" style="width:180px;display:inline"><option value="">Category</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
<button>Add to wholesale</button></form></div>@endforeach</div>
<div class="card"><h3>Import / Export</h3><a class="btn secondary" href="{{ route('supply.admin.export','products') }}">Export products CSV</a>
<form method="post" enctype="multipart/form-data" action="{{ route('supply.admin.import') }}">@csrf<input type="hidden" name="type" value="products"><input type="file" name="file" accept=".csv" required><button>Import bulk prices CSV</button><div class="muted">Columns: sku,bulk_price</div></form></div>@endsection