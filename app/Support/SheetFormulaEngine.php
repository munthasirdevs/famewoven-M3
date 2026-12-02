<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Throwable;

final class SheetFormulaEngine
{
    public const SUPPORTED_FUNCTIONS = ['SUM', 'AVERAGE', 'MIN', 'MAX', 'COUNT', 'COUNTA', 'IF', 'SUMIF', 'COUNTIF'];

    private const MAX_DEPTH = 32;

    /**
     * Recalculate all cells on a tab given raw cell map keyed by "row:col".
     *
     * @param  array<string, array{raw_value: ?string, value_type: string}>  $cells
     * @return array<string, array{computed_value: ?string, error_code: ?string}>
     */
    public static function evaluateTab(array $cells): array
    {
        $memo = [];
        $out = [];

        foreach ($cells as $coord => $cell) {
            if (($cell['value_type'] ?? 'empty') !== 'formula') {
                $out[$coord] = [
                    'computed_value' => $cell['raw_value'],
                    'error_code' => null,
                ];
                continue;
            }

            $visiting = [];
            [$val, $err] = self::evalCoord($coord, $cells, $memo, $visiting, 0);
            $out[$coord] = [
                'computed_value' => $err !== null ? $err : (string) $val,
                'error_code' => $err,
            ];
        }

        return $out;
    }

    public static function colToIndex(string $letters): int
    {
        $letters = strtoupper(str_replace('$', '', $letters));
        $num = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $num = $num * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(1, $num);
    }

    public static function indexToCol(int $index): string
    {
        $col = '';
        $n = max(1, $index);
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $col = chr(65 + $rem).$col;
            $n = intdiv($n - 1, 26);
        }

