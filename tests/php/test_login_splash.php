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
expectSplash('splash uses an enter button', str_contains($splash, 'id="enter"') && str_contains($splash, '<button'), true);
expectSplash('no van leftover', !str_contains($splash, 'fleet van') && !str_contains($splash, 'id="van"'), true);
expectSplash('page curl waits for click', str_contains($splash, "classList.add('peel')") && str_contains($splash, '@keyframes peel'), true);
expectSplash('curl then continues', str_contains($splash, "animationName === 'peel'") && str_contains($splash, 'lokaSplashNext'), true);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
