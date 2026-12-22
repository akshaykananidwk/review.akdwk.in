<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title>Rate Your Experience</title>
  <style>
    :root{--navy:#0b1f4d;--saffron:#ff8c1a;--gold:#d4af37;--peacock:#005f8f}*{box-sizing:border-box}
    html,body{height:100%}
    body{margin:0;background:linear-gradient(180deg,#f7f8fc,#eef2ff);font-family:Segoe UI,Arial,sans-serif;display:flex;flex-direction:column;min-height:100vh}
    .wrap{max-width:720px;margin:22px auto;padding:14px;flex:1;width:100%;padding-bottom:130px}
    .card{background:#fff;border-radius:16px;padding:20px;border-top:5px solid var(--saffron);box-shadow:0 10px 26px rgba(11,31,77,.1)}
    .stars{display:flex;justify-content:center;gap:8px;margin:16px 0}.star{width:52px;height:52px;border-radius:50%;border:1px solid #dbe3f0;background:#f8fafc;cursor:pointer;font-size:24px;color:#9ca3af}
    .star.active,.star:hover{color:#d97706;border-color:var(--gold);background:#fff7e6}
    .box{display:none;margin-top:12px;border:1px solid #e2e8f0;background:#f8fafc;border-radius:12px;padding:12px}.show{display:block}
    label{display:block;margin:8px 0 5px;color:#0b1f4d;font-weight:600} input,textarea{width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:10px}
    .btn{margin-top:10px;width:100%;border:0;border-radius:12px;padding:12px;font-weight:700;background:linear-gradient(90deg,var(--saffron),var(--gold));cursor:pointer}
    .ok,.err{display:none;margin-top:10px;padding:10px;border-radius:10px}.ok{background:#ecfdf5;border:1px solid #bbf7d0}.err{background:#fef2f2;border:1px solid #fecaca}
    textarea{font:inherit;line-height:1.5;resize:vertical}
    #fbText{min-height:90px} #reviewText{min-height:130px;font-size:16px}
    .ask{margin:8px 0 10px;padding-left:20px;color:#334155;line-height:1.6}
    .btn-google{padding:16px;font-size:1.12rem}
    .private{margin-top:16px;border-top:1px solid #e2e8f0;padding-top:12px}
    .private summary{cursor:pointer;color:var(--peacock);font-weight:600;padding:6px 0}
    .btn:disabled{opacity:.6;cursor:default}
    .btn-alt{background:#fff;border:1.5px solid var(--peacock);color:var(--peacock)}
    .row{display:flex;flex-wrap:wrap;gap:0 10px}.row .btn{flex:1 1 180px}
    .hint{margin:6px 0 0;color:#475569;font-size:.92rem;line-height:1.45}

    /* ---------- Sticky Lead-Generation Footer ---------- */
    .lead-footer{
      position:fixed;left:0;right:0;bottom:0;
      background:linear-gradient(90deg,var(--peacock),var(--navy));
      color:#fff;text-align:center;padding:12px 14px 14px;
      box-shadow:0 -6px 18px rgba(11,31,77,.18);
      font-family:Segoe UI,Arial,sans-serif;
      z-index:100;
    }
    .lead-footer .powered{font-size:.92rem;font-weight:600;opacity:.95}
    .lead-footer .powered strong{color:#ffd34d}
    .lead-footer .cta{
      margin-top:6px;font-weight:700;font-size:.95rem;
      display:flex;justify-content:center;align-items:center;gap:8px;flex-wrap:wrap;
    }
    .lead-footer .cta a{
      color:#1e293b;background:linear-gradient(90deg,#f4b400,var(--gold));
      text-decoration:none;border-radius:999px;
      padding:7px 14px;font-weight:800;font-size:.95rem;
      display:inline-flex;align-items:center;gap:6px;
    }
    .lead-footer .cta a:hover{filter:brightness(1.05)}
    @media (max-width:480px){
      .lead-footer .cta{font-size:.86rem}
      .lead-footer .cta a{padding:6px 12px;font-size:.86rem}
      .lead-footer .powered{font-size:.82rem}
    }
  </style>
</head>
<body>
<div class="wrap"><div class="card">
  <h2 style="margin:0;color:#0b1f4d"><?= htmlspecialchars($businessName) ?></h2>
  <p style="margin:6px 0 12px;color:#475569">Please rate your experience.</p>
  <div class="stars"><?php for($i=1;$i<=5;$i++): ?><button class="star" data-rating="<?= $i ?>">&#9733;</button><?php endfor; ?></div>
  <p id="lbl" style="text-align:center;color:#475569">Tap a star to continue</p>

  <!-- One panel for every rating. Google forbids steering unhappy customers
       away from a public review, so nothing here may depend on the stars.
       #googlePart is hidden from everyone alike when the business has no
       credits or no valid plan. -->
  <div id="reviewBox" class="box">
    <div id="googlePart">
    <h3 id="writeTitle" style="margin:0;color:#0b1f4d">Write your review in your own words</h3>
    <ul class="ask" id="askList">
      <li>What did you buy, or what did you come for?</li>
      <li>How was the service?</li>
      <li>What was good, and what could be better?</li>
    </ul>
    <textarea id="reviewText" name="reviewText" maxlength="1500" aria-labelledby="writeTitle" aria-describedby="askList" placeholder="Write here in any language"></textarea>
    <div class="row">
      <button class="btn btn-alt" type="button" id="polishBtn" hidden>Fix my spelling</button>
      <button class="btn btn-alt" type="button" id="undoBtn" hidden>Undo</button>
    </div>
    <button class="btn btn-google" type="button" id="postBtn">Post on Google</button>
    <p class="hint">What you write is copied for you. On Google, choose your stars and paste it.</p>
    </div>
    <p id="googleClosed" class="hint" hidden>Posting on Google from this page is not available right now. You can send a private message to the business instead.</p>

    <details id="privateBox" class="private">
      <summary id="privateTitle">Also send a private message to the business (optional)</summary>
      <p class="hint">Only the business sees this.<span id="alsoGoogle"> You can still post on Google.</span></p>
      <label for="fbText">Your message</label><textarea id="fbText" name="fbText" maxlength="2000"></textarea>
      <label for="fbName">Name (optional)</label><input id="fbName" name="fbName" type="text" maxlength="120" autocomplete="name">
      <label for="fbMobile">Mobile (optional)</label><input id="fbMobile" name="fbMobile" type="tel" inputmode="numeric" autocomplete="tel" maxlength="18" pattern="[0-9+\- ]{10,18}">
      <button class="btn btn-alt" type="button" id="submitFeedbackBtn">Send to the business</button>
    </details>
  </div>

  <div id="ok" class="ok"></div>
  <div id="err" class="err"></div>
</div></div>

<footer class="lead-footer" role="contentinfo">
  <div class="powered">Powered by <strong><?= htmlspecialchars((string)$systemName) ?></strong></div>
  <div class="cta">
    <span>Want this review system for your business?</span>
    <!-- New tab, so a customer in the middle of a review does not lose it. -->
    <a href="<?= htmlspecialchars($signupLink) ?>" target="_blank" rel="noopener">Sign up here</a>
  </div>
</footer>

<script>
const sessionUuid=<?= json_encode($sessionUuid) ?>,csrfToken=<?= json_encode($csrfToken) ?>,googleUrl=<?= json_encode($googleReviewUrl) ?>;
let rated=false,checkedText='',undoText=null,busy=false,copyWarned=false;
const q=(s)=>document.querySelector(s),qa=(s)=>document.querySelectorAll(s);
const box=q('#reviewBox'),ok=q('#ok'),err=q('#err');
const reviewText=q('#reviewText'),polishBtn=q('#polishBtn'),undoBtn=q('#undoBtn'),postBtn=q('#postBtn');
function showOk(m){ok.textContent=m;ok.style.display='block';err.style.display='none';}
function showErr(m){err.textContent=m;err.style.display='block';ok.style.display='none';}
function clearMsg(){ok.style.display='none';err.style.display='none';}
async function post(data){
  const fd=new FormData();Object.keys(data).forEach(k=>fd.append(k,data[k]));fd.append('csrf_token',csrfToken);
  // keepalive: still delivered if the browser moves on to Google meanwhile.
  const r=await fetch('review_api.php',{method:'POST',body:fd,keepalive:true,headers:{'Accept':'application/json'}});
  const raw=await r.text();
  let parsed=null;
  try{parsed=JSON.parse(raw);}catch{throw new Error('Something went wrong. Please try again.');}
  if(!r.ok){throw new Error(parsed.message||'Something went wrong. Please try again.');}
  return parsed;
}
function setStars(r){qa('.star').forEach(b=>b.classList.toggle('active',Number(b.dataset.rating)<=r));}
function refreshEditor(){
  const t=reviewText.value.trim();
  polishBtn.hidden=t===''||t===checkedText;
  undoBtn.hidden=undoText===null;
  [polishBtn,undoBtn,postBtn].forEach(b=>{b.disabled=busy;});
  reviewText.readOnly=busy;
  // Grow with the text so all of it is visible without scrolling the box.
  reviewText.style.height='auto';reviewText.style.height=(reviewText.scrollHeight+4)+'px';
}

function closeGoogle(){
  q('#googlePart').hidden=true;q('#alsoGoogle').hidden=true;q('#googleClosed').hidden=false;
  q('#privateTitle').textContent='Send a private message to the business';q('#privateBox').open=true;
}

// The same for 1 star as for 5. The stars can be changed at any time.
qa('.star').forEach(btn=>btn.addEventListener('click',async()=>{
  const r=Number(btn.dataset.rating);
  setStars(r);clearMsg();q('#lbl').textContent=`You selected ${r} star${r>1?'s':''}`;
  try{
    const res=await post({action:'rate',session_uuid:sessionUuid,rating:r});
    if(!res.ok){showErr(res.message||'Something went wrong. Please try again.');return;}
    // Decided once per visit, so changing the stars never changes the page.
    if(!rated){rated=true;if(res.google===false)closeGoogle();box.classList.add('show');refreshEditor();}
  }catch(e){showErr(e.message);}
}));

reviewText.addEventListener('input',()=>{undoText=null;refreshEditor();});
undoBtn.addEventListener('click',()=>{clearMsg();reviewText.value=undoText;undoText=null;refreshEditor();});
polishBtn.addEventListener('click',async()=>{
  const t=reviewText.value.trim();if(!t||busy)return;
  clearMsg();busy=true;polishBtn.textContent='Checking…';refreshEditor();
  try{
    const r=await post({action:'polish_review',session_uuid:sessionUuid,review_text:t});
    if(!r.ok){showErr(r.message||'Could not check the spelling right now.');}
    else if(r.review_text===t){checkedText=t;showOk('No mistakes found.');}
    else{undoText=reviewText.value;reviewText.value=checkedText=r.review_text;showOk('Spelling checked. Please read it once before posting.');}
  }catch(e){
    showErr('Could not check the spelling right now. You can post your text as it is.');
  }finally{busy=false;polishBtn.textContent='Fix my spelling';refreshEditor();}
});

function copyReview(t){
  // Must run inside the tap itself: iPhones refuse to copy after a wait.
  const legacy=()=>{reviewText.focus();reviewText.select();try{return document.execCommand('copy');}catch{return false;}};
  if(navigator.clipboard&&navigator.clipboard.writeText){return navigator.clipboard.writeText(t).then(()=>true,legacy);}
  return Promise.resolve(legacy());
}
const wait=(ms)=>new Promise(done=>setTimeout(done,ms));
postBtn.addEventListener('click',async()=>{
  if(busy)return;
  const t=reviewText.value.trim();
  busy=true;refreshEditor();
  const copied=t===''?true:await copyReview(t);
  if(!copied&&!copyWarned){
    // Tell them once, then let the next tap go through regardless.
    copyWarned=true;busy=false;refreshEditor();
    showErr('Your phone did not allow copying. Hold the text above to copy it, then tap the button again.');
    return;
  }
  postBtn.textContent='Opening Google…';
  if(t!==''&&copied)showOk('Copied. On Google, choose your stars and paste the text.');
  // The server records the visit, but nothing it says or fails to say may
  // keep the customer from Google: after four seconds they go anyway.
  const recorded=post({action:'post_on_google',session_uuid:sessionUuid,review_text:t}).catch(()=>null);
  await Promise.all([Promise.race([recorded,wait(4000)]),wait(t===''?0:900)]);
  location.href=googleUrl;
});

q('#submitFeedbackBtn').addEventListener('click',async()=>{
  const b=q('#submitFeedbackBtn'),t=q('#fbText').value.trim();
  if(!t){showErr('Please write your message first.');return;}
  b.disabled=true;
  try{
    const r=await post({action:'submit_feedback',session_uuid:sessionUuid,name:q('#fbName').value.trim(),mobile:q('#fbMobile').value.trim(),feedback_text:t});
    if(!r.ok){showErr(r.message||'Could not send the message.');return;}
    showOk(r.message);
    // One message per visit. The Google button above stays where it is.
    q('#privateBox').hidden=true;q('#googleClosed').hidden=true;
  }catch(e){showErr(e.message);}finally{b.disabled=false;}
});
// Coming back from Google: make the page usable again.
window.addEventListener('pageshow',e=>{if(e.persisted){busy=false;postBtn.textContent='Post on Google';refreshEditor();}});
</script>
</body>
</html>
