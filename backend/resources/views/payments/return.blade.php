@php($ar = $locale === 'ar')
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $ar ? 'rtl' : 'ltr' }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $ar ? 'حالة الدفع' : 'Payment status' }}</title>
<style>
body{margin:0;display:grid;place-items:center;min-height:100vh;background:#faf7f2;color:#14161c;font-family:-apple-system,system-ui,"Segoe UI",Tahoma,sans-serif;text-align:center;padding:24px;box-sizing:border-box}
.card{max-width:420px;width:100%}
.spin{width:44px;height:44px;margin:0 auto 18px;border-radius:50%;border:3px solid #e4ddd0;border-top-color:#b08d57;animation:s 1s linear infinite}
@keyframes s{to{transform:rotate(360deg)}}
@media (prefers-reduced-motion:reduce){.spin{animation:none}}
h1{font-size:20px;margin:0 0 8px}p{margin:0;color:#4b4f58;line-height:1.6}
a{display:inline-block;margin-top:22px;padding:12px 22px;border-radius:12px;background:#14161c;color:#faf7f2;text-decoration:none;min-height:20px}
.ok h1{color:#1f7a4d}.bad h1{color:#a4372c}
</style></head>
<body><main class="card" id="c" aria-live="polite">
<div class="spin" id="sp" aria-hidden="true"></div>
<h1 id="t">{{ $ar ? 'جارٍ تأكيد الدفع مع سداد' : 'Confirming your payment with SADAD' }}</h1>
<p id="m">{{ $ar ? 'يستغرق ذلك عادةً بضع ثوانٍ. لا تدفع مرة أخرى.' : 'This usually takes a few seconds. Please do not pay again.' }}</p>
<a id="go" href="{{ $deepLink }}">{{ $ar ? 'العودة' : 'Continue' }}</a>
</main><script>
(function(){
var T={
 paid:[@json($ar ? 'تم الدفع بنجاح' : 'Payment received'),@json($ar ? 'شكرًا لك، طلبك مؤكد.' : 'Thank you, your order is confirmed.')],
 failed:[@json($ar ? 'لم يكتمل الدفع' : 'Payment not completed'),@json($ar ? 'لم يتم تأكيد الدفع. يمكنك المحاولة ببطاقة أخرى من صفحة الطلب.' : 'The payment was not confirmed. You can try another card from your order page.')],
 wait:[@json($ar ? 'جارٍ تأكيد الدفع' : 'Still confirming your payment'),@json($ar ? 'سيظهر طلبك قريبًا. لا تدفع مرة أخرى؛ سنبلغك فور التأكيد.' : 'Your order will appear shortly. Please do not pay again; we will let you know as soon as it is confirmed.')]
};
// Same-origin web checkouts leave a marker before going to SADAD; they come back to the web order page, the app's browser to its deep link.
var web=@json($forceWeb ?? false);try{web=web||localStorage.getItem('albahar.web_checkout')==='1'}catch(e){}
var dest=web?@json($webLink):@json($deepLink);document.getElementById('go').href=dest;
var url=@json($statusUrl);var tries=0,max=6;
function show(k,cls){document.getElementById('t').textContent=T[k][0];document.getElementById('m').textContent=T[k][1];document.getElementById('sp').style.display='none';if(cls)document.getElementById('c').className='card '+cls}
function leave(ms){setTimeout(function(){location.href=dest},ms)}
function poll(){
 if(!url){show('wait');leave(1500);return}
 tries++;
 fetch(url,{headers:{Accept:'application/json'},cache:'no-store'}).then(function(r){return r.ok?r.json():{}}).then(function(j){
  var s=j&&j.status;
  if(s==='paid'||s==='authorized'){show('paid','ok');leave(1200);return}
  if((s==='failed'||s==='cancelled'||s==='expired')&&tries>=3){show('failed','bad');leave(2500);return}
  next();
 }).catch(next);
}
// About 12 seconds of waiting for SADAD's webhook before handing over to the app/order page (which keeps checking).
function next(){if(tries>=max){show('wait');leave(2500)}else{setTimeout(poll,2000)}}
poll();
})();
</script></body></html>
