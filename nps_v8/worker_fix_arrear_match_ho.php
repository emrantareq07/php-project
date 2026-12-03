<?php
declare(strict_types=1);

/* ================= CONFIG ================= */
const DB_DSN  = 'mysql:host=localhost;dbname=nps_db;charset=utf8mb4';
const DB_USER = 'root';
const DB_PASS = '';
const COMPANY = 'JAMUNA FERTILIZER COMPANY LIMITED';
const ADDRESS = 'Tarakandi, Jamalpur.';
const LOGO    = 'logo.jpg';

/* ================= SCALES (Grade => slots) ================= */
const NPS_2015 = [
 1=>[78000],
 2=>[66000,68480,71050,73720,76490],
 3=>[56500,58760,61120,63570,66120,68770,71530,74400],
 4=>[50000,52000,54080,56250,58500,60840,63280,65820,68460,71200],
 5=>[43000,44940,46970,49090,51300,53610,56030,58560,61200,63960,66840,69850],
 6=>[35500,37280,39150,41110,43170,45330,47600,49980,52480,55110,57870,60770,63810,67010],
 7=>[29000,30450,31980,33580,35260,37030,38890,40840,42890,45040,47300,49670,52160,54770,57510,60390,63410],
 8=>[23000,24150,25360,26630,27970,29370,30840,32390,34010,35720,37510,39390,41360,43430,45610,47900,50300,52820,55470],
 9=>[22000,23100,24260,25480,26760,28100,29510,30990,32540,34170,35880,37680,39570,41550,43630,45820,48120,50530,53060],
 10=>[16000,16800,17640,18530,19460,20440,21470,22550,23680,24870,26120,27430,28810,30260,31780,33370,35040,36800,38640],
 11=>[12500,13130,13790,14480,15210,15980,16780,17620,18510,19440,20420,21450,22530,23660,24850,26100,27410,28790,30230],
 12=>[11300,11870,12470,13100,13760,14450,15180,15940,16740,17580,18460,19390,20360,21380,22450,23580,24760,26000,27300],
 13=>[11000,11550,12130,12740,13380,14050,14760,15500,16280,17100,17960,18860,19810,20810,21860,22960,24110,25320,26590],
 14=>[10200,10710,11250,11820,12420,13050,13710,14400,15120,15880,16680,17520,18400,19320,20290,21310,22380,23500,24680],
 15=>[9700,10190,10700,11240,11810,12410,13040,13700,14390,15110,15870,16670,17510,18390,19310,20280,21300,22370,23490],
 16=>[9300,9770,10260,10780,11320,11890,12490,13120,13780,14470,15200,15960,16760,17600,18480,19410,20390,21410,22490],
 17=>[9000,9450,9930,10430,10960,11510,12090,12700,13340,14010,14720,15460,16240,17060,17920,18820,19770,20760,21800],
 18=>[8800,9240,9710,10200,10710,11250,11820,12420,13050,13710,14400,15120,15880,16680,17520,18400,19320,20290,21310],
 19=>[8500,8930,9380,9850,10350,10870,11420,12000,12600,13230,13900,14600,15330,16100,16910,17760,18650,19590,20570],
 20=>[8250,8670,9110,9570,10050,10560,11090,11650,12240,12860,13510,14190,14900,15650,16440,17270,18140,19050,20010],
];

const NPS_2026 = [
    1  => [156000],
    2  => [132000, 135700, 139400, 143200, 147200, 151200, 153000],
    3  => [113000, 117000, 121100, 125300, 129700, 134300, 139000, 143800, 148800],
    4  => [100000, 103500, 107200, 110900, 114800, 118800, 123000, 127300, 131700, 136300, 142400],
    5  => [86000, 89500, 93100, 96800, 100700, 104700, 108900, 113200, 117700, 122500, 127400, 132400, 139700],
    6  => [71000, 74600, 78300, 82200, 86400, 90700, 95200, 100000, 104900, 110200, 115700, 121500, 127600, 134000],
    7  => [58000, 60900, 64000, 67200, 70500, 74100, 77800, 81700, 85700, 90000, 94500, 99200, 104200, 109400, 114900, 120600, 126800],
    8  => [46000, 48300, 50800, 53300, 56000, 58800, 61700, 64800, 68000, 71400, 75000, 78700, 82700, 86800, 91100, 95700, 100500, 105500, 110800],
    9  => [44000, 46200, 48600, 51000, 53500, 56200, 59000, 62000, 65100, 68300, 71700, 75300, 79100, 83000, 87200, 91500, 96100, 100900, 105900],
    10 => [32000, 33600, 35300, 37100, 38900, 40900, 42900, 45100, 47300, 49700, 52200, 54800, 57500, 60400, 63400, 66600, 69900, 73400, 77300],
    11 => [25000, 26300, 27600, 29000, 30400, 32000, 33600, 35200, 37000, 38800, 40800, 42800, 44900, 47200, 49500, 52000, 54600, 57300, 60500],
    12 => [24300, 25600, 26800, 28200, 29600, 31100, 32600, 34200, 36000, 37700, 39600, 41600, 43700, 45900, 48200, 50600, 53100, 55700, 58700],
    13 => [24000, 25200, 26500, 27800, 29200, 30700, 32200, 33800, 35500, 37300, 39100, 41100, 43200, 45300, 47600, 49900, 52400, 55100, 58000],
    14 => [23500, 24700, 26000, 27300, 28600, 30000, 31500, 33100, 34800, 36500, 38300, 40200, 42300, 44400, 46600, 48900, 51300, 53900, 56800],
    15 => [22800, 24000, 25200, 26400, 27800, 29100, 30600, 32100, 33700, 35400, 37200, 39000, 41000, 43000, 45200, 47400, 49800, 52300, 55200],
    16 => [21900, 23000, 24200, 25400, 26700, 28000, 29400, 30900, 32400, 34000, 35700, 37500, 39400, 41300, 43400, 45600, 47900, 50200, 52900],
    17 => [21400, 22500, 23600, 24800, 26100, 27400, 28700, 30200, 31700, 33200, 34900, 36700, 38500, 40400, 42400, 44500, 46800, 49100, 51900],
    18 => [21000, 22100, 23200, 24400, 25600, 26900, 28200, 29600, 31100, 32600, 34300, 36000, 37800, 39600, 41600, 43700, 45900, 48200, 50900],
    19 => [20500, 21600, 22700, 23800, 25000, 26200, 27500, 28900, 30300, 31900, 33400, 35100, 36900, 38700, 40600, 42700, 44800, 47000, 49600],
    20 => [20000, 21000, 22100, 23200, 24400, 25600, 26900, 28200, 29600, 31100, 32600, 34300, 36000, 37800, 39600, 41600, 43700, 45900, 48400]
];

/* ================= PAY FIXATION LOGIC ================= */
function gradeNo(string $g): int { return (int)preg_replace('/\D/', '', $g); }

function nextSlot(array $slots, float $v): ?float {
    $i = array_search($v, array_map('floatval', $slots), true);
    return ($i !== false && isset($slots[$i + 1])) ? (float)$slots[$i + 1] : null;
}

function equalOrNext(array $slots, float $t): float {
    foreach ($slots as $v) if ($v >= $t) return (float)$v;
    return (float)end($slots);
}

function houseRent(string $city, float $basic): float {
    $table = $city === 'dhaka'
        ? [[9700,.65,5600],[16000,.60,6400],[35500,.55,9600],[PHP_INT_MAX,.50,19500]]
        : [[9700,.50,4500],[16000,.45,4800],[35500,.40,7000],[PHP_INT_MAX,.35,13800]];
    foreach ($table as [$limit, $rate, $min]) {
        if ($basic <= $limit) return max($basic * $rate, $min);
    }
    return 0.0;
}

const FS_MULTIPLIER = 3;
const FS_NO_FAMILY  = ['', 'B'];

function familyAmount(float $basic): int {
    if ($basic < 8250)   return 0;
    if ($basic <= 12240) return 1292;
    if ($basic <= 16910) return 2016;
    if ($basic <= 22490) return 2688;
    if ($basic <= 27300) return 4032;
    return 4928;
}