        return $col;
    }

    public static function parseRef(string $ref): ?string
    {
        if (preg_match('/^\$?([A-Za-z]{1,3})\$?(\d{1,5})$/', trim($ref), $m) !== 1) {
            return null;
        }
        $row = (int) $m[2];
        $col = self::colToIndex($m[1]);

        return $row >= 1 ? "{$row}:{$col}" : null;
    }

    public static function sanitizeCsvExportValue(?string $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        // Prefix formula triggers & whitespace-prefixed formula triggers so repeated save/reopen stays text
        if (preg_match('/^[\t\r\n ]*[=+\-@]/', $str) === 1) {
            return "'".$str;
        }

        return $str;
    }

    private static function evalCoord(string $coord, array $cells, array &$memo, array &$visiting, int $depth): array
    {
        if (isset($memo[$coord])) {
            return $memo[$coord];
        }
        if ($depth > self::MAX_DEPTH) {
            return [null, '#VALUE!'];
        }
        if (isset($visiting[$coord])) {
            return [null, '#CYCLE!'];
        }

        $cell = $cells[$coord] ?? null;
        if ($cell === null || ($cell['value_type'] ?? 'empty') === 'empty') {
            return [null, null];
        }
        if ($cell['value_type'] !== 'formula') {
            return [$cell['raw_value'], null];
        }

        $visiting[$coord] = true;
        $raw = trim((string) ($cell['raw_value'] ?? ''));
        $expr = str_starts_with($raw, '=') ? substr($raw, 1) : $raw;

        try {
            $res = self::evaluateExpression(trim($expr), $cells, $memo, $visiting, $depth + 1);
        } catch (Throwable) {
            $res = [null, '#VALUE!'];
        }

        unset($visiting[$coord]);
        $memo[$coord] = $res;

        return $res;
    }

    private static function evaluateExpression(string $expr, array $cells, array &$memo, array &$visiting, int $depth): array
    {
        if ($expr === '') {
            return ['', null];
        }

        // Replace function calls iteratively from innermost-safe call
        if (preg_match('/^([A-Za-z]+)\((.*)\)$/s', $expr, $fnMatch) === 1 && self::balancedParens($fnMatch[2])) {
            return self::evalFunction(strtoupper($fnMatch[1]), $fnMatch[2], $cells, $memo, $visiting, $depth);
        }

        // Simple comparison support for IF conditions
        foreach (['>=', '<=', '<>', '!=', '=', '>', '<'] as $op) {
            $parts = self::splitTopLevel($expr, $op);
            if ($parts !== null) {
                [$lv, $le] = self::evaluateExpression($parts[0], $cells, $memo, $visiting, $depth + 1);
                if ($le !== null) {
                    return [null, $le];
                }
                [$rv, $re] = self::evaluateExpression($parts[1], $cells, $memo, $visiting, $depth + 1);
                if ($re !== null) {
                    return [null, $re];
                }

                $bool = self::compareValues($lv, $rv, $op);

                return [$bool ? '1' : '0', null];
            }
        }

        // Tokenize & resolve sub-expressions, cell references, and arithmetic
        return self::evalArithmetic($expr, $cells, $memo, $visiting, $depth);
    }

    private static function evalFunction(string $name, string $argStr, array $cells, array &$memo, array &$visiting, int $depth): array
    {
        if (! in_array($name, self::SUPPORTED_FUNCTIONS, true)) {
            return [null, '#NAME?'];
        }

        $args = self::splitArguments($argStr);

        if ($name === 'IF') {
            if (count($args) < 2 || count($args) > 3) {
                return [null, '#VALUE!'];
            }
            [$cond, $err] = self::evaluateExpression($args[0], $cells, $memo, $visiting, $depth + 1);
            if ($err !== null) {
                return [null, $err];
            }
            $truthy = $cond !== null && $cond !== '' && $cond !== '0' && strtolower((string) $cond) !== 'false';
            $branch = $truthy ? $args[1] : ($args[2] ?? '""');

            return self::evaluateExpression($branch, $cells, $memo, $visiting, $depth + 1);
        }

        if ($name === 'COUNTIF' || $name === 'SUMIF') {
            if (count($args) < 2) {
                return [null, '#VALUE!'];
            }
            $rangeCoords = self::expandRange($args[0]);
            if ($rangeCoords === null) {
                return [null, '#REF!'];
            }
            [$critVal, $critErr] = self::evaluateExpression($args[1], $cells, $memo, $visiting, $depth + 1);
            if ($critErr !== null) {
                return [null, $critErr];
            }
            $sumRangeCoords = isset($args[2]) ? self::expandRange($args[2]) : $rangeCoords;
            if ($sumRangeCoords === null) {
                return [null, '#REF!'];
            }

            $count = 0;
            $sum = BigDecimal::zero();
            foreach ($rangeCoords as $idx => $coord) {
                [$v, $e] = self::evalCoord($coord, $cells, $memo, $visiting, $depth + 1);
                if ($e !== null) {
                    return [null, $e];
                }
                if (self::matchesCriterion($v, (string) ($critVal ?? ''))) {
                    $count++;
                    $targetCoord = $sumRangeCoords[$idx] ?? null;
                    if ($targetCoord !== null) {
                        [$sv, $se] = self::evalCoord($targetCoord, $cells, $memo, $visiting, $depth + 1);
                        if ($se !== null) {
                            return [null, $se];
                        }
                        if (is_numeric((string) $sv)) {
                            $sum = $sum->plus(BigDecimal::of((string) $sv));
                        }
                    }
                }
            }

            return [$name === 'COUNTIF' ? (string) $count : self::formatDecimal($sum), null];
        }

        // Aggregate functions: SUM, AVERAGE, MIN, MAX, COUNT, COUNTA
        $numericValues = [];
        $nonEmptyCount = 0;

        foreach ($args as $arg) {
            $coords = self::expandRange($arg);
            if ($coords !== null) {
                foreach ($coords as $coord) {
                    $cellType = $cells[$coord]['value_type'] ?? 'empty';
                    [$v, $e] = self::evalCoord($coord, $cells, $memo, $visiting, $depth + 1);
                    if ($e !== null) {
                        return [null, $e];
                    }
                    if ($v !== null && $v !== '') {
                        $nonEmptyCount++;
                        if ($cellType === 'number' || $cellType === 'formula' || is_numeric($v)) {
                            if (is_numeric((string) $v)) {
                                $numericValues[] = BigDecimal::of((string) $v);
                            }
                        }
                    }
                }
                continue;
            }

            [$v, $e] = self::evaluateExpression($arg, $cells, $memo, $visiting, $depth + 1);
            if ($e !== null) {
                return [null, $e];
            }
            if ($v !== null && $v !== '') {
                $nonEmptyCount++;
                if (is_numeric((string) $v)) {
                    $numericValues[] = BigDecimal::of((string) $v);
                }
            }
        }

        if ($name === 'COUNTA') {
            return [(string) $nonEmptyCount, null];
        }
        if ($name === 'COUNT') {
            return [(string) count($numericValues), null];
        }
        if ($name === 'SUM') {
            $acc = BigDecimal::zero();
            foreach ($numericValues as $n) {
                $acc = $acc->plus($n);
            }

            return [self::formatDecimal($acc), null];
        }
        if ($numericValues === []) {
            return [$name === 'AVERAGE' ? '#DIV/0!' : '0', $name === 'AVERAGE' ? '#DIV/0!' : null];
        }
        if ($name === 'AVERAGE') {
            $acc = BigDecimal::zero();
            foreach ($numericValues as $n) {
                $acc = $acc->plus($n);
            }
            $avg = $acc->dividedBy(count($numericValues), 8, RoundingMode::HalfUp);

            return [self::formatDecimal($avg), null];
        }
        if ($name === 'MIN') {
            $best = $numericValues[0];
            foreach ($numericValues as $n) {
                if ($n->isLessThan($best)) {
                    $best = $n;
                }
            }

            return [self::formatDecimal($best), null];
        }
        // MAX
        $best = $numericValues[0];
        foreach ($numericValues as $n) {
            if ($n->isGreaterThan($best)) {
                $best = $n;
            }
        }

        return [self::formatDecimal($best), null];
    }

    private static function evalArithmetic(string $expr, array $cells, array &$memo, array &$visiting, int $depth): array
    {
        $trimmed = trim($expr);
        // String literal
        if ((str_starts_with($trimmed, '"') && str_ends_with($trimmed, '"') && strlen($trimmed) >= 2)) {
            return [substr($trimmed, 1, -1), null];
        }
        // Single cell reference
        if (($coord = self::parseRef($trimmed)) !== null) {
            [$v, $e] = self::evalCoord($coord, $cells, $memo, $visiting, $depth + 1);
            if ($e !== null) {
                return [null, $e];
            }

            return [$v ?? '0', null];
        }
        if (is_numeric($trimmed)) {
            return [$trimmed, null];
        }

        // Evaluate nested function calls & parenthesized arithmetic with Shunting-Yard + RPN
        $resolved = $trimmed;
        try {
            for ($pass = 0; $pass < 25; $pass++) {
                $replaced = 0;
                $next = preg_replace_callback('/\b([A-Za-z]+)\(([^()]*)\)/', function (array $m) use ($cells, &$memo, &$visiting, $depth): string {
                    [$v, $e] = self::evalFunction(strtoupper($m[1]), $m[2], $cells, $memo, $visiting, $depth + 1);
                    if ($e !== null) {
                        throw new \RuntimeException($e);
                    }

                    return is_numeric((string) $v) ? (string) $v : '"'.str_replace('"', '', (string) $v).'"';
                }, $resolved, -1, $replaced);
                if ($next === null || $replaced === 0) {
                    break;
                }
                $resolved = $next;
            }
        } catch (\RuntimeException $err) {
            return [null, $err->getMessage()];
        }

        // If any top-level function call threw an error code
        $tokens = self::tokenizeArithmetic((string) $resolved);
        if ($tokens === null) {
            return [null, '#NAME?'];
        }

        // Convert cell references inside tokens to numeric values (0 if blank, error if text/error)
        foreach ($tokens as &$tok) {
            if ($tok['type'] === 'ref') {
                $c = self::parseRef($tok['val']);
                if ($c === null) {
                    return [null, '#REF!'];
                }
                [$v, $e] = self::evalCoord($c, $cells, $memo, $visiting, $depth + 1);
                if ($e !== null) {
                    return [null, $e];
                }
                if ($v === null || $v === '') {
                    $tok = ['type' => 'num', 'val' => '0'];
                } elseif (is_numeric((string) $v)) {
                    $tok = ['type' => 'num', 'val' => (string) $v];
                } else {
                    return [null, '#VALUE!'];
                }
            }
        }
        unset($tok);

        return self::evaluateRpn(self::toRpn($tokens));
    }

    private static function tokenizeArithmetic(string $expr): ?array
    {
        $tokens = [];
        $len = strlen($expr);
        $i = 0;

        while ($i < $len) {
            $ch = $expr[$i];
            if (ctype_space($ch)) {
                $i++;
                continue;
            }
            if (in_array($ch, ['+', '-', '*', '/', '(', ')'], true)) {
                // Unary minus support
                $prev = $tokens === [] ? null : $tokens[array_key_last($tokens)];
                if ($ch === '-' && ($prev === null || ($prev['type'] === 'op' && $prev['val'] !== ')'))) {
                    $tokens[] = ['type' => 'num', 'val' => '0'];
                }
                $tokens[] = ['type' => 'op', 'val' => $ch];
                $i++;
                continue;
            }
            if (preg_match('/\G\d+(?:\.\d+)?/', $expr, $m, 0, $i) === 1) {
                $tokens[] = ['type' => 'num', 'val' => $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            if (preg_match('/\G\$?[A-Za-z]{1,3}\$?\d{1,5}/', $expr, $m, 0, $i) === 1) {
                $tokens[] = ['type' => 'ref', 'val' => $m[0]];
                $i += strlen($m[0]);
                continue;
            }

            return null;
        }

        return $tokens;
    }

    private static function toRpn(array $tokens): array
    {
        $prec = ['+' => 1, '-' => 1, '*' => 2, '/' => 2];
        $output = [];
        $stack = [];

        foreach ($tokens as $tok) {
            if ($tok['type'] === 'num') {
                $output[] = $tok;
            } elseif ($tok['val'] === '(') {
                $stack[] = $tok;
            } elseif ($tok['val'] === ')') {
                while ($stack !== [] && $stack[array_key_last($stack)]['val'] !== '(') {
                    $output[] = array_pop($stack);
                }
                if ($stack === []) {
                    return [];
                }
                array_pop($stack);
            } else {
                while ($stack !== []
                    && isset($prec[$stack[array_key_last($stack)]['val']])
                    && $prec[$stack[array_key_last($stack)]['val']] >= $prec[$tok['val']]) {
                    $output[] = array_pop($stack);
                }
                $stack[] = $tok;
            }
        }

        while ($stack !== []) {
            $top = array_pop($stack);
            if ($top['val'] === '(') {
                return [];
            }
            $output[] = $top;
        }

        return $output;
    }

    private static function evaluateRpn(array $rpn): array
    {
        if ($rpn === []) {
            return [null, '#VALUE!'];
        }
        $stack = [];
        foreach ($rpn as $tok) {
            if ($tok['type'] === 'num') {
                $stack[] = BigDecimal::of($tok['val']);
                continue;
            }
            if (count($stack) < 2) {
                return [null, '#VALUE!'];
            }
            $b = array_pop($stack);
            $a = array_pop($stack);
            $res = match ($tok['val']) {
                '+' => $a->plus($b),
                '-' => $a->minus($b),
                '*' => $a->multipliedBy($b),
                '/' => $b->isZero() ? null : $a->dividedBy($b, 8, RoundingMode::HalfUp),
            };
            if ($res === null) {
                return [null, '#DIV/0!'];
            }
            $stack[] = $res;
        }

        return count($stack) === 1 ? [self::formatDecimal($stack[0]), null] : [null, '#VALUE!'];
    }

    private static function formatDecimal(BigDecimal $d): string
    {
        $str = (string) $d;
        if (str_contains($str, '.')) {
            $str = rtrim(rtrim($str, '0'), '.');
        }

        return $str === '-0' ? '0' : $str;
    }

    private static function expandRange(string $token): ?array
    {
        $trimmed = trim($token);
        if (str_contains($trimmed, ':')) {
            [$startStr, $endStr] = explode(':', $trimmed, 2);
            $start = self::parseRef($startStr);
            $end = self::parseRef($endStr);
            if ($start === null || $end === null) {
                return null;
            }
            [$r1, $c1] = array_map('intval', explode(':', $start));
            [$r2, $c2] = array_map('intval', explode(':', $end));
            $rMin = min($r1, $r2);
            $rMax = max($r1, $r2);
            $cMin = min($c1, $c2);
            $cMax = max($c1, $c2);
            if (($rMax - $rMin + 1) * ($cMax - $cMin + 1) > 5000) {
                return null;
            }
            $coords = [];
            for ($r = $rMin; $r <= $rMax; $r++) {
                for ($c = $cMin; $c <= $cMax; $c++) {
                    $coords[] = "{$r}:{$c}";
                }
            }

            return $coords;
        }

        $single = self::parseRef($trimmed);

        return $single !== null ? [$single] : null;
    }

    private static function splitArguments(string $argStr): array
    {
        $args = [];
        $cur = '';
        $depth = 0;
        $inQuote = false;
        for ($i = 0, $len = strlen($argStr); $i < $len; $i++) {
            $ch = $argStr[$i];
            if ($ch === '"') {
                $inQuote = ! $inQuote;
            } elseif (! $inQuote) {
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    $depth--;
                } elseif ($ch === ',' && $depth === 0) {
                    $args[] = trim($cur);
                    $cur = '';
                    continue;
                }
            }
            $cur .= $ch;
        }
        if (trim($cur) !== '') {
            $args[] = trim($cur);
        }

        return $args;
    }

    private static function splitTopLevel(string $expr, string $op): ?array
    {
        $depth = 0;
        $inQuote = false;
        $opLen = strlen($op);
        for ($i = 0, $len = strlen($expr); $i <= $len - $opLen; $i++) {
            $ch = $expr[$i];
            if ($ch === '"') {
                $inQuote = ! $inQuote;
            } elseif (! $inQuote) {
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    $depth--;
                } elseif ($depth === 0 && substr($expr, $i, $opLen) === $op) {
                    return [trim(substr($expr, 0, $i)), trim(substr($expr, $i + $opLen))];
                }
            }
        }

        return null;
    }

    private static function balancedParens(string $str): bool
    {
        $depth = 0;
        for ($i = 0, $len = strlen($str); $i < $len; $i++) {
            if ($str[$i] === '(') {
                $depth++;
            } elseif ($str[$i] === ')') {
                $depth--;
                if ($depth < 0) {
                    return false;
                }
            }
        }

        return $depth === 0;
    }

    private static function compareValues(mixed $a, mixed $b, string $op): bool
    {
        $num = is_numeric((string) $a) && is_numeric((string) $b);
        $av = $num ? (float) $a : (string) $a;
        $bv = $num ? (float) $b : (string) $b;

        return match ($op) {
            '=' => $av == $bv,
            '<>', '!=' => $av != $bv,
            '>' => $av > $bv,
            '<' => $av < $bv,
            '>=' => $av >= $bv,
            '<=' => $av <= $bv,
            default => false,
        };
    }

    private static function matchesCriterion(?string $cellValue, string $criterion): bool
    {
        $val = (string) ($cellValue ?? '');
        foreach (['>=', '<=', '<>', '>', '<', '='] as $op) {
            if (str_starts_with($criterion, $op)) {
                return self::compareValues($val, substr($criterion, strlen($op)), $op);
            }
        }

        return $val === $criterion;
    }
}
