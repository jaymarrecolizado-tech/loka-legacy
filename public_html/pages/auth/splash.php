<?php
/** Short pre-login splash. Continue by tapping the vehicle (no button). */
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
  html, body { height: 100%; }
  body {
    font-family: Rajdhani, sans-serif;
    background: #070b16;
    color: #eef4ff;
    overflow: hidden;
    cursor: pointer;
  }
  .scene {
    min-height: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 28px;
    padding: 24px;
    background:
      radial-gradient(ellipse at 50% 40%, rgba(30,77,183,.28), transparent 55%),
      linear-gradient(#070b16, #0a1228);
  }
  .marks { display: flex; align-items: center; gap: 22px; opacity: 0; animation: fade 0.6s ease forwards; }
  .marks img { height: 52px; width: auto; }
  h1 {
    font-family: Orbitron, sans-serif;
    font-size: clamp(18px, 4vw, 28px);
    letter-spacing: .18em;
    opacity: 0;
    animation: fade 0.6s ease .15s forwards;
  }
  h1 span { color: #00d4ff; }
  .road {
    width: min(640px, 92vw);
    height: 210px;
    position: relative;
    overflow: hidden;
  }
  .asphalt {
    position: absolute; left: 0; right: 0; bottom: 38px; height: 8px;
    background: repeating-linear-gradient(90deg, #f5c518 0 28px, transparent 28px 52px);
    opacity: .85;
    animation: dash 0.6s linear infinite;
  }
  .van {
    position: absolute; bottom: 42px; left: -70%;
    width: min(340px, 78vw);
    animation: drive 2.2s cubic-bezier(.2,.7,.2,1) forwards;
    filter: drop-shadow(0 18px 18px rgba(0,0,0,.45));
  }
  .van:focus { outline: 2px solid #00d4ff; outline-offset: 8px; }
  .wheel { transform-origin: center; animation: spin 0.45s linear infinite; }
  .beam {
    position: absolute; bottom: 78px; left: 62%;
    width: 180px; height: 36px;
    background: linear-gradient(90deg, rgba(255,236,160,.55), transparent);
    clip-path: polygon(0 40%, 100% 0, 100% 100%, 0 60%);
    animation: drive 2.2s cubic-bezier(.2,.7,.2,1) forwards, glow 1s ease-in-out infinite alternate;
    pointer-events: none;
  }
  .sub { font-size: 15px; letter-spacing: .12em; color: #8899bb; opacity: 0; animation: fade .6s ease .9s forwards; }
  @keyframes fade { to { opacity: 1; } }
  @keyframes dash { to { background-position: 52px 0; } }
  @keyframes spin { to { transform: rotate(360deg); } }
  @keyframes glow { from { opacity: .35; } to { opacity: .8; } }
  @keyframes drive { to { left: 18%; } }
  @media (prefers-reduced-motion: reduce) {
    .van, .beam, .asphalt, .wheel, .marks, h1, .sub { animation: none !important; opacity: 1; }
    .van, .beam { left: 18%; }
  }
</style>
</head>
<body>
  <div class="scene" id="splash">
    <div class="marks">
      <img src="<?= e($dict) ?>" alt="DICT Region II">
      <img src="<?= e($bp) ?>" alt="Bagong Pilipinas">
    </div>
    <h1>LOKA <span>FLEET</span></h1>
    <div class="road">
      <div class="beam"></div>
      <svg class="van" id="van" viewBox="0 0 340 150" role="img" tabindex="0" aria-label="LOKA fleet vehicle. Continue to sign in.">
        <ellipse cx="170" cy="132" rx="120" ry="10" fill="rgba(0,0,0,.35)"/>
        <path d="M48 98 L62 58 H128 L152 38 H268 Q292 38 300 62 L312 98 Z" fill="#eef4ff"/>
        <path d="M62 70 H300" stroke="#1e4db7" stroke-width="10"/>
        <path d="M62 82 H300" stroke="#f5c518" stroke-width="3"/>
        <path d="M132 58 L152 42 H262 L270 58 Z" fill="#7ec8e3" opacity=".9"/>
        <rect x="70" y="86" width="70" height="22" rx="3" fill="#0c1f4a"/>
        <text x="105" y="102" text-anchor="middle" font-family="Orbitron, sans-serif" font-size="11" fill="#00d4ff">LOKA</text>
        <circle class="wheel" cx="96" cy="108" r="18" fill="#111" stroke="#8899bb" stroke-width="3"/>
        <circle class="wheel" cx="96" cy="108" r="7" fill="#8899bb"/>
        <circle class="wheel" cx="250" cy="108" r="18" fill="#111" stroke="#8899bb" stroke-width="3"/>
        <circle class="wheel" cx="250" cy="108" r="7" fill="#8899bb"/>
        <circle cx="308" cy="90" r="5" fill="#ffdc6b"/>
        <circle cx="56" cy="90" r="4" fill="#e82333"/>
      </svg>
      <div class="asphalt"></div>
    </div>
    <p class="sub">DICT REGION II</p>
  </div>
  <script>
    const next = <?= json_encode($next, JSON_UNESCAPED_SLASHES) ?>;
    const go = () => { if (!window.__lokaGo) { window.__lokaGo = true; window.location = next; } };
    document.getElementById('splash').addEventListener('click', go);
    document.getElementById('van').addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); }
    });
    const wait = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 400 : 2800;
    setTimeout(go, wait);
  </script>
</body>
</html>