function calculate(array $emp, int $months, string $city): array {
    $gn = gradeNo(trim((string)($emp['grade'] ?? '')));
    $basic = (float)($emp['current_basic'] ?? 0);
    $fail  = fn(string $why) => ['valid' => false, 'employee' => $emp, 'reason' => $why];

    if (!isset(NPS_2015[$gn]))                      return $fail('Invalid or missing NPS 2015 grade.');
    if ($basic <= 0)                                return $fail('Current basic is empty or invalid.');
    if (!in_array($basic, array_map('floatval', NPS_2015[$gn]), true))
        return $fail("Current basic does not match any slot of Grade_$gn.");

    $adminGn = gradeNo(trim((string)($emp['grade_administrative'] ?? '')));
    $hasAdmin = isset(NPS_2015[$adminGn]);
    $benefitGn = $hasAdmin ? $adminGn : $gn;
    $benefitPct = $benefitGn <= 9 ? 10 : 15;

    $old = NPS_2015[$gn]; $new = NPS_2026[$gn];
    $oldDiff = $basic - $old[0];
    $target  = $new[0] + $oldDiff;
    $equal   = equalOrNext($new, $target);
    $next    = nextSlot($new, $equal) ?? $equal;

    $incr    = $next - $equal;
    $diff    = $equal - $basic;
    $thirtyper = $diff * .30;
    $twentyfiveper = $diff * .25;

    $p1 = $gn <= 9 ? 40 : 50;
    $p2 = $gn <= 9 ? 70 : 75;
    $inc1 = $diff * $p1 / 100;
    $inc2 = $diff * $p2 / 100;
    $fix1 = $basic + $inc1 + $incr;              // 01-07-2026
    $fix2 = $basic + $inc2 + $incr;              // 01-01-2027
    $final = nextSlot($new, $next) ?? $next;     // 01-07-2027 onward

    $nextOld = nextSlot($old, $basic);
    $isLast  = $nextOld === null;

    // Row A : House Rent Deduction
    $rentNew = $isLast ? 0 : houseRent($city, $nextOld);
    $rentOld = $isLast ? 0 : houseRent($city, $basic);
    $rawB = $rentNew - $rentOld;

    $familyStatus = $emp['family_status'] ?? '';
    if ($isLast || $familyStatus === 'Y') {
        $A = 0;
    } elseif ($familyStatus === '0' || $familyStatus === 'B') {
        $A = max(0.0, $rawB);
    } else {
        $A = 0;
    }

    // Row B : Benefit Deduction
    $B = round(($isLast ? $basic : $nextOld) * $benefitPct / 100);

    // Row C & D : PF & Addl. PF Deduction
    $pfRate     = ((float)($emp['pf'] ?? 0) > 0) ? 10.0 : 0.0;
    $addlPfRate = ((float)($emp['addl_pf'] ?? 0) > 0) ? 2.5 : 0.0;
    $pfRef      = $isLast ? $basic : $nextOld;

    $C = max(0.0, round(($fix1 - $pfRef) * $pfRate / 100));      
    $D = max(0.0, round(($fix1 - $pfRef) * $addlPfRate / 100)); 

    $perMonth = $A + $B + $C + $D;
    $totalM   = $perMonth * $months;

    $ot       = (float)($emp['ot1'] ?? 0) + (float)($emp['ot2'] ?? 0);
    $otMonth  = $isLast ? 0.0 : ($ot * $nextOld / 104) - ($ot * $basic / 104);
    $otTotal  = round($otMonth);

    $grand    = $totalM + $otTotal;

    $refBasic = $isLast ? $basic : $nextOld;
    $gain     = ($fix1 - $refBasic) * $months;

    // REFUND FROM HOUSE RENT (Row J) LOGIC
    $famStatusRaw = trim((string)($emp['family_status'] ?? ''));
    $noFamily = in_array(strtoupper($famStatusRaw), FS_NO_FAMILY, true)
              || (is_numeric($famStatusRaw) && (float)$famStatusRaw == 0);

    if ($rawB < 0) {
        $family_status = abs($rawB * $months);
    } else {
        if ($noFamily || strtoupper($famStatusRaw) === 'Y') {
            $family_status = 0.0;
        } else {
            $fsBasic = familyAmount($basic);
            $fsNext  = $isLast ? $fsBasic : familyAmount($nextOld);
            $family_status = (float)(($fsNext - $fsBasic) * FS_MULTIPLIER);
        }
    }

    $arrear   = $gain + $family_status - $grand;

    return [
        'valid' => true, 'employee' => $emp, 'gn' => $gn, 'basic' => $basic,
        'hasAdmin' => $hasAdmin, 'adminGn' => $adminGn, 'benefitGn' => $benefitGn, 'benefitPct' => $benefitPct,
        'oldFirst' => (float)$old[0], 'oldLast' => (float)end($old), 'oldDiff' => $oldDiff,
        'newFirst' => (float)$new[0], 'newLast' => (float)end($new),
        'target' => $target, 'equal' => $equal, 'next' => $next, 'diff' => $diff,
        'thirtyper'=> $thirtyper, 'twentyfiveper'=>$twentyfiveper,
        'p1' => $p1, 'inc1' => $inc1, 'fix1' => $fix1,
        'p2' => $p2, 'inc2' => $inc2, 'fix2' => $fix2, 'final' => $final,
        'isLast' => $isLast, 'nextOld' => $nextOld, 'A' => $A, 'B' => $B, 'C' => $C, 'D' => $D,
        'rawB' => $rawB, 'rentNew' => $rentNew, 'rentOld' => $rentOld,
        'pfRate' => $pfRate, 'addlPfRate' => $addlPfRate, 'pfRef' => $pfRef,
        'ot' => $ot, 'otMonth' => $otMonth, 'otTotal' => $otTotal,
        'perMonth' => $perMonth, 'totalM' => $totalM, 'grand' => $grand,
        'gain' => $gain, 'family_status' => $family_status, 'arrear' => $arrear,
        'months' => $months, 'city' => $city,
    ];
}

/* ================= VIEW HELPERS ================= */
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function n($v): string { return number_format((float)$v, 0, '.', ','); }

function empId(array $e): string {
    $f = trim((string)($e['factory_emp_id'] ?? '')); $h = trim((string)($e['ho_emp_id'] ?? ''));
    return $f !== '' && $h !== '' ? "$f ($h)" : ($f !== '' ? $f : ($h !== '' ? $h : '-'));
}

function renderTable(array $rows): string {
    $h = '<table class="calc"><thead><tr><th class="no">Row</th><th>Description</th><th class="amt">Amount / Result</th></tr></thead><tbody>';
    foreach ($rows as [$no, $label, $val, $hl]) {
        $h .= '<tr' . ($hl ? ' class="hl"' : '') . "><td class=\"no\">$no</td><td>$label</td><td class=\"amt\">$val</td></tr>";
    }
    return $h . '</tbody></table>';
}

