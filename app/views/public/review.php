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
    #fbText{min-height:110px} #reviewText{min-height:150px;font-size:16px}
    .btn:disabled{opacity:.6;cursor:default}
    .btn-alt{background:#fff;border:1.5px solid var(--peacock);color:var(--peacock)}
    .btn-link{display:block;text-align:center;text-decoration:none;font-size:13.3333px}
    .choice{display:grid;grid-template-columns:1fr 1fr;gap:10px}
    .choice .btn{display:flex;align-items:center;justify-content:center;text-align:center;min-height:56px;margin-top:0}
    .row{display:flex;flex-wrap:wrap;gap:0 10px}.row .btn{flex:1 1 180px}
    .hint{margin:6px 0 0;color:#475569;font-size:.92rem;line-height:1.45}
    @media (max-width:420px){.choice{grid-template-columns:1fr}}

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
    .lead-footer .cta .phone-icon{display:inline-block;font-size:1rem}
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

  <div id="choiceBox" class="box">
    <h3 style="margin:0 0 10px;color:#0b1f4d">Where would you like to share this?</h3>
    <div class="choice">
      <button class="btn btn-alt" type="button" id="tellOwnerBtn">Tell the owner privately</button>
      <a class="btn btn-alt btn-link" id="lowGoogleLink" href="<?= htmlspecialchars($googleReviewUrl) ?>">Write on Google</a>
    </div>
  </div>

  <div id="feedbackBox" class="box">
    <h3 style="margin:0;color:#0b1f4d">Help us improve</h3>
    <label for="fbName">Name (optional)</label><input id="fbName" name="fbName" type="text" maxlength="120" autocomplete="name">
    <label for="fbMobile">Mobile (optional)</label><input id="fbMobile" name="fbMobile" type="tel" inputmode="numeric" autocomplete="tel" maxlength="18" pattern="[0-9+\- ]{10,18}">
    <label for="fbText">Your feedback *</label><textarea id="fbText" name="fbText" maxlength="2000" required aria-required="true"></textarea>
    <button class="btn" id="submitFeedbackBtn">Submit Feedback</button>
  </div>

  <div id="positiveBox" class="box">
    <h3 style="margin:0;color:#0b1f4d"><label for="reviewText" style="margin:0">Write your review</label></h3>
    <p class="hint">A few words are enough, in any language. You can change the text until you are happy with it.</p>
    <textarea id="reviewText" name="reviewText" maxlength="1500" placeholder="What was good? What could be better?" style="margin-top:8px"></textarea>
    <div class="row">
      <button class="btn btn-alt" type="button" id="polishBtn" hidden>Fix my spelling</button>
      <button class="btn btn-alt" type="button" id="readyBtn" hidden>Show a sample text</button>
      <button class="btn btn-alt" type="button" id="undoBtn" hidden>Undo</button>
    </div>
    <p class="hint" id="sampleHint" hidden>This is only a sample. Please change it so that it says what you really experienced.</p>
    <button class="btn" id="copyPostBtn">Continue to Google</button>
  </div>

  <div id="ok" class="ok"></div>
  <div id="err" class="err"></div>
</div></div>

<footer class="lead-footer" role="contentinfo">
  <div class="powered">Powered by <strong><?= htmlspecialchars((string)$systemName) ?></strong></div>
  <?php if (!empty($helplineNumber) || !empty($helplineTel)): ?>
    <div class="cta">
      <span>Want this AI system for your business?</span>
      <a href="tel:<?= htmlspecialchars($helplineTel !== '' ? $helplineTel : (string)$helplineNumber) ?>" aria-label="Call helpline">
        <span class="phone-icon">&#9743;</span>
        Call <?= htmlspecialchars((string)$helplineNumber) ?>
      </a>
    </div>
  <?php endif; ?>
</footer>

<script>
const sessionUuid=<?= json_encode($sessionUuid) ?>,csrfToken=<?= json_encode($csrfToken) ?>,fallbackGoogleUrl=<?= json_encode($googleReviewUrl) ?>;
let selectedRating=0,googleUrl=fallbackGoogleUrl,sampleText='',undoText=null,busy=false,copyWarned=false;
const q=(s)=>document.querySelector(s),qa=(s)=>document.querySelectorAll(s);
const choiceBox=q('#choiceBox'),fbBox=q('#feedbackBox'),posBox=q('#positiveBox'),ok=q('#ok'),err=q('#err');
const reviewText=q('#reviewText'),polishBtn=q('#polishBtn'),readyBtn=q('#readyBtn'),undoBtn=q('#undoBtn'),postBtn=q('#copyPostBtn'),sampleHint=q('#sampleHint');
function show(el,on){el.classList.toggle('show',on);}
function showOk(m){ok.textContent=m;ok.style.display='block';err.style.display='none';}
function showErr(m){err.textContent=m;err.style.display='block';ok.style.display='none';}
function clearMsg(){ok.style.display='none';err.style.display='none';}
async function post(data){
  const fd=new FormData();Object.keys(data).forEach(k=>fd.append(k,data[k]));fd.append('csrf_token',csrfToken);
  const r=await fetch('review_api.php',{method:'POST',body:fd,headers:{'Accept':'application/json'}});
  const raw=await r.text();
  let parsed=null;
  try{parsed=JSON.parse(raw);}catch{
    throw new Error('Invalid JSON from server: '+raw.slice(0,180));
  }
  if(!r.ok){throw new Error(parsed.message||'Server returned HTTP '+r.status);}
  return parsed;
}
// Fire-and-forget: still delivered while the browser moves on to Google.
function track(data){
  const fd=new FormData();Object.keys(data).forEach(k=>fd.append(k,data[k]));fd.append('csrf_token',csrfToken);
  try{if(navigator.sendBeacon&&navigator.sendBeacon('review_api.php',fd))return;}catch{}
  fetch('review_api.php',{method:'POST',body:fd,keepalive:true}).catch(()=>{});
}
function setStars(r){qa('.star').forEach(b=>b.classList.toggle('active',Number(b.dataset.rating)<=r));}
function refreshEditor(){
  const typed=reviewText.value.trim()!=='';
  polishBtn.hidden=!typed;
  readyBtn.hidden=typed||sampleText==='';
  undoBtn.hidden=undoText===null;
  sampleHint.hidden=!typed||reviewText.value.trim()!==sampleText;
  postBtn.textContent=typed?'Copy & Post on Google':'Continue to Google';
  [polishBtn,readyBtn,undoBtn,postBtn].forEach(b=>{b.disabled=busy;});
  reviewText.readOnly=busy;
}
function replaceText(t){undoText=reviewText.value;reviewText.value=t;refreshEditor();}

qa('.star').forEach(btn=>btn.addEventListener('click',async()=>{
  try{
    const r=Number(btn.dataset.rating);selectedRating=r;setStars(r);clearMsg();q('#lbl').textContent=`You selected ${r} star${r>1?'s':''}`;
    const res=await post({action:'rate',session_uuid:sessionUuid,rating:r}); if(!res.ok){showErr(res.message||'Failed');return;}
    if(res.path==='feedback'){
      show(posBox,false);
      if(res.google_review_url){
        q('#lowGoogleLink').href=res.google_review_url;
        show(choiceBox,true);show(fbBox,false);
      }else{show(choiceBox,false);show(fbBox,true);}
      return;
    }
    show(choiceBox,false);show(fbBox,false);
    const p=await post({action:'get_positive_review',session_uuid:sessionUuid});
    if(!p.ok){showErr(p.message||'No review ready');return;}
    // The ready text is only a sample behind a button: the customer's own
    // words come first. When none is available the button never appears.
    googleUrl=p.google_review_url;sampleText=(p.review_text||'').trim();
    busy=false;refreshEditor();show(posBox,true);
    // The review is now allocated to this session. Lock the stars so a
    // stray tap cannot downgrade a delivered review (which would force a
    // refund and waste the buffered text).
    qa('.star').forEach(b=>{b.disabled=true;b.style.cursor='default';});
  }catch(e){
    showErr((e&&e.message)?e.message:'Unable to load review. Please try again.');
  }
}));

q('#tellOwnerBtn').addEventListener('click',()=>{show(fbBox,true);q('#fbText').focus();});
q('#lowGoogleLink').addEventListener('click',()=>track({action:'google_choice',session_uuid:sessionUuid}));

q('#submitFeedbackBtn').addEventListener('click',async()=>{
  const b=q('#submitFeedbackBtn');
  try{
    if(selectedRating<1||selectedRating>3){showErr('Select 1-3 stars first.');return;}
    if(!q('#fbText').value.trim()){showErr('Feedback text is required.');return;}
    b.disabled=true;
    const r=await post({action:'submit_feedback',session_uuid:sessionUuid,name:q('#fbName').value.trim(),mobile:q('#fbMobile').value.trim(),feedback_text:q('#fbText').value.trim()});
    if(!r.ok){showErr(r.message||'Could not submit.');return;}
    showOk(r.message||'Thank you for your feedback.');
    // One message per visit, so the form goes away once it is sent. The
    // Google choice stays on screen.
    show(fbBox,false);q('#tellOwnerBtn').disabled=true;q('#tellOwnerBtn').textContent='Sent to the owner';
  }catch(e){
    showErr((e&&e.message)?e.message:'Could not submit feedback.');
  }finally{b.disabled=false;}
});

reviewText.addEventListener('input',()=>{undoText=null;refreshEditor();});
readyBtn.addEventListener('click',()=>{clearMsg();replaceText(sampleText);});
undoBtn.addEventListener('click',()=>{clearMsg();reviewText.value=undoText;undoText=null;refreshEditor();});
polishBtn.addEventListener('click',async()=>{
  const t=reviewText.value.trim();if(!t||busy)return;
  clearMsg();busy=true;polishBtn.textContent='Checking…';refreshEditor();
  try{
    const r=await post({action:'polish_review',session_uuid:sessionUuid,review_text:t});
    busy=false;
    if(!r.ok){showErr(r.message||'Could not check the spelling right now.');}
    else if(r.review_text===t){showOk('No mistakes found.');}
    else{replaceText(r.review_text);showOk('Spelling checked. Please read it once before posting.');}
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
postBtn.addEventListener('click',async()=>{
  if(busy)return;
  const t=reviewText.value.trim();
  busy=true;refreshEditor();
  const copied=t===''?true:await copyReview(t);
  // Completion tracking only — the visit was already billed server-side
  // when the review step opened, and nothing here may hold the customer up.
  track({action:'mark_review_used',session_uuid:sessionUuid,review_text:t});
  if(!copied&&!copyWarned){
    // Tell them once, then let the next tap go through regardless.
    copyWarned=true;busy=false;refreshEditor();
    showErr('Your phone did not allow copying. Hold the text above to copy it, then tap the button again.');
    return;
  }
  postBtn.textContent='Opening Google…';
  if(t!==''&&copied)showOk('Copied. On Google, choose your stars and paste the text.');
  setTimeout(()=>location.href=googleUrl,t===''?200:900);
});
// Coming back from Google: make the page usable again.
window.addEventListener('pageshow',e=>{if(e.persisted){busy=false;refreshEditor();}});
</script>
</body>
</html>
