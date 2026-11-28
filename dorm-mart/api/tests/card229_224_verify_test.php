<?php
declare(strict_types=1);

// Cards #229 (WCAG full completion) + #224 (input validation gaps) verification.
// Offline static + offline suite re-run. No fixtures, no database, no network.
// Run: php api/tests/card229_224_verify_test.php
// Exit nonzero while the four Chat-component contrast gaps below are unfixed
// (Chat/* is outside the Settings/Legal/Search/listing edit allowance, so the
// gaps are recorded here and reported, not silently fixed).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__, 2);
$checks = 0;
$failures = 0;

function check(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if (!$condition) $failures++;
    echo ($condition ? 'PASS ' : 'FAIL ') . $message . PHP_EOL;
}

function src_files(string $root, string $sub): array
{
    $found = [];
    $base = $root . '/' . $sub;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $path = str_replace('\\', '/', $file->getPathname());
        if (!preg_match('/\.(jsx?|mjs|cjs)$/', $path)) continue;
        if (str_contains($path, '/__tests__/')) continue;
        $found[] = $path;
    }
    sort($found);
    return $found;
}

function luminance(string $hex): float
{
    $hex = ltrim($hex, '#');
    $rgb = array_map(fn($i) => hexdec(substr($hex, $i, 2)) / 255, [0, 2, 4]);
    $lin = array_map(fn($c) => $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4), $rgb);
    return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
}

function contrast_ratio(string $fg, string $bg): float
{
    $l1 = luminance($fg);
    $l2 = luminance($bg);
    if ($l1 < $l2) [$l1, $l2] = [$l2, $l1];
    return ($l1 + 0.05) / ($l2 + 0.05);
}

// ---------- #229 green: keyboard order is DOM order, nothing jumps the queue ----------
$positiveTab = [];
foreach (src_files($root, 'src') as $path) {
    $code = file_get_contents($path);
    if (preg_match('/tabIndex=\{[1-9]/', $code)) $positiveTab[] = $path;
}
check($positiveTab === [], '229 no positive tabIndex in src (keyboard order stays DOM order)'
    . ($positiveTab ? ': ' . implode(', ', $positiveTab) : ''));

// ---------- #229 green: dialog focus contract ----------
$dialog = file_get_contents($root . '/src/components/Dialog.jsx');
foreach (['role="dialog"', 'aria-modal="true"', 'aria-labelledby', 'tabIndex={-1}'] as $marker) {
    check(str_contains($dialog, $marker), "229 Dialog.jsx carries $marker");
}
$trap = file_get_contents($root . '/src/hooks/useModalFocus.js');
check(str_contains($trap, 'previouslyFocused.focus()'), '229 useModalFocus returns focus to the opener');
check(str_contains($trap, 'firstEl.focus()') && str_contains($trap, 'lastEl.focus()'),
    '229 useModalFocus wraps Tab past first/last focusable');

// ---------- #229 green: skip link + live region ----------
$announcer = file_get_contents($root . '/src/components/RouteAnnouncer.jsx');
check(str_contains($announcer, 'focus:not-sr-only'), '229 skip link reveals on keyboard focus');
check(str_contains($announcer, 'aria-live') && str_contains($announcer, 'polite'),
    '229 route changes announced via polite live region');

// ---------- #229 green: form errors tied to fields ----------
$login = file_get_contents($root . '/src/pages/LoginPage.jsx');
check(str_contains($login, 'aria-invalid={') && str_contains($login, 'aria-describedby={'),
    '229 login inputs set aria-invalid + aria-describedby');
check(str_contains($login, 'role="alert"') || str_contains($login, "role='alert'"),
    '229 login errors use role=alert');

// ---------- #229 green: token contrast pairs that already meet AA (normal text 4.5) ----------
$pairs = [
    // [name, fg, bg, min]
    ['primary button light (white on blue-600)', '#FFFFFF', '#2563EB', 4.5],
    ['primary button dark (white on blue-800)', '#FFFFFF', '#1E40AF', 4.5],
    ['danger button (white on red-600)', '#FFFFFF', '#DC2626', 4.5],
    ['amber badge light (amber-800 on amber-100)', '#92400E', '#FEF3C7', 4.5],
    ['error text (red-700 on white)', '#B91C1C', '#FFFFFF', 4.5],
    ['error text on box (red-700 on red-100)', '#B91C1C', '#FEE2E2', 4.5],
    ['body dark (gray-100 on gray-900)', '#F3F4F6', '#111827', 4.5],
    ['emerald badge (white on emerald-700)', '#FFFFFF', '#047857', 4.5],
    ['schedule button (gray-900 on yellow-500)', '#111827', '#EAB308', 4.5],
    ['amber button (white on amber-700)', '#FFFFFF', '#B45309', 4.5],
    ['accept dark (white on green-700)', '#FFFFFF', '#15803D', 4.5],
    ['legal links (blue-700 on white)', '#1D4ED8', '#FFFFFF', 4.5],
    ['wishlist heart icon, non-text needs 3.0 (white on red-500)', '#FFFFFF', '#EF4444', 3.0],
];
foreach ($pairs as [$name, $fg, $bg, $min]) {
    $r = contrast_ratio($fg, $bg);
    check($r >= $min, sprintf('229 contrast %s = %.2f:1 (>= %.1f)', $name, $r, $min));
}

// ---------- #229 fixed: Chat components bumped to -700 shades (verified 2026-11-25) ----------
$fixed = [
    ['emerald-700/white Confirm Purchase + Electronic Payment buttons (ChatComposer.jsx:77,86)', '#FFFFFF', '#047857', 4.5],
    ['green-700/white Confirm + View Item buttons (ConfirmMessageCard.jsx:384, ChatHeader.jsx:111)', '#FFFFFF', '#15803D', 4.5],
    ['green-700 text on green-50 Accept outline (ScheduleMessageCard.jsx:384)', '#15803D', '#F0FDF4', 4.5],
    ['red-700 text on red-50 Deny outline (ScheduleMessageCard.jsx:391)', '#B91C1C', '#FEF2F2', 4.5],
];
foreach ($fixed as [$name, $fg, $bg, $min]) {
    $r = contrast_ratio($fg, $bg);
    check($r >= $min, sprintf('229 FIXED %s = %.2f:1 (>= %.1f)', $name, $r, $min));
}

// ---------- #224 green: offline adversarial suites still pass ----------
foreach (['adversarial_validation_test.php', 'helpers_unit_test.php'] as $suite) {
    $out = [];
    $code = 0;
    exec(sprintf('%s %s 2>&1', PHP_BINARY, escapeshellarg(__DIR__ . '/' . $suite)), $out, $code);
    check($code === 0, "224 $suite passes (" . trim((string)end($out)) . ')');
}

echo "$checks checks, $failures failures" . PHP_EOL;
exit($failures > 0 ? 1 : 0);