function payRows(array $r, string $section): array {
    $e = $r['employee'];
    $gn = $r['gn'];

     if ($gn <= 9) {
        return [
            [1,  'Name & Employee No', e(($e['name'] ?? '-') . ' / ' . empId($e)), false],
            [2,  'Posting / Place / Department', e($section), false],
            [3,  'Designation', e($e['designation'] ?? '-'), false],
            [4,  'Present basic (30.06.2026)', n($r['basic']), false],
            [5,  "NPS'2015 with grade", n($r['oldFirst']) . ' – ' . n($r['oldLast']) . " Grade-{$gn}", false],
            [6,  "Difference between Present basic & Initial stage of NPS'2015 (4 − 5)", n($r['oldDiff']), false],
            [7,  "NPS'2026 with grade", n($r['newFirst']) . ' – ' . n($r['newLast']) . " Grade-{$gn}", false],
            [8,  "Add Initial stage of NPS'2026 & Difference of basic (7 + 6)", n($r['target']), false],
            [9,  "Equal stage or Next higher slab according to NPS'2026", n($r['equal']), false],
            [10, 'Basic with Increment as on 01.07.2026', n($r['next']), false],
            [11, 'Difference (9 − 4)', n($r['diff']), false],
            [12, "40% of difference effect from 01.07.26 up to 31.12.26 (11 × 40%)", n($r['inc1']), false],
            [13, 'Basic Salary as on 01.07.26 up to 31.12.26 (12 + 4)', n($r['basic'] + $r['inc1']), false],
            [14, 'Basic Salary with Increment as on 01.07.26 up to 31.12.26 [13 + (10 − 9)]', n($r['fix1']), true],          
            [15, "30% increase of basic Salary from 01.01.2027 (11 × 30%)", n($r['thirtyper']), false],
            [16, 'Basic Salary with Increment as on 01.01.27 (14 + 15)', n($r['fix2']), true],
            [17, "30% increase of basic Salary from 01.07.2027 (11 × 30%)", n($r['thirtyper']), false],
            [18, 'Basic Salary as on 01.07.27 (100%) (16 + 17)', n($r['next']), true],
            [19, 'Basic Salary with Increment as on 01.07.27', n($r['final']), true],
        ];
    } else {
        return [
            [1,  'Name & Employee No', e(($e['name'] ?? '-') . ' / ' . empId($e)), false],
            [2,  'Posting / Place / Department', e($section), false],
            [3,  'Designation', e($e['designation'] ?? '-'), false],
            [4,  'Present basic (30.06.2026)', n($r['basic']), false],
            [5,  "NPS'2015 with grade", n($r['oldFirst']) . ' – ' . n($r['oldLast']) . " Grade-{$gn}", false],
            [6,  "Difference between Present basic & Initial stage of NPS'2015 (4 − 5)", n($r['oldDiff']), false],
            [7,  "NPS'2026 with grade", n($r['newFirst']) . ' – ' . n($r['newLast']) . " Grade-{$gn}", false],
            [8,  "Add Initial stage of NPS'2026 & Difference of basic (7 + 6)", n($r['target']), false],
            [9,  "Equal stage or Next higher slab according to NPS'2026", n($r['equal']), false],
            [10, 'Basic with Increment as on 01.07.2026', n($r['next']), false],
            [11, 'Difference (9 − 4)', n($r['diff']), false],
            [12, "50% of difference effect from 01.07.26 up to 31.12.26 (11 × 50%)", n($r['inc1']), false],
            [13, 'Basic Salary as on 01.07.26 up to 31.12.26 (12 + 4)', n($r['basic'] + $r['inc1']), false],
            [14, 'Basic Salary with Increment as on 01.07.26 up to 31.12.26 [13 + (10 − 9)]', n($r['fix1']), true],
            [15, "25% increase of basic Salary from 01.01.2027 (11 × 25%)", n($r['twentyfiveper']), false],
            [16, 'Basic Salary with Increment as on 01.01.27 (14 + 15)', n($r['fix2']), true],
            [17, "25% increase of basic Salary from 01.07.2027 (11 × 25%)", n($r['twentyfiveper']), false],
            [18, 'Basic Salary as on 01.07.27 (100%) (16 + 17)', n($r['next']), true],
            [19, 'Basic Salary with Increment as on 01.07.27', n($r['final']), true],
        ];
    }
}

function arrearRows(array $r): array {
    $cityLabel = $r['city'] === 'dhaka' ? 'Dhaka' : 'Other City';
    $pct = $r['benefitPct'];
    $m   = $r['months'];

    $familyStatus = $r['employee']['family_status'] ?? '';
    $noRentDeduction = ($familyStatus === 'Y');

    if ($r['isLast']) {
        $a = 'House Rent (Last Slot – No Next Stage)';
        $b = "Benefit Deduction ($pct%) (" . n($r['basic']) . " × $pct%)";
    } else {
        $a = $noRentDeduction
            ? "House Rent Deduction per Month ($cityLabel)"
            : "House Rent Deduction per Month ($cityLabel) (" . n($r['rentNew']) . ' − ' . n($r['rentOld']) . ')';
        $b = "Benefit Deduction ($pct%) (" . n($r['nextOld']) . " × $pct%)";
    }

    $pfRate     = rtrim(rtrim(number_format($r['pfRate'], 1, '.', ''), '0'), '.');
    $addlPfRate = rtrim(rtrim(number_format($r['addlPfRate'], 1, '.', ''), '0'), '.');

    $c = "PF Deduction per Month ({$pfRate}% × (" . n($r['fix1']) . ' − ' . n($r['pfRef']) . "))";
    $d = "Addl. PF Deduction per Month ({$addlPfRate}% × (" . n($r['fix1']) . ' − ' . n($r['pfRef']) . "))";

    $refundLabel = $r['isLast']
        ? '<b>Refund From House Rent</b> (Last Slot)'
        : '<b>Refund From House Rent</b>';

    $ot1 = (float)($r['employee']['ot1'] ?? 0);
    $ot2 = (float)($r['employee']['ot2'] ?? 0);
    $otLabel = 'Total Deduction OT for 2 Month(s) July, August 2026';
    if ($r['ot'] > 0) {
        $sum = '(' . n($ot1) . ' + ' . n($ot2) . ')';
        if (!$r['isLast']) {
            $otLabel .= '<br><small>(' . $sum . ' × ' . n($r['nextOld']) . '/104 − ' . $sum . ' × ' . n($r['basic']) . '/104)</small>';
        } else {
            $otLabel .= '<br><small>OT1 + OT2 = ' . $sum . ' (Last Slot – No Next Stage)</small>';
        }
    } elseif ($r['isLast']) {
        $otLabel .= ' (Last Slot)';
    }

    $fsDefault = (int)round($r['family_status']);
    $jCell = '<input type="number" class="fs-input" step="1" min="0" value="' . $fsDefault
           . '" data-default="' . $fsDefault . '" title="Editable: Total Arrear (L) updates automatically">';
    $lCell = '<b class="k-val" data-j="' . round($r['gain'], 4) . '" data-h="' . round($r['grand'], 4) . '">'
           . n($r['arrear']) . '</b>';

    $jSub = $r['isLast'] ? $r['basic'] : $r['nextOld'];

    return [
        ['A', $a, n($r['A']), false],
        ['B', $b, n($r['B']), false],
        ['C', $c, n($r['C']), false],
        ['D', $d, n($r['D']), false],
        ['E', '<b>Total Deduction per Month (A + B + C + D)</b>', n($r['perMonth']), false],
        ['F', "Total Deduction for $m Month(s) (E × $m)", n($r['totalM']), false],
        ['G', $otLabel, n($r['otTotal']), false],
        ['H', '<b>Grand Total Deduction (F + G)</b>', n($r['grand']), false],
        ['I', $refundLabel, $jCell, false], 
        ['J', "(Basic Pay Fix at 01-07-2026 − Current Basic) × $m Month(s)<br>(" . n($r['fix1']) . ' − ' . n($jSub) . ") × $m", n($r['gain']), false],
        ['K', '<b>Total Arrear (I + J − H)</b>', $lCell, true],
    ];
}

function letterhead(string $section, string $code): string {
    return '<div class="letterhead">'
        . '<img src="' . e(LOGO) . '" alt="Logo" class="lh-logo">'
        . '<div class="lh-name">' . e(COMPANY) . '</div>'
        . '<div class="lh-addr">' . e(ADDRESS) . '</div>'
        . '<div class="lh-sub"><span>Basic Pay Fixation (NPS-2026)</span><span>Section: <b>' . e($section) . '</b> &nbsp;|&nbsp; Section Code: <b>' . e($code) . '</b></span></div>'
        . '</div>';
}

