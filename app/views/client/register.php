<?php
/**
 * Sign-up in two short steps on one page.
 *
 * From ClientController::registerForm():
 * @var list<array{id:int|string, category_name:string}> $categories
 * @var string $helplineNumber
 */
// Per-page SEO. Defined before the head partial reads them.
$metaTitle = "Register your business";
$metaDescription = "Create your Krishna Review System account and get a print-ready Google review QR standee in minutes.";
$metaCanonical = APP_URL . "/register.php";
$metaNoindex = false;

$gujaratDistricts = [
    'Devbhumi Dwarka', 'Jamnagar', 'Rajkot', 'Porbandar', 'Junagadh', 'Morbi', 'Kutch',
    'Gir Somnath', 'Amreli', 'Bhavnagar', 'Botad', 'Surendranagar', 'Ahmedabad',
    'Gandhinagar', 'Kheda', 'Anand', 'Vadodara', 'Bharuch', 'Surat', 'Navsari',
    'Valsad', 'Tapi', 'Dang', 'Narmada', 'Chhota Udaipur', 'Panchmahal', 'Dahod',
    'Mahisagar', 'Aravalli', 'Sabarkantha', 'Banaskantha', 'Patan', 'Mehsana', 'Other',
];
$helplineTel = preg_replace('/[^0-9+]/', '', $helplineNumber) ?? '';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title>Register your business - <?= htmlspecialchars(APP_NAME) ?></title>
  <?php require __DIR__ . '/../partials/public_head.php'; ?>
  <?php require __DIR__ . '/../partials/public_base_css.php'; ?>
  <?php require __DIR__ . '/../partials/auth_css.php'; ?>
  <style>
    .progress{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:22px}
    .progress span{padding-top:7px;border-top:5px solid var(--line);color:var(--soft);font-weight:600;font-size:.98rem}
    .progress .on{border-color:var(--gold);color:var(--ink)}
    fieldset{min-width:0;margin:0;padding:0;border:0}
    .how{margin:0 0 10px;padding:12px 14px;border-radius:10px;background:#dff0f8}
    .how a{font-weight:600}
    .more{margin-bottom:18px;border:1.5px solid var(--line);border-radius:10px;background:#fff}
    .more summary{padding:13px 14px;font-weight:600;cursor:pointer}
    .more>div{padding:4px 14px 14px}
    .ticks{display:grid;grid-template-columns:1fr 1fr;gap:4px 12px}
    .ticks label{display:flex;align-items:flex-start;gap:8px;margin:0;padding:5px 0;font-weight:400}
    .ticks input{flex:none;width:20px;height:20px;margin:2px 0 0;accent-color:var(--sea)}
    .back{margin-top:16px;text-align:center}
  </style>
</head>
<body>
<?php
$sideText = 'રજીસ્ટર કરતાં જ તમારો QR કોડ બની જશે.';
$barLink = [APP_URL . '/login.php', 'Login'];
require __DIR__ . '/../partials/auth_side.php';
?>
<main class="form">
  <div class="title">
    <div><h1>Register your business</h1><p lang="gu">બે નાનાં પગલાં, પછી QR તૈયાર</p></div>
    <img src="<?= assetUrl('3d/qr.webp') ?>" width="240" height="240" alt="">
  </div>
  <div class="progress" aria-hidden="true"><span class="on" data-dot="1">1. About you</span><span data-dot="2">2. Your shop</span></div>
  <div id="formMessage" class="note" role="alert"></div>

  <!-- data-ak-form: ak-connect.js adds hidden ak_ref / ak_vid fields so the
       referral survives even if the cookie is blocked. -->
  <form id="registerForm" method="post" novalidate data-ak-form>
    <fieldset data-step="1">
      <div class="field">
        <label for="business_name">Business name</label>
        <input id="business_name" name="business_name" required maxlength="180" autocomplete="organization" data-say="Write the name of your business.">
      </div>
      <div class="field">
        <label for="mobile">WhatsApp mobile number</label>
        <input type="tel" id="mobile" name="mobile" required inputmode="tel" autocomplete="tel" pattern="[0-9+\- ]{10,18}" maxlength="18" placeholder="98765 43210" data-say="Write a 10-digit mobile number.">
      </div>
      <div class="field">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" required maxlength="190" autocomplete="email" inputmode="email" autocapitalize="none" spellcheck="false" data-say="Write a complete email address, such as name@gmail.com.">
      </div>
      <div class="field">
        <label for="password">Password <small>(at least 8 characters)</small></label>
        <div class="secret">
          <input type="password" id="password" name="password" required minlength="8" maxlength="200" autocomplete="new-password" data-say="Choose a password with at least 8 characters.">
          <button type="button" data-show="password">Show</button>
        </div>
      </div>
      <button class="btn" type="submit">Next</button>
    </fieldset>

    <fieldset data-step="2" hidden>
      <div class="field">
        <label for="category_id">Type of business</label>
        <select id="category_id" name="category_id" required data-say="Choose the type of your business.">
          <option value="">Choose</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int)$cat['id'] ?>"><?= htmlspecialchars($cat['category_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="google_place_id">Google Maps link of your shop</label>
        <div id="placeBox">
          <p class="how" lang="gu"><a id="openMaps" href="https://www.google.com/maps" target="_blank" rel="noopener">Google Maps માં તમારી દુકાન ખોલો</a>, પછી Share અને Copy link દબાવો. એ લિંક અહીં Paste કરો.</p>
          <input id="google_place_id" name="google_place_id" required maxlength="2000" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="https://maps.app.goo.gl/..." data-say="Paste the link, or choose to add it later.">
          <p class="good" id="placeFound" role="status"></p>
        </div>
        <p class="help"><button type="button" class="plainlink" id="placeLater">I will add the link later</button></p>
      </div>
      <div class="field">
        <label for="address">Address</label>
        <textarea id="address" name="address" rows="2" required maxlength="1000" autocomplete="street-address" data-say="Write the address of your shop."></textarea>
      </div>
      <div class="pair">
        <div class="field">
          <label for="city">City or village</label>
          <input id="city" name="city" required maxlength="100" autocomplete="address-level2" data-say="Write your city or village.">
        </div>
        <div class="field">
          <label for="district">District</label>
          <select id="district" name="district" required data-say="Choose your district.">
            <option value="">Choose</option>
            <?php foreach ($gujaratDistricts as $d): ?>
              <option value="<?= htmlspecialchars($d) ?>"><?= htmlspecialchars($d) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <details class="more">
        <summary>Owner name and services <small>(optional)</small></summary>
        <div>
          <div class="field">
            <label for="owner_name">Owner name</label>
            <input id="owner_name" name="owner_name" maxlength="120" autocomplete="name">
          </div>
          <div id="facilities"></div>
        </div>
      </details>
      <div id="captchaSlot"></div>
      <button class="btn" type="submit">Create my QR code</button>
      <p class="back"><button type="button" class="plainlink" id="goBack">Back to step 1</button></p>
    </fieldset>
    <div id="hiddenSlot"><?= captchaHiddenFields(CaptchaService::FORM_REGISTER) ?></div>
    <input type="hidden" name="place_later" id="place_later" value="">
  </form>
  <p class="links">Already registered? <a href="<?= APP_URL ?>/login.php">Login</a><?php if ($helplineTel !== ''): ?><br>Need help? <a href="tel:<?= htmlspecialchars($helplineTel) ?>">Call <?= htmlspecialchars($helplineNumber) ?></a><?php endif; ?></p>
</main>
</div>
<script>
(function(){
  var form=document.getElementById('registerForm'),note=document.getElementById('formMessage'),steps=form.querySelectorAll('[data-step]'),step=1,busy=false,retried=false;
  var $=function(id){return document.getElementById(id);};
  var KEY='krs_signup';

  /* ---- messages next to the field they belong to */
  function say(el,text){
    var box=el.closest('.field')||el.parentNode,p=box.querySelector('.wrong');
    if(!p){p=document.createElement('p');p.className='wrong';p.id=el.id+'_wrong';box.appendChild(p);}
    p.textContent=text;
    if(text){el.setAttribute('aria-invalid','true');el.setAttribute('aria-describedby',p.id);}else el.removeAttribute('aria-invalid');
  }
  function check(n){
    var first=null;
    [].forEach.call(steps[n-1].querySelectorAll('[data-say]'),function(el){
      if(el.disabled)return;
      if(el.type!=='password')el.value=el.value.trim();
      var fine=el.checkValidity();
      if(el.name==='mobile'&&fine)fine=el.value.replace(/\D/g,'').length>=10;
      say(el,fine?'':el.getAttribute('data-say'));
      if(!fine&&!first)first=el;
    });
    if(first)first.focus();
    return !first;
  }
  form.addEventListener('input',function(e){if(e.target.hasAttribute('aria-invalid'))say(e.target,'');});

  /* ---- the two steps; the phone's Back button returns to the first */
  function show(n,focus){
    step=n;
    [].forEach.call(steps,function(s){s.hidden=+s.getAttribute('data-step')!==n;});
    [].forEach.call(document.querySelectorAll('[data-dot]'),function(d){d.classList.toggle('on',+d.getAttribute('data-dot')<=n);});
    if(focus){scrollTo(0,0);var f=steps[n-1].querySelector('input,select');if(matchMedia('(hover:hover)').matches)f.focus();}
  }
  function forward(){
    note.textContent='';
    if(!check(1))return;
    $('openMaps').href='https://www.google.com/maps/search/?api=1&query='+encodeURIComponent($('business_name').value);
    history.pushState({step:2},'');show(2,true);
  }
  addEventListener('popstate',function(e){show(e.state&&e.state.step===2?2:1,true);});
  $('goBack').addEventListener('click',function(){history.back();});

  /* ---- nothing typed is lost when the page is left by accident */
  function keep(){
    var d={};
    [].forEach.call(form.querySelectorAll('[data-say],#owner_name'),function(el){if(el.type!=='password')d[el.id]=el.value;});
    try{sessionStorage.setItem(KEY,JSON.stringify(d));}catch(e){}
  }
  form.addEventListener('change',keep);
  try{var old=JSON.parse(sessionStorage.getItem(KEY)||'{}');Object.keys(old).forEach(function(id){if($(id)&&!$(id).value)$(id).value=old[id];});}catch(e){}
  if(history.state&&history.state.step)history.replaceState(null,'');

  /* ---- Google Maps link: checked while the rest is filled in */
  var place=$('google_place_id'),found=$('placeFound'),known={},timer=0;
  function lookUp(){
    var link=place.value.trim();
    found.textContent='';
    if(!link||known[link])return known[link]&&good(known[link]);
    found.textContent='Checking the link…';
    var d=new FormData();d.append('link',link);
    fetch('register_place.php',{method:'POST',body:d}).then(function(r){return r.json();}).then(function(r){
      if(place.value.trim()!==link)return;
      found.textContent='';
      if(r.ok){known[link]=r;good(r);}else if(r.message)say(place,r.message);
    }).catch(function(){found.textContent='';});
  }
  function good(r){
    say(place,'');
    found.textContent=r.name?'Found: '+r.name:'The link is correct.';
    if(r.address&&!$('address').value){$('address').value=r.address;say($('address'),'');}
  }
  place.addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(lookUp,500);});
  $('placeLater').addEventListener('click',function(){
    var later=$('place_later').value!=='1';
    $('place_later').value=later?'1':'';
    place.disabled=later;$('placeBox').hidden=later;say(place,'');
    this.textContent=later?'Add the link now':'I will add the link later';
    if(!later)place.focus();
  });

  /* ---- services of the chosen type of business */
  function services(){
    var id=$('category_id').value,box=$('facilities');
    box.textContent='';
    if(!id)return;
    fetch('register_facilities.php?category_id='+encodeURIComponent(id),{headers:{Accept:'application/json'}}).then(function(r){return r.json();}).then(function(r){
      if($('category_id').value!==id||!r.ok||!r.facilities.length)return;
      box.innerHTML='<fieldset><legend>Services you offer</legend><div class="ticks"></div></fieldset>';
      r.facilities.forEach(function(f){
        var l=document.createElement('label'),c=document.createElement('input');
        c.type='checkbox';c.name='facilities[]';c.value=f.id;
        l.appendChild(c);l.appendChild(document.createTextNode(f.facility_name||''));
        box.querySelector('.ticks').appendChild(l);
      });
    }).catch(function(){});
  }
  $('category_id').addEventListener('change',services);
  if($('category_id').value)services();

  /* ---- sending */
  function wait(on){
    var b=steps[1].querySelector('.btn');
    busy=on;b.disabled=on;b.textContent=on?'Creating your QR code…':'Create my QR code';
  }
  function answer(r){
    if(r.hidden)$('hiddenSlot').innerHTML=r.hidden;
    if(r.ok){
      try{sessionStorage.removeItem(KEY);}catch(e){}
      location.replace(r.redirect||'dashboard.php');return;
    }
    // The form was sent too quickly, or the page had been open for a very
    // long time. Both settle by themselves; the person waits a moment.
    if('captcha' in r&&!r.captcha&&!retried){retried=true;setTimeout(send,2300);return;}
    wait(false);
    var slot=$('captchaSlot'),fields=r.fields||{},first=null;
    slot.innerHTML=r.captcha||'';
    if(r.captcha&&$('_cf_a')){
      var why=document.createElement('p');why.className='wrong';why.setAttribute('role','alert');why.textContent=fields.form||'';
      slot.firstElementChild.append(why);
      $('_cf_a').focus();return;
    }
    Object.keys(fields).forEach(function(name){
      var el=form.querySelector('[name="'+name+'"]');
      if(name==='form'||!el){note.textContent=fields[name];return;}
      say(el,fields[name]);
      if(!first)first=el;
    });
    if(r.login){
      note.textContent=(r.fields&&r.fields.email)||'';
      var a=document.createElement('a');a.href=r.login;a.textContent='Go to login';a.style.color='inherit';
      note.append(' ',a);
    }
    if(first&&first.closest('[data-step="1"]')&&step===2)show(1,false);
    if(first){first.focus();if(r.login)scrollTo(0,0);}else scrollTo(0,0);
  }
  function send(){
    var d=new FormData(form),r=known[place.value.trim()];
    if(r&&!place.disabled)d.set('google_place_id',r.place_id);
    fetch(location.pathname,{method:'POST',body:d,headers:{Accept:'application/json'}}).then(function(x){return x.json();}).then(answer,function(){
      wait(false);
      note.textContent=navigator.onLine===false?'There is no internet connection. Nothing is lost: press the button again when it is back.':'That did not work. Nothing is lost: please press the button once more.';
      scrollTo(0,0);
    });
  }
  form.addEventListener('submit',function(e){
    e.preventDefault();
    if(step===1){forward();return;}
    if(busy)return;
    note.textContent='';
    if(!check(1)){show(1,false);check(1);return;}
    if(!check(2))return;
    retried=false;wait(true);send();
  });
})();
</script>
<?php $authJsShowOnly = true; require __DIR__ . '/../partials/auth_js.php'; ?>
<?php require __DIR__ . '/../partials/ak_connect_tag.php'; ?>
<?php require __DIR__ . '/../partials/cookie_banner.php'; ?>
</body>
</html>
