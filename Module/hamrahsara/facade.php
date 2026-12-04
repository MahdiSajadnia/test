<?php
/** نمای معماری ساختمان همراه‌سرا (SVG سمت سرور) — پورت مستقیم از پروژه‌ی hamrahsara */
if (!function_exists("hs_fa")) { function hs_fa($s) { return strtr((string)$s, ["0"=>"۰","1"=>"۱","2"=>"۲","3"=>"۳","4"=>"۴","5"=>"۵","6"=>"۶","7"=>"۷","8"=>"۸","9"=>"۹"]); } }

// نمای معماری ساختمان همراه‌سرا (SVG ساخته‌شده در سرور)؛ $floors = [شماره طبقه => [اتاق‌ها]] از بالا به پایین
// نمای سنگی شبانه: پیلاستر، کتیبه و سایه‌ی طبقات، شیشه‌ی بازتابی، پرده و نور گرم اتاق‌های پر، بالکن شیشه‌ای، لابی و سایبان، خیابان و درخت
function hs_facade($sid, $name, $floors, $occN, $total) {
    $n = 1; foreach ($floors as $us) $n = max($n, count($us));
    $F = max(1, count($floors)); $uw = 94; $uh = 72; $pil = 16; $P = 108; $mx = 58; $L = 88; $by = 112;
    $bw = $n * $uw + ($n + 1) * $pil; $W = $bw + 2 * $mx; $x0 = $mx; $x1 = $mx + $bw;
    $wh = $F * $P + $L; $ly = $by + $F * $P; $gy = $ly + $L; $H = $gy + 78; $cx = (int)round($W / 2); $u = 's' . (int)$sid;
    // ابزارهای کوچک ساخت SVG
    $R  = fn($v) => rtrim(rtrim(number_format((float)$v, 1, '.', ''), '0'), '.');
    $U  = fn($i) => 'url(#' . $i . $u . ')';
    $ex = fn($e) => $e === '' ? '' : ' ' . $e;
    $rc = fn($x, $y, $w, $h, $f, $e = '') => '<rect x="' . $R($x) . '" y="' . $R($y) . '" width="' . $R($w) . '" height="' . $R($h) . '" fill="' . $f . '"' . $ex($e) . '/>';
    $ci = fn($x, $y, $r, $f, $e = '') => '<circle cx="' . $R($x) . '" cy="' . $R($y) . '" r="' . $R($r) . '" fill="' . $f . '"' . $ex($e) . '/>';
    $el = fn($x, $y, $rx, $ry, $f, $e = '') => '<ellipse cx="' . $R($x) . '" cy="' . $R($y) . '" rx="' . $R($rx) . '" ry="' . $R($ry) . '" fill="' . $f . '"' . $ex($e) . '/>';
    $pp = fn($a) => implode(' ', array_map(fn($p) => $R($p[0]) . ',' . $R($p[1]), $a));
    $pg = fn($a, $f, $e = '') => '<polygon points="' . $pp($a) . '" fill="' . $f . '"' . $ex($e) . '/>';
    $t  = fn($x, $y, $s, $w, $f, $txt, $e = '') => '<text x="' . $R($x) . '" y="' . $R($y) . '" text-anchor="middle" font-size="' . $s . '" font-weight="' . $w . '" fill="' . $f . '"' . $ex($e) . '>' . e($txt) . '</text>';
    $st = fn($a) => implode('', array_map(fn($s) => '<stop offset="' . $s[0] . '" stop-color="' . $s[1] . '" stop-opacity="' . ($s[2] ?? 1) . '"' . (isset($s[3]) ? ' style="' . $s[3] . '"' : '') . '/>', $a));
    $lg = fn($i, $x2, $y2, $a) => '<linearGradient id="' . $i . $u . '" x1="0" y1="0" x2="' . $x2 . '" y2="' . $y2 . '">' . $st($a) . '</linearGradient>';
    $rg = fn($i, $a) => '<radialGradient id="' . $i . $u . '">' . $st($a) . '</radialGradient>';
    $bl = 'filter="url(#bl' . $u . ')"'; $bs = 'filter="url(#bs' . $u . ')"'; $np = 'pointer-events="none"';

    $o = '<svg class="fac" viewBox="0 0 ' . $W . ' ' . $H . '" role="group" aria-label="' . e($name) . '"><defs>'
       . $lg('sky', 0, 1, [[0, '#07131d', 1, 'stop-color:var(--f-s0)'], [0.55, '#16394d', 1, 'stop-color:var(--f-s1)'], [0.88, '#3c6a73', 1, 'stop-color:var(--f-s2)'], [1, '#c9955c', 1, 'stop-color:var(--f-s3)']])
       . $lg('pl', 1, 0, [[0, '#efe9dc'], [0.55, '#d6cfbf'], [1, '#a79f8d']])
       . $lg('psh', 1, 0, [[0, '#000', 0.28], [1, '#000', 0]])
       . $lg('nt', 0, 1, [[0, '#02070b', 0.55, 'stop-opacity:var(--f-nt0)'], [0.6, '#02070b', 0.18, 'stop-opacity:var(--f-nt1)'], [1, '#ffcf8a', 0.16, 'stop-opacity:var(--f-nt2)']])
       . $lg('off', 1, 1, [[0, '#274a58', 1, 'stop-color:var(--f-g0)'], [0.5, '#10303b', 1, 'stop-color:var(--f-g1)'], [1, '#08181f', 1, 'stop-color:var(--f-g2)']])
       . $lg('on', 0, 1, [[0, '#ffe6b0'], [0.6, '#ffc66e'], [1, '#f0a244']])
       . $lg('cur', 1, 0, [[0, '#b9a27a'], [0.5, '#e6d5b2'], [1, '#b39b72']])
       . $lg('ins', 0, 1, [[0, '#000', 0.5], [1, '#000', 0]])
       . $lg('gls', 0, 1, [[0, '#b8dff0', 0.25], [1, '#b8dff0', 0.04]])
       . $lg('can', 0, 1, [[0, '#aeb8b8'], [1, '#6d7878']])
       . $lg('cone', 0, 1, [[0, '#ffd694', 0.55], [1, '#ffd694', 0]])
       . $lg('gnd', 0, 1, [[0, '#2b3033', 1, 'stop-color:var(--f-r0)'], [1, '#14181a', 1, 'stop-color:var(--f-r1)']])
       . $lg('wlk', 0, 1, [[0, '#6d7275', 1, 'stop-color:var(--f-w0)'], [1, '#4a4f52', 1, 'stop-color:var(--f-w1)']])
       . $lg('fol', 1, 1, [[0, '#4aa573'], [1, '#1b5a3e']])
       . $lg('trk', 1, 0, [[0, '#5b4636'], [1, '#2e231b']])
       . $rg('lamp', [[0, '#ffe2a8', 0.9], [0.4, '#ffcf86', 0.35], [1, '#ffcf86', 0]])
       . $rg('vg', [[0.6, '#000', 0], [1, '#000', 0.45, 'stop-opacity:var(--f-vg)']])
       . $rg('moon', [[0, '#fff8dc'], [1, '#f1e6b8']])
       . '<filter id="bl' . $u . '" x="-40%" y="-40%" width="180%" height="180%"><feGaussianBlur stdDeviation="8"/></filter>'
       . '<filter id="bs' . $u . '" x="-30%" y="-30%" width="160%" height="160%"><feGaussianBlur stdDeviation="2.2"/></filter>'
       . '<filter id="gr' . $u . '" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".85" numOctaves="2" seed="4"/><feColorMatrix values="0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 .13 0"/></filter>'
       . '<pattern id="stn' . $u . '" width="60" height="28" patternUnits="userSpaceOnUse"><path d="M0 14H60M0 28H60M20 0V14M50 14V28" stroke="#5a5242" stroke-opacity=".2" stroke-width=".8" fill="none"/></pattern>'
       . '<pattern id="pav' . $u . '" width="34" height="13" patternUnits="userSpaceOnUse"><path d="M0 .5H34M17 .5V13" stroke="#000" stroke-opacity=".22" stroke-width="1" fill="none"/></pattern></defs>'
       . $rc(0, 0, $W, $H, $U('sky'));

    // آسمان: ستاره، ماه، ابر و کوه‌های دوردست
    $o .= '<g style="opacity:var(--f-star)">';
    for ($i = 0; $i < 26; $i++) $o .= $ci(($i * 131 + 17) % $W, ($i * 47 + 9) % ($by - 40) + 6, $i % 3 ? 0.7 : 1.3, '#fff', 'opacity="' . round(0.35 + ($i % 4) * 0.12, 2) . '"');
    $o .= '</g>';
    $o .= $ci($W - 34, 38, 22, '#f4ecc8', 'style="opacity:var(--f-orbh)" ' . $bl) . $ci($W - 34, 38, 12, $U('moon'));
    foreach ([[0.22, 56, 60], [0.7, 84, 80], [0.45, 30, 46]] as $c) $o .= $el($W * $c[0], $c[1], $c[2], 8, '#9fbac4', 'style="fill:var(--f-cld);opacity:var(--f-cldo)" ' . $bs);
    $d = ''; foreach ([[0, -8], [0.12, -70], [0.25, -34], [0.4, -92], [0.55, -40], [0.72, -84], [0.88, -36], [1, -62]] as $k => $m) $d .= ($k ? 'L' : 'M') . $R($W * $m[0]) . ' ' . ($gy + $m[1]);
    $o .= '<path d="' . $d . 'V' . $gy . 'H0Z" fill="#0b2029" opacity=".75" style="fill:var(--f-mtn);opacity:var(--f-mtno)"/>';

    // پشت‌بام: موتورخانه، منبع آب، دکل و تابلوی نورانی
    $pw = $bw > 300 ? min($bw - 130, 330) : $bw - 24; $sx = round(($W - $pw) / 2);
    $fs = max(9, min(14, (int)floor(($pw - 24) / max(1, mb_strlen($name)) / 0.62)));
    if ($bw > 300) {
        $o .= $rc($x0 + 6, $by - 52, 46, 30, '#c9c2b2') . $rc($x0 + 6, $by - 52, 46, 4, '#e6e0d2') . $rc($x0 + 22, $by - 42, 14, 20, '#3a4448')
            . $rc($x1 - 48, $by - 46, 34, 24, '#7e8b8c') . $el($x1 - 31, $by - 46, 17, 4, '#a9b6b6')
            . $rc($x1 - 58, $by - 90, 1.6, 68, '#6c7a7c') . $ci($x1 - 57.2, $by - 91, 2.4, '#ff5a4d') . $ci($x1 - 57.2, $by - 91, 7, '#ff5a4d', 'opacity=".3" ' . $bs);
    }
    $o .= $rc($sx + 16, $by - 34, 4, 12, '#5d6a6c') . $rc($sx + $pw - 20, $by - 34, 4, 12, '#5d6a6c')
        . '<rect x="' . $R($sx) . '" y="' . ($by - 60) . '" width="' . $R($pw) . '" height="32" rx="5" fill="#0c171c" stroke="#8d7a45" stroke-width="1"/>'
        . '<rect x="' . $R($sx + 3) . '" y="' . ($by - 57) . '" width="' . $R($pw - 6) . '" height="26" rx="3" fill="none" stroke="#e9c46a" stroke-opacity=".35" stroke-width=".7"/>'
        . $t($cx, $by - 38, $fs, 700, '#e9c46a', $name, $bs . ' opacity=".8"') . $t($cx, $by - 38, $fs, 700, '#ffe29a', $name);

    // جان‌پناه و بدنه‌ی سنگی
    $o .= $rc($x0 - 8, $by - 26, $bw + 16, 6, '#e4ddcd') . $rc($x0 - 4, $by - 20, $bw + 8, 20, '#cbc3b1') . $rc($x0 - 4, $by - 20, $bw + 8, 20, $U('stn')) . $rc($x0 - 4, $by, $bw + 8, 9, '#000', 'opacity=".28"')
        . $rc($x0, $by, $bw, $wh, '#cfc7b6') . $rc($x0, $by, $bw, $wh, $U('stn')) . $rc($x0, $by, $bw, $wh, '#000', 'filter="url(#gr' . $u . ')" opacity=".9" ' . $np);
    for ($k = 0; $k <= $n; $k++) {
        $px = $x0 + $k * ($uw + $pil);
        $o .= $rc($px + $pil, $by, 7, $F * $P, $U('psh')) . $rc($px, $by, $pil, $F * $P, $U('pl'));
    }
    // کتیبه‌ی هر طبقه و برچسب‌های کناری
    $i = 0;
    foreach ($floors as $fn => $units) {
        $y0 = $by + $i * $P; $fo = 0; foreach ($units as $r) $fo += !empty($r['stay_id']) ? 1 : 0;
        $o .= $rc($x0 - 5, $y0 + $P - 14, $bw + 10, 14, '#d9d2c2') . $rc($x0 - 5, $y0 + $P - 14, $bw + 10, 2, '#fff', 'opacity=".5"') . $rc($x0 - 5, $y0 + $P, $bw + 10, 7, '#000', 'opacity=".3"')
            . $t($x1 + $mx / 2 + 2, $y0 + 50, 11, 500, '#8fb3ab', 'طبقه', 'style="fill:var(--f-t1)"') . $t($x1 + $mx / 2 + 2, $y0 + 74, 22, 800, '#e6eeec', hs_fa($fn), 'style="fill:var(--f-t2)"')
            . $t($x0 - $mx / 2, $y0 + 58, 12, 600, '#9fc2c7', hs_fa($fo) . '/' . hs_fa(count($units)), 'style="fill:var(--f-t3)"');
        $i++;
    }
    $o .= $rc($x0, $by, $bw, $wh, $U('nt'), $np);

    // پنجره‌ها (هر اتاق یک سوئیت با بالکن شیشه‌ای)
    $i = 0;
    foreach ($floors as $fn => $units) {
        $y0 = $by + $i * $P;
        foreach (array_values($units) as $j => $r) {
            $on = !empty($r['stay_id']); $x = $x1 - $pil - ($j + 1) * $uw - $j * $pil; $y = $y0 + 14; $mid = $x + $uw / 2;
            $g = $on ? trim((string)$r['guest_name']) : ''; if (mb_strlen($g) > 13) $g = mb_substr($g, 0, 12) . '…';
            $lab = hs_fa(hs_room_label($r)); if (mb_strlen($lab) > 14) $lab = mb_substr($lab, 0, 13) . '…';
            $lw2 = max(30, min(88, mb_strlen($lab) * 6.4 + 12));
            $o .= '<g class="suite' . ($on ? ' occ' : '') . '" aria-label="' . e('واحد ' . $lab . ($on ? ' پر' : ' خالی')) . '">'
                . '<title>' . e('واحد ' . $lab . ($on ? ' — ' . $r['guest_name'] : '')) . '</title>';
            if ($on) $o .= $rc($x - 8, $y - 6, $uw + 16, $uh + 12, '#ffb64d', 'rx="8" style="opacity:var(--f-halo)" ' . $bl);
            $o .= $rc($x - 8, $y - 9, $uw + 16, 6, '#e2dccd') . $rc($x - 8, $y - 3, $uw + 16, 3, '#000', 'opacity=".3"')
                . $rc($x - 3, $y - 3, $uw + 6, $uh + 6, '#262d30', 'class="frm" rx="1.5"')
                . $rc($x, $y, $uw, $uh, $U($on ? 'on' : 'off'), 'class="glass"');
            if ($on) {
                $o .= $el($mid, $y + 8, 26, 9, '#fff6d6', 'opacity=".7" ' . $bs)
                    . $rc($mid - 22, $y + $uh - 24, 44, 16, '#5a3b22', 'rx="5" opacity=".5"') . $rc($mid - 22, $y + $uh - 30, 44, 8, '#7a5233', 'rx="4" opacity=".45"');
                foreach ([$x, $x + $uw - 24] as $cxw) {
                    $o .= $rc($cxw, $y, 24, $uh, $U('cur'), 'opacity=".92"');
                    for ($q = 0; $q < 4; $q++) $o .= $rc($cxw + $q * 6 + 2, $y, 1.2, $uh, '#6e5a3a', 'opacity=".35"');
                }
            } else {
                $o .= $pg([[$x + $uw * 0.15, $y + $uh], [$x + $uw * 0.45, $y], [$x + $uw * 0.62, $y], [$x + $uw * 0.32, $y + $uh]], '#cfeaf5', 'opacity=".1"')
                    . $pg([[$x + $uw * 0.7, $y + $uh], [$x + $uw * 0.88, $y], [$x + $uw * 0.96, $y], [$x + $uw * 0.78, $y + $uh]], '#cfeaf5', 'opacity=".06"')
                    . $rc($x, $y, 20, $uh, '#c9d4d6', 'opacity=".1"') . $rc($x, $y + $uh * 0.5, $uw, $uh * 0.5, '#000', 'opacity=".12"');
            }
            $o .= $rc($x, $y, $uw, $uh, $U('gls')) . $rc($x, $y, $uw, 12, $U('ins')) . $rc($x, $y, 6, $uh, '#000', 'opacity=".16"')
                . $rc($mid - 1.3, $y, 2.6, $uh, '#262d30') . $rc($x, $y + $uh * 0.3, $uw, 2, '#262d30') . $rc($mid - 1.3, $y, 0.7, $uh, '#fff', 'opacity=".25"') . $rc($mid + 6, $y + $uh * 0.52, 1.6, 10, '#aab4b6', 'rx=".8"');
            $ry = $y + $uh - 30;
            $o .= $rc($x - 5, $ry, $uw + 10, 30, $U('gls'), 'stroke="#dfe9ea" stroke-opacity=".35" stroke-width=".6"') . $rc($x - 6, $ry - 1.5, $uw + 12, 2, '#aab4b6', 'rx="1"')
                . $rc($x - 6, $ry, 2, 30, '#8a9698') . $rc($x + $uw + 4, $ry, 2, 30, '#8a9698')
                . ($on && $g !== '' ? $rc($mid - 41, $ry + 8, 82, 16, '#101b20', 'rx="4" opacity=".82" stroke="#e9c46a" stroke-opacity=".5" stroke-width=".6"') . $t($mid, $ry + 19.5, 10, 700, '#ffe29a', $g) : '')
                . $rc($x - 8, $y + $uh, $uw + 16, 7, '#b9b2a2') . $rc($x - 8, $y + $uh, $uw + 16, 1.5, '#fff', 'opacity=".5"') . $rc($x - 8, $y + $uh + 7, $uw + 16, 5, '#000', 'opacity=".22"')
                . $rc($mid - $lw2 / 2, $y0 + $P - 12, $lw2, 11, '#101b20', 'rx="2.5" stroke="#8d7a45" stroke-width=".5"')
                . $t($mid, $y0 + $P - 3.6, 9.5, 800, $on ? '#ffe29a' : '#9fb7bb', $lab) . '</g>';
        }
        $i++;
    }

    // طبقه‌ی همکف: لابی شیشه‌ای، سایبان، پله و ویترین‌ها
    $cw = min(220, $bw - 40); $cl = $cx - $cw / 2; $dw = 46;
    $o .= $rc($x0, $ly, $bw, $L, '#c4bcaa') . $rc($x0, $ly, $bw, $L, $U('stn')) . $rc($x0, $ly, $bw, $L, $U('nt'), $np);
    // همکف سوئیت ندارد: فقط لابی؛ دو طرف سنگ ساده با چراغ دیواری
    foreach ([($x0 + $cl) / 2, ($x1 + $cl + $cw) / 2] as $lw) {
        if ($cl - $x0 > 40)
            $o .= $el($lw, $ly + 48, 16, 22, '#ffc66e', 'style="opacity:calc(.35*var(--f-lit))" ' . $bl) . $rc($lw - 3, $ly + 40, 6, 16, '#fff0c4') . $rc($lw - 5, $ly + 37, 10, 3, '#2a3235')
                . $pg([[$lw - 3, $ly + 56], [$lw + 3, $ly + 56], [$lw + 18, $ly + $L - 9], [$lw - 18, $ly + $L - 9]], $U('cone'), 'style="opacity:calc(.5*var(--f-lit))" ' . $np);
    }
    $o .= $rc($cl - 4, $ly + 22, $cw + 8, $L - 22, '#262d30') . $rc($cl, $ly + 26, $cw, $L - 26, $U('on'))
        . $rc($cl + 8, $ly + $L - 24, $cw * 0.34, 10, '#5a3b22', 'rx="2" opacity=".6"') . $rc($cl + 8, $ly + $L - 14, $cw * 0.34, 14, '#3a2514', 'opacity=".55"');
    for ($q = 0; $q < 5; $q++) $o .= $ci($cl + 14 + $q * ($cw - 28) / 4, $ly + 31, 2.2, '#fffbe6');
    for ($q = 1; $q < 6; $q++) $o .= $rc($cl + $q * $cw / 6 - 0.9, $ly + 26, 1.8, $L - 26, '#262d30');
    $o .= $rc($cx - $dw / 2, $ly + 34, $dw, $L - 34, '#1c2427') . $rc($cx - $dw / 2 + 3, $ly + 37, $dw / 2 - 4.5, $L - 37, $U('on'), 'opacity=".92"') . $rc($cx + 1.5, $ly + 37, $dw / 2 - 4.5, $L - 37, $U('on'), 'opacity=".92"')
        . $rc($cx - 4, $ly + $L * 0.62, 1.6, 12, '#cdd6d6') . $rc($cx + 2.4, $ly + $L * 0.62, 1.6, 12, '#cdd6d6')
        . $pg([[$cx - 52, $ly + 13], [$cx + 52, $ly + 13], [$cx + 96, $ly + $L], [$cx - 96, $ly + $L]], $U('cone'), 'style="opacity:var(--f-lit)" ' . $np)
        . $rc($cl - 20, $ly + 4, $cw + 40, 10, $U('can'), 'rx="2"') . $rc($cl - 20, $ly + 4, $cw + 40, 1.6, '#fff', 'opacity=".5"') . $rc($cl - 20, $ly + 14, $cw + 40, 6, '#000', 'opacity=".3"');
    foreach ([-0.4, -0.2, 0, 0.2, 0.4] as $dd) $o .= $ci($cx + $dd * $cw, $ly + 13, 2, '#fff4cf');
    $o .= $t($cx, $ly + 11.6, 7.6, 700, '#1f2a2d', 'همکف · لابی و پذیرش (بدون سوئیت)')
        . $rc($x0, $ly + $L - 9, $bw, 9, '#39403f') . $rc($x0, $ly + $L - 9, $bw, 1.4, '#fff', 'opacity=".25"');

    // پیاده‌رو، خیابان و پله‌ی ورودی
    $o .= $rc(0, $gy, $W, $H - $gy, $U('gnd')) . $rc(0, $gy, $W, 26, $U('wlk')) . $rc(0, $gy, $W, 26, $U('pav')) . $rc(0, $gy + 26, $W, 3, '#8a9091') . $rc(0, $gy + 29, $W, 2, '#000', 'opacity=".4"') . $rc(0, $gy + 50, $W, 2, '#000', 'opacity=".25"');
    for ($q = 10; $q < $W; $q += 52) $o .= $rc($q, $gy + 54, 22, 2.4, '#d8d2b8', 'rx="1" opacity=".55"');
    for ($s = 0; $s < 3; $s++) $o .= $rc($cx - 46 - $s * 5, $gy - $s * 2.6, 92 + $s * 10, 2.6, '#b9b3a4', 'opacity="' . (0.9 - $s * 0.1) . '"');
    $o .= $el($cx, $gy + 10, min(130, $bw / 2), 9, '#ffd694', 'style="opacity:calc(.22*var(--f-lit))" ' . $bs . ' ' . $np);

    // بوته‌های جلوی ساختمان
    $sh = [];
    for ($q = 0; $q < (int)(($cl - $x0) / 46); $q++) $sh[] = $x0 + 10 + $q * 46;
    for ($q = 0; $q < (int)(($x1 - $cl - $cw - 24) / 46); $q++) $sh[] = $cl + $cw + 20 + $q * 46;
    foreach ($sh as $bx) $o .= $el($bx, $gy + 1, 22, 11, $U('fol')) . $el($bx - 6, $gy - 3, 11, 6, '#58b783', 'opacity=".55"');

    // درخت و چراغ خیابان در دو طرف
    foreach ([[$x0 - 34, $x0 - 8], [$x1 + 34, $x1 + 8]] as $sd) {
        $tx = $sd[0]; $lx = $sd[1];
        $o .= $rc($tx - 2.5, $gy - 34, 5, 40, $U('trk')) . $el($tx, $gy + 7, 14, 3.4, '#000', 'opacity=".35"');
        foreach ([[0, -66, 24, '#1d6445'], [-13, -48, 17, '#23764f'], [13, -50, 17, '#23764f'], [0, -86, 16, '#2d8a5e'], [-6, -72, 12, '#46a877']] as $cc) $o .= $ci($tx + $cc[0], $gy + $cc[1], $cc[2], $cc[3]);
        $o .= $ci($lx, $gy - 92, 40, $U('lamp'), 'style="opacity:var(--f-lit)" ' . $np) . $rc($lx - 1.5, $gy - 96, 3, 98, '#2a3235') . $rc($lx - 9, $gy - 98, 18, 4, '#2a3235', 'rx="2"') . $rc($lx - 7, $gy - 95, 14, 3, '#fff0c4', 'rx="1.5"')
            . $el($lx, $gy + 16, 34, 6, '#ffd694', 'style="opacity:calc(.28*var(--f-lit))" ' . $np);
    }
    $o .= $t(66, 28, 12, 600, '#cfe6e1', hs_fa($occN) . ' از ' . hs_fa($total) . ' پر', 'style="fill:var(--f-t4)"') . $rc(0, 0, $W, $H, $U('vg'), $np) . '</svg>';
    return $o;
}