/* ================= REQUEST HANDLING ================= */
$months = 0; $city = 'other'; $error = ''; $empFilter = '';
$report = []; $valid = 0; $invalid = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $months = (int)($_POST['months'] ?? 0);
    $city   = ($_POST['city'] ?? 'other') === 'dhaka' ? 'dhaka' : 'other';
    $empFilter = trim((string)($_POST['factory_emp_id'] ?? ''));
    $ids = array_values(array_unique(array_filter(preg_split('/[\s,;]+/', $empFilter) ?: [], 'strlen')));

    if (!in_array($months, [3, 4], true)) {
        $error = 'Please select 3 or 4 months.';
    } else {
        try {
            $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $where = $ids ? 'WHERE TRIM(factory_emp_id) IN (' . implode(',', array_fill(0, count($ids), '?')) . ')' : '';
            $stmt = $pdo->prepare("
                SELECT id, ho_emp_id, factory_emp_id, name, designation, division, section, section_code,
                       grade_administrative, grade, current_basic, pf, addl_pf, ot1, ot2, family_status
                FROM nps_worker_tbl
                $where
                ORDER BY COALESCE(NULLIF(TRIM(section_code), ''), 'ZZZZ'), COALESCE(NULLIF(TRIM(section), ''), 'ZZZZ'), name, id
            ");
            $stmt->execute($ids);
            $rows = $stmt->fetchAll();

            if (!$rows) $error = $ids
                ? 'No employee found for factory_emp_id: ' . implode(', ', $ids)
                : 'No employees found in nps_worker_tbl.';

            foreach ($rows as $emp) {
                $section = trim((string)($emp['section'] ?? '')) ?: 'Section Not Assigned';
                $code    = trim((string)($emp['section_code'] ?? '')) ?: '-';
                $key     = $code . '|' . $section;
                $report[$key]['section'] = $section;
                $report[$key]['code']    = $code;
                $res = calculate($emp, $months, $city);
                $report[$key]['list'][] = $res;
                $res['valid'] ? $valid++ : $invalid++;
            }
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            $error = 'Unable to load employee data. Please check the database connection.';
        }
    }
}
?>
<?php
// declare(strict_types=1);

// /* ================= CONFIG ================= */
// const DB_DSN  = 'mysql:host=localhost;dbname=nps_db;charset=utf8mb4';
// const DB_USER = 'root';
// const DB_PASS = '';
// const COMPANY = 'JAMUNA FERTILIZER COMPANY LIMITED';
// const ADDRESS = 'Tarakandi, Jamalpur.';
// const LOGO    = 'logo.jpg';

// /* ================= SCALES (Grade => slots) ================= */
// const NPS_2015 = [
//  1=>[78000],
//  2=>[66000,68480,71050,73720,76490],
//  3=>[56500,58760,61120,63570,66120,68770,71530,74400],
//  4=>[50000,52000,54080,56250,58500,60840,63280,65820,68460,71200],
//  5=>[43000,44940,46970,49090,51300,53610,56030,58560,61200,63960,66840,69850],
//  6=>[35500,37280,39150,41110,43170,45330,47600,49980,52480,55110,57870,60770,63810,67010],
//  7=>[29000,30450,31980,33580,35260,37030,38890,40840,42890,45040,47300,49670,52160,54770,57510,60390,63410],
//  8=>[23000,24150,25360,26630,27970,29370,30840,32390,34010,35720,37510,39390,41360,43430,45610,47900,50300,52820,55470],
//  9=>[22000,23100,24260,25480,26760,28100,29510,30990,32540,34170,35880,37680,39570,41550,43630,45820,48120,50530,53060],
//  10=>[16000,16800,17640,18530,19460,20440,21470,22550,23680,24870,26120,27430,28810,30260,31780,33370,35040,36800,38640],
//  11=>[12500,13130,13790,14480,15210,15980,16780,17620,18510,19440,20420,21450,22530,23660,24850,26100,27410,28790,30230],
//  12=>[11300,11870,12470,13100,13760,14450,15180,15940,16740,17580,18460,19390,20360,21380,22450,23580,24760,26000,27300],
//  13=>[11000,11550,12130,12740,13380,14050,14760,15500,16280,17100,17960,18860,19810,20810,21860,22960,24110,25320,26590],
//  14=>[10200,10710,11250,11820,12420,13050,13710,14400,15120,15880,16680,17520,18400,19320,20290,21310,22380,23500,24680],
//  15=>[9700,10190,10700,11240,11810,12410,13040,13700,14390,15110,15870,16670,17510,18390,19310,20280,21300,22370,23490],
//  16=>[9300,9770,10260,10780,11320,11890,12490,13120,13780,14470,15200,15960,16760,17600,18480,19410,20390,21410,22490],
//  17=>[9000,9450,9930,10430,10960,11510,12090,12700,13340,14010,14720,15460,16240,17060,17920,18820,19770,20760,21800],
//  18=>[8800,9240,9710,10200,10710,11250,11820,12420,13050,13710,14400,15120,15880,16680,17520,18400,19320,20290,21310],
//  19=>[8500,8930,9380,9850,10350,10870,11420,12000,12600,13230,13900,14600,15330,16100,16910,17760,18650,19590,20570],
//  20=>[8250,8670,9110,9570,10050,10560,11090,11650,12240,12860,13510,14190,14900,15650,16440,17270,18140,19050,20010],
// ];

// const NPS_2026 = [
//     1  => [156000],
//     2  => [132000, 135700, 139400, 143200, 147200, 151200, 153000],
//     3  => [113000, 117000, 121100, 125300, 129700, 134300, 139000, 143800, 148800],
//     4  => [100000, 103500, 107200, 110900, 114800, 118800, 123000, 127300, 131700, 136300, 142400],
//     5  => [86000, 89500, 93100, 96800, 100700, 104700, 108900, 113200, 117700, 122500, 127400, 132400, 139700],
//     6  => [71000, 74600, 78300, 82200, 86400, 90700, 95200, 100000, 104900, 110200, 115700, 121500, 127600, 134000],
//     7  => [58000, 60900, 64000, 67200, 70500, 74100, 77800, 81700, 85700, 90000, 94500, 99200, 104200, 109400, 114900, 120600, 126800],
//     8  => [46000, 48300, 50800, 53300, 56000, 58800, 61700, 64800, 68000, 71400, 75000, 78700, 82700, 86800, 91100, 95700, 100500, 105500, 110800],
//     9  => [44000, 46200, 48600, 51000, 53500, 56200, 59000, 62000, 65100, 68300, 71700, 75300, 79100, 83000, 87200, 91500, 96100, 100900, 105900],
//     10 => [32000, 33600, 35300, 37100, 38900, 40900, 42900, 45100, 47300, 49700, 52200, 54800, 57500, 60400, 63400, 66600, 69900, 73400, 77300],
//     11 => [25000, 26300, 27600, 29000, 30400, 32000, 33600, 35200, 37000, 38800, 40800, 42800, 44900, 47200, 49500, 52000, 54600, 57300, 60500],
//     12 => [24300, 25600, 26800, 28200, 29600, 31100, 32600, 34200, 36000, 37700, 39600, 41600, 43700, 45900, 48200, 50600, 53100, 55700, 58700],
//     13 => [24000, 25200, 26500, 27800, 29200, 30700, 32200, 33800, 35500, 37300, 39100, 41100, 43200, 45300, 47600, 49900, 52400, 55100, 58000],
//     14 => [23500, 24700, 26000, 27300, 28600, 30000, 31500, 33100, 34800, 36500, 38300, 40200, 42300, 44400, 46600, 48900, 51300, 53900, 56800],
//     15 => [22800, 24000, 25200, 26400, 27800, 29100, 30600, 32100, 33700, 35400, 37200, 39000, 41000, 43000, 45200, 47400, 49800, 52300, 55200],
//     16 => [21900, 23000, 24200, 25400, 26700, 28000, 29400, 30900, 32400, 34000, 35700, 37500, 39400, 41300, 43400, 45600, 47900, 50200, 52900],
//     17 => [21400, 22500, 23600, 24800, 26100, 27400, 28700, 30200, 31700, 33200, 34900, 36700, 38500, 40400, 42400, 44500, 46800, 49100, 51900],
//     18 => [21000, 22100, 23200, 24400, 25600, 26900, 28200, 29600, 31100, 32600, 34300, 36000, 37800, 39600, 41600, 43700, 45900, 48200, 50900],
//     19 => [20500, 21600, 22700, 23800, 25000, 26200, 27500, 28900, 30300, 31900, 33400, 35100, 36900, 38700, 40600, 42700, 44800, 47000, 49600],
//     20 => [20000, 21000, 22100, 23200, 24400, 25600, 26900, 28200, 29600, 31100, 32600, 34300, 36000, 37800, 39600, 41600, 43700, 45900, 48400]
// ];

