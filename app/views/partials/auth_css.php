<?php
/**
 * Layout of the account pages: the shop counter on one side, the form on
 * the other. On a phone only the form and a small picture, so the first
 * field is on the first screen.
 */
?>
  <style>
    body{background:var(--mist)}
    .side{background:radial-gradient(70% 55% at 50% 52%,#1287bd 0,rgba(18,135,189,0) 72%),linear-gradient(var(--sea),#00507a);color:#fff}
    .side .scene{width:min(100%,460px,66vh);margin:auto}
    .side p{max-width:26em;margin:0 auto;text-align:center;font:700 1.3rem/1.35 var(--display)}
    .form{width:min(480px,100% - 40px);margin:auto;padding:34px 0 46px}
    .title{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-bottom:20px}
    .title h1{font-size:clamp(1.9rem,1.5rem + 1.6vw,2.5rem)}
    .title p{margin-top:4px;color:var(--soft)}
    .title img{flex:none;width:96px;height:96px;margin:-8px -10px -8px 0}
    label,legend{display:block;margin-bottom:5px;padding:0;font-weight:600}
    label small,legend small{color:var(--soft);font-weight:400;font-size:.95em}
    .field{margin-bottom:16px}
    .pair{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}
    input:not([type=checkbox]):not([type=hidden]),select,textarea{display:block;width:100%;min-height:50px;padding:11px 14px;border:1.5px solid #9db9c7;border-radius:10px;background:#fff;color:var(--ink);font:400 1.0625rem/1.4 var(--text)}
    input::placeholder,textarea::placeholder{color:#6b8492}
    input:focus,select:focus,textarea:focus{outline:3px solid rgba(255,178,26,.55);outline-offset:0;border-color:var(--sea)}
    [aria-invalid=true]{border-color:var(--bad)!important}
    .help{margin-top:6px;color:var(--soft);font-size:.98rem}
    .wrong{margin-top:6px;color:var(--bad);font-weight:600;font-size:.98rem}
    .wrong:empty,.good:empty{display:none}
    .good{margin-top:6px;color:var(--leaf);font-weight:600;font-size:.98rem}
    .note{margin-bottom:18px;padding:13px 16px;border-radius:10px;background:#fdecea;color:#8c1d18;font-weight:600}
    .note.fine{background:#e2f5e9;color:#125c32}
    .note:empty{display:none}
    .secret{position:relative}
    .secret input{padding-right:78px!important}
    .secret button{position:absolute;right:5px;top:5px;height:40px;padding:0 13px;border:0;border-radius:7px;background:none;color:var(--sea);font:600 1rem/1 var(--text);cursor:pointer}
    .form .btn{width:100%}
    .links{margin-top:20px;text-align:center}
    .links a,.plainlink{font-weight:600}
    .plainlink{padding:0;border:0;background:none;color:var(--sea);font:600 1em/1.4 var(--text);text-decoration:underline;cursor:pointer}
    .cf-box{margin-bottom:18px;padding:16px;border-radius:10px;background:#fff3d6}
    .bar{background:var(--sea);color:#fff}
    .bar .wide{display:flex;align-items:center;justify-content:space-between;gap:16px;min-height:62px}
    .bar a{color:#fff}
    [hidden]{display:none!important}
    @media (min-width:960px){
      .page{display:grid;grid-template-columns:minmax(380px,46%) 1fr;min-height:100vh}
      .side{display:flex;flex-direction:column;gap:12px;position:sticky;top:0;height:100vh;padding:26px 36px 44px}
      .bar{display:none}
      .title img{display:none}
    }
    @media (max-width:959px){.side{display:none}.form{padding-top:24px}}
  </style>
