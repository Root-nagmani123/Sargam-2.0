<?php
/**
 * omr.css -> omr-scoped.css: every rule applies only inside .omr-app, so the OMR pages keep
 * their look without restyling Sargam's header / sidebar. :root / html / body map to .omr-app.
 * The page-wide font rule is dropped (Sargam's font is used). @keyframes are copied as they are.
 * Usage: php scope_css.php <in.css> <out.css>
 */
[$self, $in, $outFile] = $argv + [null, null, null];
$css = file_get_contents($in);
$S = '.omr-app';

function scopeSelector(string $sel, string $S): string
{
    $sel = trim($sel);
    if ($sel === ':root' || $sel === 'html' || $sel === 'body') {
        return $S;
    }
    if ($sel === '*') {
        return "$S, $S *";
    }

    return "$S $sel";
}

/** Splits a selector list on top-level commas. */
function splitSelectors(string $list): array
{
    $out = [];
    $depth = 0;
    $cur = '';
    foreach (str_split($list) as $ch) {
        if ($ch === '(' || $ch === '[') {
            $depth++;
        } elseif ($ch === ')' || $ch === ']') {
            $depth--;
        }
        if ($ch === ',' && $depth === 0) {
            $out[] = $cur;
            $cur = '';
        } else {
            $cur .= $ch;
        }
    }
    $out[] = $cur;

    return $out;
}

function scopeRules(string $css, string $S): string
{
    $out = '';
    $i = 0;
    $n = strlen($css);
    while ($i < $n) {
        // comments copied as they are
        if (substr($css, $i, 2) === '/*') {
            $end = strpos($css, '*/', $i + 2);
            $out .= substr($css, $i, $end + 2 - $i);
            $i = $end + 2;
            continue;
        }
        $open = strpos($css, '{', $i);
        if ($open === false) {
            $out .= substr($css, $i);
            break;
        }
        $prelude = substr($css, $i, $open - $i);
        // find the matching close brace
        $depth = 1;
        $j = $open + 1;
        while ($j < $n && $depth > 0) {
            if ($css[$j] === '{') {
                $depth++;
            } elseif ($css[$j] === '}') {
                $depth--;
            }
            $j++;
        }
        $body = substr($css, $open + 1, $j - 1 - ($open + 1));
        $lead = substr($prelude, 0, strlen($prelude) - strlen(ltrim($prelude)));
        $p = trim($prelude);

        if (str_starts_with($p, '@keyframes')) {
            $out .= $lead.$p.'{'.$body.'}';
        } elseif (str_starts_with($p, '@media') || str_starts_with($p, '@supports')) {
            $out .= $lead.$p.'{'.scopeRules($body, $S).'}';
        } elseif ($p === 'html,body' || $p === 'body,input,select,textarea,button') {
            // page margin / page-wide font: dropped inside Sargam
        } else {
            $sels = array_map(fn ($s) => scopeSelector($s, $S), splitSelectors($p));
            $out .= $lead.implode(',', $sels).'{'.$body.'}';
        }
        $i = $j;
    }

    return $out;
}

$head = "/* OMR module styles, scoped to .omr-app (generated from omr.css: php omr/tools/scope-css.php omr/public/css/omr.css omr/public/css/omr-scoped.css). */\n";
$fix = "\n/* Inside Sargam: Bootstrap's .btn hover/active colours would otherwise show through. */\n"
    ."$S .btn:hover,$S .btn:focus,$S .btn:active{color:#fff}\n"
    ."$S .btn.ghost:hover,$S .btn.ghost:focus,$S .btn.ghost:active{color:var(--ink)}\n"
    ."$S .btn.danger:hover,$S .btn.danger:focus,$S .btn.danger:active{color:var(--bad)}\n";
file_put_contents($outFile, $head.scopeRules($css, $S).$fix);
echo "written ", $outFile, "\n";