// /* ================= PAY FIXATION LOGIC ================= */
// function gradeNo(string $g): int { return (int)preg_replace('/\D/', '', $g); }

// function nextSlot(array $slots, float $v): ?float {
//     $i = array_search($v, array_map('floatval', $slots), true);
//     return ($i !== false && isset($slots[$i + 1])) ? (float)$slots[$i + 1] : null;
// }

// function equalOrNext(array $slots, float $t): float {
//     foreach ($slots as $v) if ($v >= $t) return (float)$v;
//     return (float)end($slots);
// }

// function houseRent(string $city, float $basic): float {
//     $table = $city === 'dhaka'
//         ? [[9700,.65,5600],[16000,.60,6400],[35500,.55,9600],[PHP_INT_MAX,.50,19500]]
//         : [[9700,.50,4500],[16000,.45,4800],[35500,.40,7000],[PHP_INT_MAX,.35,13800]];
//     foreach ($table as [$limit, $rate, $min]) {
//         if ($basic <= $limit) return max($basic * $rate, $min);
//     }
//     return 0.0;
// }

// const FS_MULTIPLIER  = 3;
// const FS_NO_FAMILY   = ['', 'B'];

// function familyAmount(float $basic): int {
//     if ($basic < 8250)   return 0;
//     if ($basic <= 12240) return 1292;
//     if ($basic <= 16910) return 2016;
//     if ($basic <= 22490) return 2688;
//     if ($basic <= 27300) return 4032;
//     return 4928;
// }

// function calculate(array $emp, int $months, string $city): array {
//     // 1. Regular Grade used for main pay scale fixation
//     $gn = gradeNo(trim((string)($emp['grade'] ?? '')));
//     $basic = (float)($emp['current_basic'] ?? 0);
//     $fail  = fn(string $why) => ['valid' => false, 'employee' => $emp, 'reason' => $why];

//     if (!isset(NPS_2015[$gn]))                      return $fail('Invalid or missing NPS 2015 grade.');
//     if ($basic <= 0)                                return $fail('Current basic is empty or invalid.');
//     if (!in_array($basic, array_map('floatval', NPS_2015[$gn]), true))
//         return $fail("Current basic does not match any slot of Grade_$gn.");

//     // 2. Administrative Grade used specifically for Benefit Deduction
//     $adminGn = gradeNo(trim((string)($emp['grade_administrative'] ?? '')));
//     $hasAdmin = isset(NPS_2015[$adminGn]);
//     $benefitGn = $hasAdmin ? $adminGn : $gn;
//     $benefitPct = $benefitGn <= 9 ? 10 : 15;

//     $old = NPS_2015[$gn]; $new = NPS_2026[$gn];
//     $oldDiff = $basic - $old[0];
//     $target  = $new[0] + $oldDiff;
//     $equal   = equalOrNext($new, $target);
//     $next    = nextSlot($new, $equal) ?? $equal;

//     $incr    = $next - $equal;
//     $diff    = $equal - $basic;
//     $thirtyper=$diff *.30;
//     $twentyfiveper=$diff *.25;

//     $p1 = $gn <= 9 ? 40 : 50;
//     $p2 = $gn <= 9 ? 70 : 75;
//     $inc1 = $diff * $p1 / 100;
//     $inc2 = $diff * $p2 / 100;
//     $fix1 = $basic + $inc1 + $incr;             // 01-07-2026
//     $fix2 = $basic + $inc2 + $incr;             // 01-01-2027
//     $final = nextSlot($new, $next) ?? $next;    // 01-07-2027 onward

//     $nextOld = nextSlot($old, $basic);
//     $isLast  = $nextOld === null;

//     $rawA = $isLast ? 0.0 : $nextOld - $basic;
//     $A = $isLast ? 0 : max(0.0, $rawA);

//     $rentNew = $isLast ? 0 : houseRent($city, $nextOld);
//     $rentOld = $isLast ? 0 : houseRent($city, $basic);

//     $rawB = $rentNew - $rentOld;
//     if($rawB) is negative then its value add J  Refund From House Rent

//     $B = $isLast ? 0 : max(0.0, $rawB);

//     if (($emp['family_status'] ?? '') === 'Y') {
//         $B = 0;
//     }

//     $C = round(($isLast ? $basic : $nextOld) * $benefitPct / 100);

//     // Calculate PF & Addl. PF separately
//     $pfRate     = ((float)($emp['pf'] ?? 0) > 0) ? 10.0 : 0.0;
//     $addlPfRate = ((float)($emp['addl_pf'] ?? 0) > 0) ? 2.5 : 0.0;
//     $pfRef      = $isLast ? $basic : $nextOld;

//     $D = max(0.0, round(($fix1 - $pfRef) * $pfRate / 100));     // PF Deduction
//     $E = max(0.0, round(($fix1 - $pfRef) * $addlPfRate / 100)); // Addl. PF Deduction

//     $perMonth = $A + $B + $C + $D + $E;
//     $totalM   = $perMonth * $months;

//     $ot       = (float)($emp['ot1'] ?? 0) + (float)($emp['ot2'] ?? 0);
//     $otMonth  = $isLast ? 0.0 : ($ot * $nextOld / 104) - ($ot * $basic / 104);
//     $otTotal  = round($otMonth);

//     $grand    = $totalM + $otTotal;
//     $gain     = ($fix1 - $basic) * $months;

//     $famStatusRaw = trim((string)($emp['family_status'] ?? ''));
//     $noFamily = in_array(strtoupper($famStatusRaw), FS_NO_FAMILY, true)
//              || (is_numeric($famStatusRaw) && (float)$famStatusRaw == 0);

//     $fsBasic = 0; $fsNext = 0;
//     if ($noFamily) {
//         $family_status = 0.0;
//     } else {
//         $fsBasic = familyAmount($basic);
//         $fsNext  = $isLast ? $fsBasic : familyAmount($nextOld);
//         $family_status = (float)(($fsNext - $fsBasic) * FS_MULTIPLIER);
//     }

//     $arrear   = $gain + $family_status - $grand;

//     return [
//         'valid' => true, 'employee' => $emp, 'gn' => $gn, 'basic' => $basic,
//         'hasAdmin' => $hasAdmin, 'adminGn' => $adminGn, 'benefitGn' => $benefitGn, 'benefitPct' => $benefitPct,
//         'oldFirst' => (float)$old[0], 'oldLast' => (float)end($old), 'oldDiff' => $oldDiff,
//         'newFirst' => (float)$new[0], 'newLast' => (float)end($new),
//         'target' => $target, 'equal' => $equal, 'next' => $next, 'diff' => $diff,
//         'thirtyper'=> $thirtyper, 'twentyfiveper'=>$twentyfiveper,
//         'p1' => $p1, 'inc1' => $inc1, 'fix1' => $fix1,
//         'p2' => $p2, 'inc2' => $inc2, 'fix2' => $fix2, 'final' => $final,
//         'isLast' => $isLast, 'nextOld' => $nextOld, 'rawA' => $rawA, 'A' => $A, 'B' => $B, 'C' => $C,
//         'rawB' => $rawB, 'fsBasic' => $fsBasic, 'fsNext' => $fsNext,
//         'rentNew' => $rentNew, 'rentOld' => $rentOld,
//         'pfRate' => $pfRate, 'addlPfRate' => $addlPfRate, 'pfRef' => $pfRef, 'D' => $D, 'E' => $E,
//         'ot' => $ot, 'otMonth' => $otMonth, 'otTotal' => $otTotal,
//         'perMonth' => $perMonth, 'totalM' => $totalM, 'grand' => $grand,
//         'gain' => $gain, 'family_status' => $family_status, 'arrear' => $arrear,
//         'months' => $months, 'city' => $city,
//     ];
// }

