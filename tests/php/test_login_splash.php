<?php
$failed = 0;
function expectSplash($label, $got, $want): void
{
    global $failed;
    if ($got !== $want) {
        fwrite(STDERR, "FAIL {$label}: got " . var_export($got, true) . " want " . var_export($want, true) . "\n");
        $failed++;
        return;
    }
    echo "ok {$label}\n";
}

$login = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/auth/login.php');
$splash = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/auth/splash.php');

expectSplash('login shows splash before sso', str_contains($login, 'splash.php') && str_contains($login, 'skip_splash'), true);
expectSplash('splash has a vehicle not a continue button', str_contains($splash, 'id="van"') && !str_contains(strtolower($splash), '<button'), true);
expectSplash('vehicle drives in with transform', str_contains($splash, 'rollIn') && str_contains($splash, 'translateX(-110%)'), true);
expectSplash('splash auto-continues after animation', str_contains($splash, 'animationend') && str_contains($splash, 'lokaSplashNext'), true);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
