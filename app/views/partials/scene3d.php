<?php
/**
 * The 3D shop counter.
 *
 * The page shows a still picture first. The live scene takes its place
 * after everything else has loaded, and only where it makes sense: not
 * on a metered or very slow connection, not for people who asked their
 * device for less motion, not on a phone with very little memory.
 *
 * Expects (optional): $sceneFirst  true when the picture is on the first
 *                                  screen of the page
 */
require_once __DIR__ . '/../../helpers/asset_helper.php';
?>
<div class="scene" data-scene3d>
  <img src="<?= assetUrl('3d/counter-420.webp') ?>"
       srcset="<?= assetUrl('3d/counter-420.webp') ?> 420w, <?= assetUrl('3d/counter-760.webp') ?> 760w, <?= assetUrl('3d/counter-1120.webp') ?> 1120w"
       sizes="(max-width:899px) 240px, 540px" width="420" height="450" draggable="false"
       <?= !empty($sceneFirst) ? 'fetchpriority="high"' : 'loading="lazy"' ?>
       alt="A QR code standee and a phone on a shop counter, with five gold stars above them">
</div>
<script>
(function(){
  var box=document.querySelector('[data-scene3d]'),net=navigator.connection||{},asked=false;
  if(!box.offsetWidth||matchMedia('(prefers-reduced-motion:reduce)').matches||net.saveData||/2g/.test(net.effectiveType||'')||navigator.deviceMemory<2||!window.IntersectionObserver)return;
  function load(){if(asked)return;asked=true;var s=document.createElement('script');s.src='<?= assetUrl('scene3d.js') ?>';document.body.appendChild(s);}
  function rest(){window.requestIdleCallback?requestIdleCallback(load,{timeout:1500}):setTimeout(load,200);}
  if(document.readyState==='complete')rest();else{addEventListener('load',rest);setTimeout(rest,4000);}
})();
</script>