// /* ================= VIEW HELPERS ================= */
// function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
// function n($v): string { return number_format((float)$v, 0, '.', ','); }

// function empId(array $e): string {
//     $f = trim((string)($e['factory_emp_id'] ?? '')); $h = trim((string)($e['ho_emp_id'] ?? ''));
//     return $f !== '' && $h !== '' ? "$f ($h)" : ($f !== '' ? $f : ($h !== '' ? $h : '-'));
// }

// function renderTable(array $rows): string {
//     $h = '<table class="calc"><thead><tr><th class="no">Row</th><th>Description</th><th class="amt">Amount / Result</th></tr></thead><tbody>';
//     foreach ($rows as [$no, $label, $val, $hl]) {
//         $h .= '<tr' . ($hl ? ' class="hl"' : '') . "><td class=\"no\">$no</td><td>$label</td><td class=\"amt\">$val</td></tr>";
//     }
//     return $h . '</tbody></table>';
// }

// function payRows(array $r, string $section): array {
//     $e = $r['employee'];
//     $gn = $r['gn'];

//       if ($gn <= 9) {
//         return [
//             [1,  'Name & Employee No', e(($e['name'] ?? '-') . ' / ' . empId($e)), false],
//             [2,  'Posting / Place / Department', e($section), false],
//             [3,  'Designation', e($e['designation'] ?? '-'), false],
//             [4,  'Present basic (30.06.2026)', n($r['basic']), false],
//             [5,  "NPS'2015 with grade", n($r['oldFirst']) . ' – ' . n($r['oldLast']) . " Grade-{$gn}", false],
//             [6,  "Difference between Present basic & Initial stage of NPS'2015 (4 − 5)", n($r['oldDiff']), false],
//             [7,  "NPS'2026 with grade", n($r['newFirst']) . ' – ' . n($r['newLast']) . " Grade-{$gn}", false],
//             [8,  "Add Initial stage of NPS'2026 & Difference of basic (7 + 6)", n($r['target']), false],
//             [9,  "Equal stage or Next higher slab according to NPS'2026", n($r['equal']), false],
//             [10, 'Basic with Increment as on 01.07.2026', n($r['next']), false],
//             [11, 'Difference (9 − 4)', n($r['diff']), false],
//             [12, "40% of difference effect from 01.07.26 up to 31.12.26 (11 × 40%)", n($r['inc1']), false],
//             [13, 'Basic Salary as on 01.07.26 up to 31.12.26 (12 + 4)', n($r['basic'] + $r['inc1']), false],
//             [14, 'Basic Salary with Increment as on 01.07.26 up to 31.12.26 [13 + (10 − 9)]', n($r['fix1']), true],          
//             [15, "30% increase of basic Salary from 01.01.2027 (11 × 30%)", n($r['thirtyper']), false],
//             [16, 'Basic Salary with Increment as on 01.01.27 (14 + 15)', n($r['fix2']), true],
//             [17, "30% increase of basic Salary from 01.07.2027 (11 × 30%)", n($r['thirtyper'] ?? n($r['thirtyper'])), false],

//             [18, 'Basic Salary as on 01.07.27 (100%) (16 + 17)', n($r['next']), true],
//             [19, 'Basic Salary with Increment as on 01.07.27', n($r['final']), true],
//         ];
//     } else {
//         return [
//             [1,  'Name & Employee No', e(($e['name'] ?? '-') . ' / ' . empId($e)), false],
//             [2,  'Posting / Place / Department', e($section), false],
//             [3,  'Designation', e($e['designation'] ?? '-'), false],
//             [4,  'Present basic (30.06.2026)', n($r['basic']), false],
//             [5,  "NPS'2015 with grade", n($r['oldFirst']) . ' – ' . n($r['oldLast']) . " Grade-{$gn}", false],
//             [6,  "Difference between Present basic & Initial stage of NPS'2015 (4 − 5)", n($r['oldDiff']), false],
//             [7,  "NPS'2026 with grade", n($r['newFirst']) . ' – ' . n($r['newLast']) . " Grade-{$gn}", false],
//             [8,  "Add Initial stage of NPS'2026 & Difference of basic (7 + 6)", n($r['target']), false],
//             [9,  "Equal stage or Next higher slab according to NPS'2026", n($r['equal']), false],
//             [10, 'Basic with Increment as on 01.07.2026', n($r['next']), false],
//             [11, 'Difference (9 − 4)', n($r['diff']), false],
//             [12, "50% of difference effect from 01.07.26 up to 31.12.26 (11 × 50%)", n($r['inc1']), false],
//             [13, 'Basic Salary as on 01.07.26 up to 31.12.26 (12 + 4)', n($r['basic'] + $r['inc1']), false],
//             [14, 'Basic Salary with Increment as on 01.07.26 up to 31.12.26 [13 + (10 − 9)]', n($r['fix1']), true],
//             [15, "25% increase of basic Salary from 01.01.2027 (11 × 25%)", n($r['twentyfiveper']), false],
//             [16, 'Basic Salary with Increment as on 01.01.27 (14 + 15)', n($r['fix2']), true],
//             [17, "25% increase of basic Salary from 01.07.2027 (11 × 25%)", n($r['twentyfiveper'] ?? $r['twentyfiveper']), false],
//             [18, 'Basic Salary as on 01.07.27 (100%) (16 + 17)', n($r['next']), true],
//             [19, 'Basic Salary with Increment as on 01.07.27', n($r['final']), true],
//         ];
//     }
// }

// function arrearRows(array $r): array {
//     $cityLabel = $r['city'] === 'dhaka' ? 'Dhaka' : 'Other City';
//     $pct = $r['benefitPct'];
//     $m   = $r['months'];

//     if ($r['isLast']) {
//         $a = 'Basic Deduction (Last Slot – No Next Stage)';
//         $b = 'House Rent (Last Slot – No Next Stage)';
//         $c = "Benefit Deduction ($pct%) (" . n($r['basic']) . " × $pct%)";
//     } else {
//         $a = 'Basic Deduction per Month (' . n($r['nextOld']) . ' − ' . n($r['basic']) . ')';
//         $b = "House Rent Deduction per Month ($cityLabel) (" . n($r['rentNew']) . ' − ' . n($r['rentOld']) . ')';
//         $c = "Benefit Deduction ($pct%) (" . n($r['nextOld']) . " × $pct%)";
//     }

//     $pfRate     = rtrim(rtrim(number_format($r['pfRate'], 1, '.', ''), '0'), '.');
//     $addlPfRate = rtrim(rtrim(number_format($r['addlPfRate'], 1, '.', ''), '0'), '.');

//     $d = "PF Deduction per Month ({$pfRate}% × (" . n($r['fix1']) . ' − ' . n($r['pfRef']) . "))";
//     $e = "Addl. PF Deduction per Month ({$addlPfRate}% × (" . n($r['fix1']) . ' − ' . n($r['pfRef']) . "))";

//     if ($r['isLast']) {
//         $refundLabel = '<b>Refund From House Rent</b> (Last Slot)';
//     } elseif ($r['fsBasic'] > 0 || $r['fsNext'] > 0) {
//         $refundLabel = '<b>Refund From House Rent</b><br><small>(' . n($r['fsNext']) . ' − ' . n($r['fsBasic']) . ') × ' . FS_MULTIPLIER . '</small>';
//     } else {
//         $refundLabel = '<b>Refund From House Rent</b>';
//     }

//     $ot1 = (float)($r['employee']['ot1'] ?? 0);
//     $ot2 = (float)($r['employee']['ot2'] ?? 0);
//     $otLabel = 'Total Deduction OT for 2 Month(s) July, August 2026';
//     if ($r['ot'] > 0) {
//         $sum = '(' . n($ot1) . ' + ' . n($ot2) . ')';
//         if (!$r['isLast']) {
//             $otLabel .= '<br><small>(' . $sum . ' × ' . n($r['nextOld']) . '/104 − ' . $sum . ' × ' . n($r['basic']) . '/104)</small>';
//         } else {
//             $otLabel .= '<br><small>OT1 + OT2 = ' . $sum . ' (Last Slot – No Next Stage)</small>';
//         }
//     } elseif ($r['isLast']) {
//         $otLabel .= ' (Last Slot)';
//     }

