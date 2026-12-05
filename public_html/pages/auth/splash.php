<?php
/** Pre-login splash: 3D van waits for a click, then drives, then sign-in. */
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
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    gap: 14px; padding: 20px 12px 36px;
    background: radial-gradient(ellipse 80% 50% at 50% 38%, rgba(20,70,170,.35), transparent 70%), linear-gradient(#081426, #050a14 72%);
  }
  .marks { display: flex; align-items: center; gap: 18px; }
  .marks img { height: 46px; width: auto; }
  h1 { font-family: Orbitron, sans-serif; font-size: clamp(20px, 4.4vw, 32px); letter-spacing: .2em; }
  h1 em { color: #3ee0ff; font-style: normal; }
  .stage {
    width: min(920px, 100%); height: 340px;
    perspective: 920px; perspective-origin: 50% 40%;
    position: relative; overflow: hidden;
  }
  .road {
    position: absolute; left: -10%; right: -10%; bottom: 18px; height: 240px;
    transform: rotateX(78deg);
    background: linear-gradient(#1b2740, #0e1628);
    box-shadow: 0 0 40px rgba(0,0,0,.35) inset;
  }
  .road::after {
    content: "";
    position: absolute; left: 0; right: 0; top: 48%;
    height: 8px;
    background: repeating-linear-gradient(90deg, #f5c518 0 28px, transparent 28px 52px);
  }
  .rig {
    --l: 250px; --h: 78px; --d: 118px;
    position: absolute; left: 50%; top: 42%;
    width: var(--l); height: var(--h);
    margin-left: calc(var(--l) / -2); margin-top: calc(var(--h) / -2);
    transform-style: preserve-3d;
    transform: rotateX(-12deg) rotateY(34deg);
    animation: idle 3.6s ease-in-out infinite;
    cursor: pointer;
  }
  .rig.drive { animation: driveOff 2.4s cubic-bezier(.18,.8,.22,1) forwards; }
  .panel, .wheel, .glass {
    position: absolute; left: 50%; top: 50%;
    transform-style: preserve-3d;
  }
  .side {
    width: var(--l); height: var(--h);
    margin: calc(var(--h) / -2) 0 0 calc(var(--l) / -2);
    background: linear-gradient(#f7fbff, #c9d5e8);
    border: 1px solid #9aabc4;
  }
  .side.left { transform: rotateY(-90deg) translateZ(calc(var(--d) / 2)); }
  .side.right {
    transform: rotateY(90deg) translateZ(calc(var(--d) / 2));
    background:
      linear-gradient(#0b3a82, #0b3a82) 0 58%/100% 18px no-repeat,
      linear-gradient(#f5c518, #f5c518) 0 76%/100% 4px no-repeat,
      linear-gradient(#f7fbff, #c9d5e8);
  }
  .side.left {
    background:
      linear-gradient(#0b3a82, #0b3a82) 0 58%/100% 18px no-repeat,
      linear-gradient(#f5c518, #f5c518) 0 76%/100% 4px no-repeat,
      linear-gradient(#f7fbff, #c9d5e8);
  }
  .brand {
    position: absolute; left: 0; right: 0; top: 56%;
    text-align: center; font-family: Orbitron, sans-serif;
    font-size: 13px; font-weight: 700; color: #e8f7ff; letter-spacing: .12em;
    pointer-events: none;
  }
  .front, .rear {
    width: var(--d); height: var(--h);
    margin: calc(var(--h) / -2) 0 0 calc(var(--d) / -2);
  }
  .front {
    transform: translateZ(calc(var(--l) / 2));
    background: linear-gradient(#eef4ff, #b7c4d8);
    border: 1px solid #9aabc4;
  }
  .rear {
    transform: rotateY(180deg) translateZ(calc(var(--l) / 2));
    background: linear-gradient(#d5deec, #9eafc8);
    border: 1px solid #9aabc4;
  }
  .top {
    width: var(--d); height: var(--l);
    margin: calc(var(--l) / -2) 0 0 calc(var(--d) / -2);
    transform: rotateX(90deg) translateZ(calc(var(--h) / 2));
    background: linear-gradient(#ffffff, #d5deec);
    border: 1px solid #9aabc4;
  }
  .bottom {
    width: var(--d); height: var(--l);
    margin: calc(var(--l) / -2) 0 0 calc(var(--d) / -2);
    transform: rotateX(-90deg) translateZ(calc(var(--h) / 2));
    background: #2a3548;
  }
  .glass {
    width: calc(var(--d) - 16px); height: 28px;
    margin: -36px 0 0 calc((var(--d) - 16px) / -2);
    transform: translateZ(calc(var(--l) / 2 + 1px));
    background: linear-gradient(#9fd7f2, #1a4d86);
    border-radius: 3px 3px 0 0;
  }
  .lamp {
    position: absolute; bottom: 14px; width: 18px; height: 10px; border-radius: 2px;
    background: #ffe27a; box-shadow: 0 0 10px #ffe27a;
  }
  .lamp.a { left: 16px; } .lamp.b { right: 16px; }
  .tail { position: absolute; top: 18px; width: 16px; height: 8px; background: #e23b3b; }
  .tail.a { left: 14px; } .tail.b { right: 14px; }
  .wheel-pos {
    position: absolute; left: 50%; top: 50%;
    width: 34px; height: 34px; margin: -17px 0 0 -17px;
    transform-style: preserve-3d;
  }
  .wheel {
    width: 34px; height: 34px; border-radius: 50%;
    background: radial-gradient(circle at 40% 35%, #d0d6e0 0 8px, #222 9px 13px, #111 14px);
    box-shadow: inset 0 0 0 3px #6f7c90;
  }
  .w1 { transform: translate3d(calc(var(--d) / 2 + 1px), 28px, 70px); }
  .w2 { transform: translate3d(calc(var(--d) / -2 - 1px), 28px, 70px); }
  .w3 { transform: translate3d(calc(var(--d) / 2 + 1px), 28px, -70px); }
  .w4 { transform: translate3d(calc(var(--d) / -2 - 1px), 28px, -70px); }
  .rig.drive .wheel { animation: spin .28s linear infinite; }
  .hint { letter-spacing: .14em; color: #8ea0c4; font-size: 15px; }
  @keyframes idle {
    0%, 100% { transform: rotateX(-12deg) rotateY(28deg); }
    50% { transform: rotateX(-12deg) rotateY(40deg); }
  }
  @keyframes driveOff {
    0% { transform: rotateX(-12deg) rotateY(34deg) translate3d(0,0,0); }
    100% { transform: rotateX(-10deg) rotateY(16deg) translate3d(28vw, 8px, 36px); }
  }
  @keyframes spin { to { transform: rotate(360deg); } }
</style>
</head>
<body>
  <div class="scene">
    <div class="marks">
      <img src="<?= e($dict) ?>" alt="DICT Region II">
      <img src="<?= e($bp) ?>" alt="Bagong Pilipinas">
    </div>
    <h1>LOKA <em>FLEET</em></h1>
    <div class="stage">
      <div class="road"></div>
      <div class="rig" id="van" title="Tap the van to start" role="img" aria-label="3D LOKA fleet van">
        <div class="panel side left"><div class="brand">LOKA FLEET</div></div>
        <div class="panel side right"><div class="brand">LOKA FLEET</div></div>
        <div class="panel top"></div>
        <div class="panel bottom"></div>
        <div class="panel rear"><span class="tail a"></span><span class="tail b"></span></div>
        <div class="panel front">
          <span class="lamp a"></span><span class="lamp b"></span>
        </div>
        <div class="glass"></div>
        <div class="wheel-pos w1"><div class="wheel"></div></div>
        <div class="wheel-pos w2"><div class="wheel"></div></div>
        <div class="wheel-pos w3"><div class="wheel"></div></div>
        <div class="wheel-pos w4"><div class="wheel"></div></div>
      </div>
    </div>
    <p class="hint" id="hint">Tap the van to start</p>
  </div>
  <script>
    const next = <?= json_encode($next, JSON_UNESCAPED_SLASHES) ?>;
    const van = document.getElementById('van');
    const hint = document.getElementById('hint');
    let started = false, went = false;
    const go = () => { if (went) return; went = true; window.location = next; };
    van.addEventListener('click', () => {
      if (started) return;
      started = true;
      hint.textContent = '';
      van.classList.add('drive');
    });
    van.addEventListener('animationend', (e) => {
      if (e.target === van && e.animationName === 'driveOff') go();
    });
  </script>
</body>
</html>
