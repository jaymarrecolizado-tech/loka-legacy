<?php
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
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  html, body { height: 100%; }
  body {
    font-family: "Segoe UI", system-ui, -apple-system, sans-serif;
    background: #0c1526;
    color: #142033;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
  }
  body::before {
    content: "";
    position: fixed; top: 0; left: 0; right: 0; height: 4px;
    background: #0038a8;
    background: linear-gradient(90deg, #0038a8 0 50%, #ce1126 50% 100%);
  }
  .card {
    width: min(400px, calc(100% - 40px));
    background: #fff;
    border-radius: 12px;
    padding: 36px 32px 28px;
    text-align: center;
    box-shadow: 0 18px 40px rgba(0, 0, 0, .28);
    animation: rise .45s ease both;
  }
  .seals {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 18px;
    margin-bottom: 18px;
  }
  .seals img { width: 72px; height: 72px; object-fit: contain; }
  h1 {
    font-size: 26px;
    font-weight: 700;
    letter-spacing: .01em;
    color: #0f1b2e;
  }
  .sub {
    margin-top: 6px;
    margin-bottom: 28px;
    color: #5c6b80;
    font-size: 14px;
    line-height: 1.45;
  }
  #enter {
    display: block;
    width: 100%;
    border: 0;
    border-radius: 8px;
    padding: 13px 20px;
    background: #1e4db7;
    color: #fff;
    font: 600 15px/1.2 "Segoe UI", system-ui, sans-serif;
    cursor: pointer;
    transition: background .15s, transform .15s;
  }
  #enter:hover { background: #173f98; }
  #enter:active { transform: scale(.98); }
  .wipe {
    position: fixed;
    background: #1e4db7;
    border-radius: 8px;
    pointer-events: none;
    z-index: 4;
    display: none;
  }
  @keyframes rise {
    from { opacity: 0; transform: translateY(12px); }
    to { opacity: 1; transform: none; }
  }
  @media (prefers-reduced-motion: reduce) {
    .card { animation: none; }
  }
</style>
</head>
<body>
  <div class="wipe" id="wipe"></div>
  <div class="card">
    <div class="seals">
      <img src="<?= e($dict) ?>" alt="DICT">
      <img src="<?= e($bp) ?>" alt="Bagong Pilipinas">
    </div>
    <h1>LOKA Fleet</h1>
    <p class="sub">DICT Region II · Fleet Management</p>
    <button id="enter" type="button">Sign in</button>
  </div>
  <script>
    const next = <?= json_encode($next, JSON_UNESCAPED_SLASHES) ?>;
    const enter = document.getElementById('enter');
    const wipe = document.getElementById('wipe');
    let started = false;
    const go = () => { window.location = next; };
    enter.addEventListener('click', () => {
      if (started) return;
      started = true;
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        go();
        return;
      }
      enter.style.visibility = 'hidden';
      const r = enter.getBoundingClientRect();
      wipe.style.display = 'block';
      wipe.style.left = r.left + 'px';
      wipe.style.top = r.top + 'px';
      wipe.style.width = r.width + 'px';
      wipe.style.height = r.height + 'px';
      const anim = wipe.animate([
        { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px', borderRadius: '8px' },
        { left: '0px', top: '0px', width: '100%', height: '100%', borderRadius: '0px' }
      ], { duration: 700, easing: 'cubic-bezier(0.4, 0, 0.2, 1)', fill: 'forwards' });
      anim.onfinish = go;
    });
  </script>
</body>
</html>
