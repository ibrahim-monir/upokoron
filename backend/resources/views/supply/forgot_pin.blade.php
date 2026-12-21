@extends('supply.layout')@section('content')
<h1 style="text-align:center">Forgot PIN?</h1>
<p class="muted" style="text-align:center">Send a reset request. We will contact you on WhatsApp to set a new PIN.</p>
<form method="post" action="{{ route('supply.forgot.pin.post') }}" class="card">@csrf
<label>Mobile number<input name="mobile" inputmode="tel" required placeholder="01XXXXXXXXX"></label>
<button style="width:100%">Request PIN reset</button>
<p class="muted" style="text-align:center">Or WhatsApp us: <a href="https://wa.me/8801928835756?text={{ urlencode('Assalamu Alaikum, I forgot my Upokoron Supply vendor PIN. Please help me reset it.') }}">01928835756</a></p>
<p class="muted" style="text-align:center"><a href="{{ route('supply.login') }}">Back to login</a></p>
</form>@endsection
