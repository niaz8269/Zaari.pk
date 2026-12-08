@if(session('status'))
<div class="flash-in border-b border-ok/30 bg-ok/10"><div class="container-z py-3 text-sm text-ok" role="status">{{ session('status') }}</div></div>
@endif
@if($errors->any() && !request()->routeIs('checkout', 'login', 'register', 'password.*', 'account.*', 'admin.*'))
<div class="flash-in border-b border-sale/30 bg-red-50"><div class="container-z py-3 text-sm text-sale" role="alert">{{ $errors->first() }}</div></div>
@endif
