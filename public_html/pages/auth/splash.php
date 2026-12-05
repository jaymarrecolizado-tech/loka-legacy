<?php
/** Pre-login splash: circular enter control, page-curl, then sign-in. */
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
  html, body, .world, .sheet { height: 100%; }
  body { overflow: hidden; background: #07111f; }
  .world { perspective: 1800px; }
  .under { position: fixed; inset: 0; background: #eef3fb; z-index: 0; }
  .sheet {
    position: relative; z-index: 1;
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    gap: 22px; padding: 24px;
    background:
      radial-gradient(circle at 50% 42%, rgba(24,78,168,.32), transparent 58%),
      linear-gradient(#0a1628, #050b16);
    transform-origin: left center;
    position: relative;
  }
  .sheet::after {
    content: "";
    position: absolute; inset: 0 auto 0 0; width: 28px;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,.08));
    opacity: 0; pointer-events: none;
  }
  .sheet.peel {
    animation: peel 1.35s cubic-bezier(.22,.61,.36,1) forwards;
  }
  .sheet.peel::after { animation: edge 1.05s ease forwards; }
  .marks { display: flex; align-items: center; gap: 18px; }
  .marks img { height: 48px; width: auto; }
  h1 {
    font-family: Orbitron, sans-serif; color: #eef4ff;
    font-size: clamp(20px, 4.2vw, 30px); letter-spacing: .2em; font-weight: 800;
  }
  h1 em { color: #3ee0ff; font-style: normal; }
  .enter {
    width: 148px; height: 148px; border: 0; border-radius: 50%;
    position: relative; cursor: pointer;
    background:
      radial-gradient(circle at 35% 30%, #2e6af6, #0c1f4a 62%);
    box-shadow:
      0 0 0 1px rgba(62,224,255,.35),
      0 18px 40px rgba(0,0,0,.35),
      0 0 48px rgba(46,106,246,.35);
    color: #eef4ff;
    display: grid; place-items: center;
    transition: transform .35s cubic-bezier(.22,.8,.2,1), box-shadow .35s ease;
  }
  .enter:hover { transform: translateY(-4px) scale(1.04); }
  .enter:active { transform: scale(.96); }
  .enter .label {
    position: relative; z-index: 1;
    font-family: Orbitron, sans-serif; font-size: 16px; letter-spacing: .22em; font-weight: 800;
  }
  .ring {
    position: absolute; inset: -14px;
    border-radius: 50%;
    border: 2px dashed rgba(62,224,255,.55);
    animation: spin 10s linear infinite;
    pointer-events: none;
  }
  .pulse {
    position: absolute; inset: -6px; border-radius: 50%;
    border: 2px solid rgba(62,224,255,.4);
    animation: pulse 2.2s ease-out infinite;
    pointer-events: none;
  }
  .caption {
    font-family: Rajdhani, sans-serif; letter-spacing: .18em;
    color: #8ea0c4; font-size: 15px;
  }
  @keyframes spin { to { transform: rotate(360deg); } }
  @keyframes pulse {
    0% { transform: scale(.92); opacity: .8; }
    100% { transform: scale(1.18); opacity: 0; }
  }
  @keyframes peel {
    0% { transform: rotateY(0); filter: brightness(1); }
    70% { filter: brightness(1.08); }
    100% { transform: rotateY(-92deg); filter: brightness(.55); }
  }
  @keyframes edge {
    0% { opacity: 0; }
    40% { opacity: 1; }
    100% { opacity: 0; }
  }
</style>
</head>
<body>
  <div class="world">
    <div class="under"></div>
    <div class="sheet" id="sheet">
      <div class="marks">
        <img src="<?= e($dict) ?>" alt="DICT Region II">
        <img src="<?= e($bp) ?>" alt="Bagong Pilipinas">
      </div>
      <h1>LOKA <em>FLEET</em></h1>
      <button class="enter" id="enter" type="button" aria-label="Enter LOKA Fleet">
        <span class="ring"></span>
        <span class="pulse"></span>
        <span class="label">ENTER</span>
      </button>
      <p class="caption" id="hint">Tap to enter</p>
    </div>
  </div>
  <script>
    const next = <?= json_encode($next, JSON_UNESCAPED_SLASHES) ?>;
    const sheet = document.getElementById('sheet');
    const enter = document.getElementById('enter');
    let started = false;
    const go = () => { window.location = next; };
    enter.addEventListener('click', () => {
      if (started) return;
      started = true;
      document.getElementById('hint').textContent = '';
      sheet.classList.add('peel');
    });
    sheet.addEventListener('animationend', (e) => {
      if (e.target === sheet && e.animationName === 'peel') go();
    });
  </script>
</body>
</html>
