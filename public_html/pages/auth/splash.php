<?php
/** Pre-login splash: 3/4 fleet van waits for a click, then drives to sign-in. */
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
    gap: 12px; padding: 16px 12px 28px;
    background: radial-gradient(ellipse 80% 50% at 50% 40%, rgba(20,70,170,.35), transparent 70%), linear-gradient(#081426, #050a14 72%);
  }
  .marks { display: flex; align-items: center; gap: 18px; }
  .marks img { height: 46px; width: auto; }
  h1 { font-family: Orbitron, sans-serif; font-size: clamp(20px, 4.4vw, 32px); letter-spacing: .2em; }
  h1 em { color: #3ee0ff; font-style: normal; }
  .stage {
    width: min(980px, 100%); height: 340px;
    perspective: 1100px;
    position: relative; overflow: hidden;
  }
  .road {
    position: absolute; left: 6%; right: 6%; bottom: 34px; height: 14px;
    background: repeating-linear-gradient(90deg, #f5c518 0 26px, transparent 26px 48px);
    border-radius: 8px; opacity: .9;
  }
  .rig {
    position: absolute; inset: 0;
    display: flex; align-items: flex-end; justify-content: center;
    transform: rotateY(-16deg) rotateX(7deg);
    transform-origin: 50% 80%;
    animation: idle 3.2s ease-in-out infinite;
    cursor: pointer;
  }
  .rig svg { width: min(620px, 92%); height: auto; filter: drop-shadow(0 22px 18px rgba(0,0,0,.45)); }
  .rig.drive { animation: driveOff 2.3s cubic-bezier(.2,.75,.2,1) forwards; }
  .hint { letter-spacing: .14em; color: #8ea0c4; font-size: 15px; min-height: 1.2em; }
  @keyframes idle {
    0%, 100% { transform: rotateY(-18deg) rotateX(7deg); }
    50% { transform: rotateY(-8deg) rotateX(7deg); }
  }
  @keyframes driveOff {
    0% { transform: rotateY(-16deg) rotateX(7deg) translate3d(0,0,0); }
    100% { transform: rotateY(6deg) rotateX(5deg) translate3d(42vw, 12px, 80px); }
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
    <div class="stage">
      <div class="road"></div>
      <div class="rig" id="van" title="Tap the van to start" role="img" aria-label="LOKA fleet van">
        <svg viewBox="0 0 900 420" xmlns="http://www.w3.org/2000/svg">
          <ellipse cx="430" cy="368" rx="270" ry="22" fill="rgba(0,0,0,.38)"/>
          <!-- far side -->
          <path d="M210 210 L560 168 L690 198 L690 292 L560 318 L210 292 Z" fill="#b7c4d8"/>
          <!-- roof -->
          <path d="M250 168 C310 128 430 118 560 132 L690 168 L560 168 C430 154 320 160 250 188 Z" fill="#f7fbff"/>
          <!-- near side body -->
          <path d="M168 228 C176 186 214 168 268 158 L560 132 L560 318 C430 338 300 338 176 312 C160 304 160 250 168 228 Z" fill="#eef4ff" stroke="#9aabc4" stroke-width="2"/>
          <!-- front clip -->
          <path d="M560 132 L690 168 L718 214 L718 292 L690 318 L560 318 Z" fill="#d5deec" stroke="#9aabc4" stroke-width="2"/>
          <!-- windshield -->
          <path d="M572 148 L676 178 L676 228 L568 202 Z" fill="#5ea7d4"/>
          <path d="M580 156 L668 182 L668 190 L578 166 Z" fill="#c9ecff" opacity=".55"/>
          <!-- side windows -->
          <path d="M292 168 L372 160 L372 204 L292 210 Z" fill="#5ea7d4"/>
          <path d="M384 159 L464 151 L464 196 L384 203 Z" fill="#5ea7d4"/>
          <path d="M476 150 L548 144 L548 190 L476 196 Z" fill="#5ea7d4"/>
          <path d="M300 172 L364 166 L364 176 L300 181 Z" fill="#c9ecff" opacity=".45"/>
          <!-- stripe -->
          <path d="M176 248 L560 222 L560 246 L176 272 Z" fill="#0b3a82"/>
          <path d="M176 272 L560 246 L560 254 L176 280 Z" fill="#f5c518"/>
          <text transform="matrix(0.98, -0.08, 0.08, 0.98, 250, 258)" font-family="Orbitron, sans-serif" font-size="22" font-weight="700" fill="#e8f7ff">LOKA FLEET</text>
          <path d="M188 282 L268 276 L268 300 L188 306 Z" fill="#0b1c3a"/>
          <text transform="matrix(0.98, -0.08, 0.08, 0.98, 194, 298)" font-family="Orbitron, sans-serif" font-size="11" fill="#f5c518">DICT R2</text>
          <!-- lights -->
          <ellipse cx="702" cy="236" rx="16" ry="9" fill="#ffe27a"/>
          <ellipse cx="678" cy="242" rx="10" ry="6" fill="#fff3b0"/>
          <ellipse cx="198" cy="236" rx="8" ry="6" fill="#e23b3b"/>
          <!-- door line / handle -->
          <path d="M430 210 L430 312" stroke="#9aabc4" stroke-width="2" fill="none"/>
          <rect x="438" y="250" width="22" height="7" rx="3" fill="#8a9bb3" transform="rotate(-6 438 250)"/>
          <!-- wheels: near rear, near front, far front -->
          <ellipse cx="268" cy="318" rx="46" ry="46" fill="#1a1d24"/>
          <ellipse cx="268" cy="318" rx="44" ry="44" fill="none" stroke="#6f7c90" stroke-width="6"/>
          <ellipse cx="268" cy="318" rx="16" ry="16" fill="#c5ccd8"/>
          <ellipse cx="268" cy="318" rx="6" ry="6" fill="#6f7c90"/>
          <ellipse cx="520" cy="322" rx="46" ry="46" fill="#1a1d24"/>
          <ellipse cx="520" cy="322" rx="44" ry="44" fill="none" stroke="#6f7c90" stroke-width="6"/>
          <ellipse cx="520" cy="322" rx="16" ry="16" fill="#c5ccd8"/>
          <ellipse cx="520" cy="322" rx="6" ry="6" fill="#6f7c90"/>
          <!-- bumper -->
          <path d="M690 292 L718 292 L718 308 L688 318 Z" fill="#8a96aa"/>
        </svg>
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
