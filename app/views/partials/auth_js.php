<?php
/* Small helpers for the account pages. The sign-up form guards its own button. */
$authJsShowOnly = $authJsShowOnly ?? false;
?>
<script>
document.querySelectorAll('[data-show]').forEach(function(b){
  var f=document.getElementById(b.getAttribute('data-show'));
  b.setAttribute('aria-label','Show password');
  b.addEventListener('click',function(){
    var hide=f.type==='text';
    f.type=hide?'password':'text';
    b.textContent=hide?'Show':'Hide';
    b.setAttribute('aria-label',(hide?'Show':'Hide')+' password');
    f.focus();
  });
});
<?php if (!$authJsShowOnly): ?>
// One press is enough: the button waits for the answer.
document.querySelectorAll('form[method=post]').forEach(function(f){
  f.addEventListener('submit',function(){
    var b=f.querySelector('.btn');
    setTimeout(function(){b.disabled=true;},0);
  });
});
// Coming back with the browser's Back button must not leave it asleep.
addEventListener('pageshow',function(){document.querySelectorAll('.btn[disabled]').forEach(function(b){b.disabled=false;});});
<?php endif; ?>
</script>
