<?php
/** Pre-login splash: fleet van drives in, then continues to sign-in. */
$next = $lokaSplashNext ?? (rtrim(APP_URL, '/') . '/?page=login&skip_splash=1');
$dict = ASSETS_PATH . '/img/dict.png';
$bp = ASSETS_PATH . '/img/bp_logo.png';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>LOKA Fleet — DICT Region II</title>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@600;800&family=Rajdhani:wght@500;600&display=swap" rel="stylesheet">
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  html, body { height: 100%; background: #06101f; color: #eef4ff; font-family: Rajdhani, sans-serif; overflow: hidden; }
  .scene {
    min-height: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 18px;
    padding: 20px 12px 40px;
    background:
      radial-gradient(ellipse 80% 50% at 50% 40%, rgba(20,70,170,.35), transparent 70%),
      linear-gradient(#081426, #050a14 70%);
  }
  .marks { display: flex; align-items: center; gap: 18px; animation: fade .7s ease both; }
  .marks img { height: 48px; width: auto; }
  h1 {
    font-family: Orbitron, sans-serif;
    font-size: clamp(20px, 4.4vw, 32px);
    letter-spacing: .2em;
    animation: fade .7s ease .1s both;
  }
  h1 em { color: #3ee0ff; font-style: normal; }
  .track {
    width: min(920px, 100%);
    height: 280px;
    position: relative;
    overflow: hidden;
  }
  .ground {
    position: absolute; left: -20%; right: -20%; bottom: 58px; height: 8px;
    background: repeating-linear-gradient(90deg, #f5c518 0 36px, transparent 36px 64px);
    animation: dash .45s linear infinite;
  }
  .ground-shadow {
    position: absolute; left: 0; right: 0; bottom: 0; height: 70px;
    background: linear-gradient(transparent, rgba(0,0,0,.45));
  }
  .mover {
    position: absolute;
    bottom: 28px;
    left: 0;
    width: min(520px, 88vw);
    transform: translateX(-110%);
    animation: rollIn 3.2s cubic-bezier(.18,.82,.22,1) forwards;
    filter: drop-shadow(0 18px 16px rgba(0,0,0,.5));
    cursor: pointer;
  }
  .lights {
    position: absolute;
    left: 90%;
    top: 44%;
    width: 38%;
    height: 26px;
    background: linear-gradient(90deg, rgba(255,240,170,.75), rgba(255,240,170,0));
    clip-path: polygon(0 40%, 100% 0, 100% 100%, 0 60%);
    pointer-events: none;
    mix-blend-mode: screen;
  }
  .wheel {
    transform-box: fill-box;
    transform-origin: center;
    animation: spin .32s linear 10;
  }
  .sub { letter-spacing: .16em; color: #8ea0c4; animation: fade .7s ease 1s both; }
  @keyframes fade { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
  @keyframes dash { to { transform: translateX(-64px); } }
  @keyframes spin { to { transform: rotate(360deg); } }
  @keyframes rollIn {
    0% { transform: translateX(-110%); }
    78% { transform: translateX(22%); }
    88% { transform: translateX(16%); }
    100% { transform: translateX(18%); }
  }
</style>
</head>
<body>
  <div class="scene">
    <div class="marks">
      <img src="<?= e($dict) ?>" alt="DICT Region II">
      <img src="<?= e($bp) ?>" alt="Bagong Pilipinas">
    </div>
    <h1>LOKA <em>FLEET</em></h1>
    <div class="track">
      <div class="ground-shadow"></div>
      <div class="ground"></div>
      <div class="mover" id="van" title="Continue to sign in" role="img" aria-label="DICT fleet van">
        <div class="lights"></div>
        <svg viewBox="0 0 640 250" xmlns="http://www.w3.org/2000/svg">
          <defs>
            <linearGradient id="body" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#ffffff"/>
              <stop offset="55%" stop-color="#e8eef8"/>
              <stop offset="100%" stop-color="#c5d0e3"/>
            </linearGradient>
            <linearGradient id="glass" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#9fd7f2"/>
              <stop offset="100%" stop-color="#1a4d86"/>
            </linearGradient>
            <linearGradient id="stripe" x1="0" y1="0" x2="1" y2="0">
              <stop offset="0%" stop-color="#0b3a82"/>
              <stop offset="100%" stop-color="#1e5ad4"/>
            </linearGradient>
          </defs>
          <ellipse cx="310" cy="228" rx="230" ry="14" fill="rgba(0,0,0,.35)"/>
          <path d="M92 168 C90 112 112 86 168 78 L430 68 C486 66 518 78 548 108 L602 168 L602 186 C602 196 592 204 580 204 L108 204 C96 204 92 196 92 186 Z" fill="url(#body)" stroke="#9aabc4" stroke-width="2"/>
          <path d="M168 78 L198 48 L438 42 C470 42 500 54 518 82 L430 68 Z" fill="url(#body)" stroke="#9aabc4" stroke-width="2"/>
          <path d="M206 52 L248 52 L248 78 L198 78 Z" fill="url(#glass)"/>
          <path d="M258 50 L338 48 L338 78 L258 78 Z" fill="url(#glass)"/>
          <path d="M348 48 L428 46 L428 78 L348 78 Z" fill="url(#glass)"/>
          <path d="M438 50 L508 86 L498 86 L430 68 Z" fill="url(#glass)"/>
          <rect x="92" y="128" width="510" height="22" fill="url(#stripe)"/>
          <rect x="92" y="150" width="510" height="5" fill="#f5c518"/>
          <text x="250" y="145" font-family="Orbitron, sans-serif" font-size="16" font-weight="700" fill="#e8f7ff">LOKA FLEET</text>
          <rect x="108" y="162" width="86" height="22" rx="3" fill="#0b1c3a"/>
          <text x="151" y="178" text-anchor="middle" font-family="Orbitron, sans-serif" font-size="10" fill="#f5c518">DICT R2</text>
          <rect x="548" y="116" width="28" height="16" rx="3" fill="#ffe27a"/>
          <rect x="100" y="118" width="14" height="12" rx="2" fill="#e23b3b"/>
          <path d="M188 78 L176 108 L168 108 L168 78 Z" fill="#cfd8e6"/>
          <rect x="430" y="118" width="28" height="8" rx="3" fill="#8a9bb3"/>
          <g transform="translate(178 196)"><g class="wheel">
            <circle r="32" fill="#1a1d24"/>
            <circle r="30" fill="none" stroke="#6f7c90" stroke-width="5"/>
            <circle r="12" fill="#c5ccd8"/>
            <path d="M0-18 L4-4 L18 0 L4 4 L0 18 L-4 4 L-18 0 L-4-4 Z" fill="#8b95a8"/>
          </g></g>
          <g transform="translate(500 196)"><g class="wheel">
            <circle r="32" fill="#1a1d24"/>
            <circle r="30" fill="none" stroke="#6f7c90" stroke-width="5"/>
            <circle r="12" fill="#c5ccd8"/>
            <path d="M0-18 L4-4 L18 0 L4 4 L0 18 L-4 4 L-18 0 L-4-4 Z" fill="#8b95a8"/>
          </g></g>
          <path d="M140 204 Q178 186 216 204" fill="none" stroke="#9aabc4" stroke-width="3"/>
          <path d="M462 204 Q500 186 538 204" fill="none" stroke="#9aabc4" stroke-width="3"/>
        </svg>
      </div>
    </div>
    <p class="sub">DICT REGION II</p>
  </div>
  <script>
    const next = <?= json_encode($next, JSON_UNESCAPED_SLASHES) ?>;
    let went = false;
    const go = () => { if (went) return; went = true; window.location = next; };
    const van = document.getElementById('van');
    van.addEventListener('click', go);
    van.addEventListener('animationend', (e) => {
      if (e.target !== van || e.animationName !== 'rollIn') return;
      setTimeout(go, 900);
    });
    setTimeout(go, 4800);
  </script>
</body>
</html>