//     $fsDefault = (int)round($r['family_status']);
//     $jCell = '<input type="number" class="fs-input" step="1" min="0" value="' . $fsDefault
//            . '" data-default="' . $fsDefault . '" title="Editable: Total Arrear (L) updates automatically">';
//     $lCell = '<b class="k-val" data-j="' . round($r['gain'], 4) . '" data-h="' . round($r['grand'], 4) . '">'
//            . n($r['arrear']) . '</b>';

//     return [
//         ['A', $a, n($r['A']), false], remove A next continuation from B
//         ['B', $b, n($r['B']), false], B become A
//         ['C', $c, n($r['C']), false],
//         ['D', $d, n($r['D']), false],
//         ['E', $e, n($r['E']), false],
//         ['F', '<b>Total Deduction per Month (A + B + C + D + E)</b>', n($r['perMonth']), false],
//         ['G', "Total Deduction for $m Month(s) (F × $m)", n($r['totalM']), false],
//         ['H', $otLabel, n($r['otTotal']), false],
//         ['I', '<b>Grand Total Deduction (G + H)</b>', n($r['grand']), false],
//         ['J', $refundLabel, $jCell, false], 
//         ['K', "(Basic Pay Fix at 01-07-2026 − Current Basic) × $m Month(s)<br>(" . n($r['fix1']) . ' − ' . n($r['nextOld']) . ") × $m", n($r['gain']), false],
//         ['L', '<b>Total Arrear (J + K − I)</b>', $lCell, true],
//     ];
// }

// function letterhead(string $section, string $code): string {
//     return '<div class="letterhead">'
//         . '<img src="' . e(LOGO) . '" alt="Logo" class="lh-logo">'
//         . '<div class="lh-name">' . e(COMPANY) . '</div>'
//         . '<div class="lh-addr">' . e(ADDRESS) . '</div>'
//         . '<div class="lh-sub"><span>Basic Pay Fixation (NPS-2026)</span><span>Section: <b>' . e($section) . '</b> &nbsp;|&nbsp; Section Code: <b>' . e($code) . '</b></span></div>'
//         . '</div>';
// }

// /* ================= REQUEST HANDLING ================= */
// $months = 0; $city = 'other'; $error = ''; $empFilter = '';
// $report = []; $valid = 0; $invalid = 0;

// if ($_SERVER['REQUEST_METHOD'] === 'POST') {
//     $months = (int)($_POST['months'] ?? 0);
//     $city   = ($_POST['city'] ?? 'other') === 'dhaka' ? 'dhaka' : 'other';
//     $empFilter = trim((string)($_POST['factory_emp_id'] ?? ''));
//     $ids = array_values(array_unique(array_filter(preg_split('/[\s,;]+/', $empFilter) ?: [], 'strlen')));

//     if (!in_array($months, [3, 4], true)) {
//         $error = 'Please select 3 or 4 months.';
//     } else {
//         try {
//             $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [
//                 PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
//                 PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
//                 PDO::ATTR_EMULATE_PREPARES   => false,
//             ]);
//             $where = $ids ? 'WHERE TRIM(factory_emp_id) IN (' . implode(',', array_fill(0, count($ids), '?')) . ')' : '';
//             $stmt = $pdo->prepare("
//                 SELECT id, ho_emp_id, factory_emp_id, name, designation, division, section, section_code,
//                        grade_administrative, grade, current_basic, pf, addl_pf, ot1, ot2, family_status
//                 FROM nps_worker_tbl
//                 $where
//                 ORDER BY COALESCE(NULLIF(TRIM(section_code), ''), 'ZZZZ'), COALESCE(NULLIF(TRIM(section), ''), 'ZZZZ'), name, id
//             ");
//             $stmt->execute($ids);
//             $rows = $stmt->fetchAll();

//             if (!$rows) $error = $ids
//                 ? 'No employee found for factory_emp_id: ' . implode(', ', $ids)
//                 : 'No employees found in nps_worker_tbl.';

