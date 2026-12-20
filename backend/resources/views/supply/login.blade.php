@extends('supply.layout')@section('content')
<style>
.phone{background:#fff}
header{display:none}
main{padding:30px 22px 18px;text-align:center;background:#fff}
.welcome-logo{display:flex;align-items:center;justify-content:center;gap:8px}
.welcome-logo img{height:42px;width:auto;display:block}
.welcome-logo span{color:#e11d1d;font-weight:900;font-size:24px}
.welcome h1{font-size:31px;line-height:1.15;color:#111;margin:20px 0 8px;font-weight:900;letter-spacing:-.5px}
.welcome .sub{color:#444;font-size:15px;line-height:1.45;margin:0 18px}
.hero{position:relative;margin:20px -22px 0;overflow:hidden}
.hero img{width:100%;height:300px;object-fit:cover;object-position:center;display:block}
.hero:after{content:"";position:absolute;left:-70px;bottom:-95px;width:230px;height:230px;border-radius:50%;background:linear-gradient(135deg,#ff2e1f,#ff7a00);opacity:.92}
.dots{display:flex;justify-content:center;gap:7px;margin:16px 0 20px}
.dots i{width:8px;height:8px;border-radius:50%;background:#d8d8d8;display:block}
.dots i.on{background:#ff2e1f;width:22px;border-radius:99px}
.welcome label{display:block;text-align:left;font-weight:700;color:#222;font-size:14px}
.welcome input{border-radius:999px;padding:14px 18px;text-align:center;background:#fff}
.welcome .login-btn{width:100%;padding:16px;font-size:16px;margin:8px 0 10px;box-shadow:0 10px 22px rgba(255,46,31,.28)}
.welcome .guest-btn{display:block;width:100%;box-sizing:border-box;background:#fff;color:#111;border:1.5px solid #ddd;border-radius:999px;padding:15px;font-weight:800;text-decoration:none;font-size:15px}
.welcome .guest-btn:active{transform:scale(.97)}
.biz{color:#777;font-size:12.5px;line-height:1.7;margin-top:16px}
.biz a{color:#555;text-decoration:none;font-weight:700}
.guest-nav a:last-child{color:#ff2e1f}
</style>
<div class="welcome">
  <div class="welcome-logo"><img src="https://upokoron.com/brand/upokoron-logo-transparent.png" alt="Upokoron"><span>Supply</span></div>
  <h1>Welcome to<br>Upokoron Supply</h1>
  <p class="sub">Bulk electronics for your shop,<br>free delivery to your door</p>
  <div class="hero"><img src="https://upokoron.com/banners/supply-welcome-hero.webp" alt="Bulk electronics — headphones, speaker and gadgets"></div>
  <div class="dots"><i class="on"></i><i></i><i></i></div>
  <form method="post" action="{{ route('supply.login.post') }}">@csrf
    <label>Mobile number<input name="mobile" inputmode="tel" required value="{{ old('mobile') }}" placeholder="01XXXXXXXXX"></label>
    <label>PIN<input name="pin" type="password" inputmode="numeric" required placeholder="••••"></label>
    <button class="login-btn">Login</button>
  </form>
  <a class="guest-btn" href="{{ route('supply.guest') }}">View products as guest</a>
  <p class="muted" style="margin:14px 0 0">New vendor? Call <a href="tel:01928835756" style="color:#e11d1d;font-weight:800">01928835756</a></p>
  <div class="biz">
    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="vertical-align:-2px"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/></svg> Ibrahim Monir ·
    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="vertical-align:-2px"><path d="M12 21s-7-5.5-7-11a7 7 0 0 1 14 0c0 5.5-7 11-7 11z"/><circle cx="12" cy="10" r="3"/></svg> Bason, Gazipur City<br>
    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 2 .7 2.9a2 2 0 0 1-.5 2.1L8.1 10a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.9.5 2.9.7a2 2 0 0 1 1.6 1.9z"/></svg> <a href="tel:01928835756">01928835756</a> ·
    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="vertical-align:-2px"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg> <a href="https://www.upokoron.com">www.upokoron.com</a>
  </div>
</div>
@endsection