//             foreach ($rows as $emp) {
//                 $section = trim((string)($emp['section'] ?? '')) ?: 'Section Not Assigned';
//                 $code    = trim((string)($emp['section_code'] ?? '')) ?: '-';
//                 $key     = $code . '|' . $section;
//                 $report[$key]['section'] = $section;
//                 $report[$key]['code']    = $code;
//                 $res = calculate($emp, $months, $city);
//                 $report[$key]['list'][] = $res;
//                 $res['valid'] ? $valid++ : $invalid++;
//             }
//         } catch (PDOException $ex) {
//             error_log($ex->getMessage());
//             $error = 'Unable to load employee data. Please check the database connection.';
//         }
//     }
// }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NPS 2026 Section Wise Basic Pay Fixation (Worker)</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
<style>
:root{
  --ink:#1b2430; --muted:#5d6877; --line:#2b3441; --soft:#eef1ea;
  --green:#1f5d3a; --green-soft:#dcebd9; --amber:#fff3cd; --red:#f8d7da;
  --serif:Georgia,"Times New Roman",serif; --sans:"Segoe UI",Arial,sans-serif;
}
*{box-sizing:border-box}
body{margin:0;padding:24px;background:#e9ece6;color:var(--ink);font-family:var(--sans)}
.wrap{max-width:1000px;margin:auto}
b{font-weight:700}

/* ----- control panel ----- */
.panel{background:#fff;border-radius:10px;padding:22px 24px;margin-bottom:16px;box-shadow:0 1px 8px rgba(0,0,0,.08)}
.panel h1{margin:0 0 16px;font:700 22px var(--serif);color:var(--green)}
.panel form{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}
.field{flex:1 1 180px}
.field label{display:block;font-size:13px;font-weight:600;margin-bottom:5px;color:var(--muted)}
select,input[type=text]{width:100%;padding:10px;border:1px solid #aab2a8;border-radius:6px;font-size:15px;background:#fff}
.hint{font-weight:400;font-size:11px}
button{border:0;padding:11px 18px;border-radius:6px;font-weight:600;font-size:14px;cursor:pointer;color:#fff}
.b-go{background:var(--green)} .b-print{background:#2f5f98} .b-reset{background:#6c757d}
.alert{padding:11px 14px;border-radius:6px;margin-bottom:14px;font-size:14px}
.alert.err{background:var(--red);color:#842029;border:1px solid #f5c2c7}
.alert.warn{background:var(--amber);color:#664d03;border:1px solid #ffecb5}
.stats{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.stat{background:#fff;border-radius:8px;padding:10px 16px;box-shadow:0 1px 4px rgba(0,0,0,.06);font-size:13px;color:var(--muted)}
.stat b{display:block;font:700 20px var(--serif);color:var(--ink)}

/* ----- section sheet (thead + tfoot repeat on every printed page) ----- */
.sheet{width:100%;border-collapse:collapse;background:#fff;margin-bottom:24px;box-shadow:0 1px 8px rgba(0,0,0,.08)}
.sheet>thead>tr>td,.sheet>tbody>tr>td{padding:0 18px}
.sheet>thead>tr>td{padding-top:16px}
.sheet>tbody>tr>td{padding-bottom:16px}
.sheet>tfoot>tr>td{padding:0 18px 16px}

.letterhead{position:relative;text-align:center;border-bottom:2px solid var(--line);padding-bottom:8px;margin-bottom:12px}
.lh-logo{position:absolute;left:0;top:0;height:54px;width:auto}
.lh-name{font:700 22px var(--serif);letter-spacing:.02em;padding:0 70px}
.lh-addr{font-size:15px;color:var(--muted);margin-top:2px}
.lh-sub{display:flex;justify-content:space-between;gap:12px;font-size:13px;color:var(--muted);margin-top:8px;text-align:left}
.lh-sub b{color:var(--ink)}

.card{border:1px solid var(--line);margin-bottom:16px;break-inside:avoid;page-break-inside:avoid}
.card-head{background:var(--soft);padding:6px 10px;text-align:center;font-size:13px;border-bottom:1px solid var(--line)}
.card-head .ref{margin-top:2px;color:var(--muted)}
.card-body{padding:8px}

table.calc{width:100%;border-collapse:collapse;table-layout:fixed;font-size:14px;margin-bottom:6px}
.calc th,.calc td{border:1px solid var(--line);padding:3px 6px;vertical-align:middle}
.calc th{background:var(--soft);text-align:center}
.calc .no{width:7%;text-align:center;font-weight:700}
.calc .amt{width:27%;text-align:center;font-weight:700;font-variant-numeric:tabular-nums}
.calc tr.hl td{background:var(--green-soft);font-weight:700}
.calc small{font-weight:400;color:var(--muted);font-size:80%}
.sub-title{text-align:center;font:700 13px var(--serif);letter-spacing:.02em;margin:10px 0 4px}
.note{text-align:center;font-size:11px;font-style:italic;background:var(--amber);padding:3px;margin-bottom:4px}
.admin-note{text-align:center;font-size:10px;color:var(--muted);margin-top:3px}
.bad{background:var(--red);color:#842029;border:1px solid #f5c2c7;padding:8px 10px;font-size:13px}
.foot{text-align:center;font-size:10px;color:var(--muted);padding-top:4px}

/* ----- editable Row J ----- */
.fs-input{width:100%;text-align:center;font:700 14px var(--sans);font-variant-numeric:tabular-nums;
  border:1px dashed #b08900;background:var(--amber);padding:1px 4px;border-radius:3px}
.fs-input.edited{background:#ffe08a;border-style:solid}
.fs-input::-webkit-outer-spin-button,.fs-input::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}
.fs-input{-moz-appearance:textfield}

@media (max-width:700px){ body{padding:10px} .lh-sub{flex-direction:column} }

/* ----- print ----- */
@media print{
  @page{size:A4 portrait;margin:8mm}
  body{padding:0;background:#fff}
  .no-print{display:none!important}
  .wrap{max-width:none}
  .sheet{box-shadow:none;margin:0;break-before:page;page-break-before:always}
  .sheet:first-of-type{break-before:auto;page-break-before:auto}
  .sheet>thead{display:table-header-group}
  .sheet>tfoot{display:table-footer-group}
  .sheet>thead>tr>td,.sheet>tbody>tr>td,.sheet>tfoot>tr>td{padding:0}
  .card{margin-bottom:0;border-width:0px}
  .card + .card{break-before:page;page-break-before:always}
  .card-head{border-bottom:0px solid var(--line)}
  table.calc{font-size:8pt;margin-bottom:4px}
  .fs-input{border:0!important;background:transparent!important;font-size:10pt;padding:0}
  .foot{font-size:7.5pt;padding-top:8px}
}
</style>
</head>
<body>
<div class="wrap">

<div class="panel no-print">
  <h1>NPS 2026 Basic Pay Fixation | <span class="badge bg-primary">Worker</span></h1>
  <?php if ($error): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>
  <form method="POST">
    <div class="field">
      <label for="months">Number of months</label>
      <select name="months" id="months" required>
        <option value="">— Select —</option>
        <option value="3" <?= $months === 3 ? 'selected' : '' ?> selected>3 Months</option>
        <option value="4" <?= $months === 4 ? 'selected' : '' ?>>4 Months</option>
      </select>
    </div>
    <div class="field">
      <label for="city">House rent area</label>
      <select name="city" id="city" class="form-select" disabled>
            <option value="other" <?= $city === 'other' ? 'selected' : '' ?>>Other City</option>
            <option value="dhaka" <?= $city === 'dhaka' ? 'selected' : '' ?>>Dhaka</option>
        </select>
    </div>
    <div class="field">
      <label for="factory_emp_id">Factory Emp ID <span class="hint">(optional – blank = all employees)</span></label>
      <input type="text" name="factory_emp_id" id="factory_emp_id" value="<?= e($empFilter) ?>"
             placeholder="e.g. 1024 or 1024, 1055" autocomplete="off">
    </div>
    <button type="submit" class="b-go">Calculate All Employees</button>
    <?php if ($report): ?><button type="button" class="b-print" onclick="window.print()">Print / Save PDF</button><?php endif; ?>
    <button type="button" class="b-reset" onclick="location.href=location.pathname">Reset</button>
    <a href="index.php" class="btn btn-success"><i class="fa fa-arrow-left"></i> Back</a>
  </form>
</div>

<?php if ($report): ?>
  <div class="stats no-print">
    <div class="stat"><b><?= e($months) ?></b>Months</div>
    <div class="stat"><b><?= e($valid) ?></b>Valid employees</div>
    <div class="stat"><b><?= e($invalid) ?></b>Invalid employees</div>
    <div class="stat"><b><?= e(count($report)) ?></b>Sections</div>
  </div>
  <?php if ($invalid): ?>
    <div class="alert warn no-print"><b>Warning:</b> <?= e($invalid) ?> employee(s) could not be calculated because their grade / current basic does not match the NPS 2015 scale. They appear in their section with the reason.</div>
  <?php endif; ?>

  <?php foreach ($report as $group): $sectionName = $group['section']; $sectionCode = $group['code']; $list = $group['list']; ?>
  <table class="sheet">
    <thead><tr><td><?= letterhead($sectionName, $sectionCode) ?></td></tr></thead>
    <tbody><tr><td>

      <?php foreach ($list as $i => $r): $emp = $r['employee']; ?>
      <div class="card">
        <div class="card-head">
          <div class="ref"><b>REF:</b> S.R.O. No. 348-AIN/2026, Date: 17-09-2026</div>
          <div class="subj"><b></b> PAY FIXATION AS PER NATIONAL PAY SCALE 2026 (with effect from 01-07-2026)</div>
        </div>
        <div class="card-body">
        <?php if (!$r['valid']): ?>
          <?= renderTable([
              ['1', 'Designation', e($emp['designation'] ?? '-'), false],
              ['2', 'Grade', e($emp['grade'] ?? '-'), false],
              ['3', 'Administrative Grade', e($emp['grade_administrative'] ?? '-'), false],
              ['4', 'Current Basic', e($emp['current_basic'] ?? '-'), false],
          ]) ?>
          <div class="bad"><b>Cannot calculate this employee:</b> <?= e($r['reason']) ?></div>
        <?php else: ?>
          <?= renderTable(payRows($r, $sectionName)) ?>

          <div class="sub-title">ARREAR CALCULATION</div>
          <?php if ($r['isLast']): ?>
            <div class="note">Current basic is the last slot of the NPS 2015 scale, so A = 0, B = 0 and OT = 0.</div>
          <?php endif; ?>
          <?= renderTable(arrearRows($r)) ?>
          <?php if ($r['hasAdmin']): ?>
            <div class="admin-note">
              Administrative Grade: <b>Grade <?= e($r['adminGn']) ?></b> |
              Benefit Grade: <b>Grade <?= e($r['benefitGn']) ?></b> |
              Benefit: <b><?= e($r['benefitPct']) ?>%</b>
            </div>
          <?php endif; ?>
        <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </td></tr></tbody>
    <tfoot><tr><td>
      <div class="foot">NPS 2026 Basic Pay Fixation — Section: <?= e($sectionName) ?> (<?= e($sectionCode) ?>) | Design &amp; Developed by ICT Division | BCIC</div>
    </td></tr></tfoot>
  </table>
  <?php endforeach; ?>
<?php endif; ?>

</div>

<script>
document.addEventListener('input', function (ev) {
  const inp = ev.target.closest('.fs-input');
  if (!inp) return;
  const card = inp.closest('.card');
  if (!card) return;
  const k = card.querySelector('.k-val');
  if (!k) return;

  const J = parseFloat(inp.value) || 0;
  const K = parseFloat(k.dataset.j) || 0;
  const I = parseFloat(k.dataset.h) || 0;
  k.textContent = Math.round(J + K - I).toLocaleString('en-US');
  inp.classList.toggle('edited', inp.value !== inp.dataset.default);
});
</script>
</body>
</html>