<?php
/**
 * صفحة متابعة النتائج (للمطوّر).
 * الاستخدام:  https://رابط-الدليل/api/report.php?token=TOKEN
 */
define('ADMIN_TOKEN', 'cc9827f657c5e056e59814af8719c453');   // نفس التوكن اللي في save.php

$token = isset($_GET['token']) ? (string) $_GET['token'] : '';
if (! hash_equals(ADMIN_TOKEN, $token)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo '403 — التوكن غلط.';
    exit;
}

$file = __DIR__.'/data/results.php';
$store = ['testers' => []];
if (file_exists($file)) {
    $raw = (string) @file_get_contents($file);
    if (substr($raw, 0, 5) === '<?php') {
        $cut = strpos($raw, '?>');
        $raw = ($cut === false) ? '' : substr($raw, $cut + 2);
    }
    $d = json_decode(ltrim($raw), true);
    if (is_array($d) && isset($d['testers']) && is_array($d['testers'])) {
        $store = $d;
    }
}
$testers = $store['testers'];

// الأحدث أولاً
uasort($testers, function ($a, $b) {
    $x = isset($a['updated']) ? (int) $a['updated'] : 0;
    $y = isset($b['updated']) ? (int) $b['updated'] : 0;
    if ($x === $y) {
        return 0;
    }

    return ($y > $x) ? 1 : -1;
});

function e($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}
function ago($ts)
{
    if (! $ts) {
        return '—';
    }
    $d = time() - (int) $ts;
    if ($d < 60) {
        return 'الآن';
    }
    if ($d < 3600) {
        return intdiv($d, 60).' دقيقة';
    }
    if ($d < 86400) {
        return intdiv($d, 3600).' ساعة';
    }

    return intdiv($d, 86400).' يوم';
}

// تنزيل CSV
if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="companycash-full-qa-results.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['المختبر', 'الخطوة', 'الحالة', 'آخر تحديث']);
    $map = ['p' => 'نجح', 'f' => 'فشل', 's' => 'متخطّية'];
    foreach ($testers as $name => $rec) {
        $results = isset($rec['results']) && is_array($rec['results']) ? $rec['results'] : [];
        ksort($results, SORT_NATURAL);
        foreach ($results as $id => $v) {
            fputcsv($out, [$name, $id, isset($map[$v]) ? $map[$v] : $v,
                date('Y-m-d H:i', isset($rec['updated']) ? (int) $rec['updated'] : 0)]);
        }
    }
    fclose($out);
    exit;
}
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>متابعة نتائج اختبار Xtreme CompanyCash</title>
<style>
  :root{--ink:#17181c;--ink-2:#55596b;--ink-3:#8a8fa3;--line:#e5e7ee;--sheet:#fff;--bg:#f6f7fb;
        --ok:#18a058;--bad:#e5484d;--skip:#b0821c;--brand:#4f46e5}
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.6 system-ui,"Segoe UI",Tahoma,sans-serif}
  .wrap{max-width:1100px;margin:0 auto;padding:26px 16px 60px}
  h1{font-size:20px;margin:0 0 4px}
  .sub{color:var(--ink-3);font-size:13px;margin-bottom:22px}
  .card{background:var(--sheet);border:1px solid var(--line);border-radius:14px;padding:16px 18px;margin-bottom:14px}
  .head{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px}
  .name{font-weight:700;font-size:16px}
  .tag{font-size:12px;padding:3px 9px;border-radius:999px;border:1px solid var(--line);color:var(--ink-2)}
  .sp{flex:1}
  .bar{height:8px;border-radius:999px;background:var(--line);overflow:hidden;margin:8px 0 12px}
  .bar>i{display:block;height:100%;background:linear-gradient(90deg,var(--ok),var(--brand))}
  .nums{display:flex;gap:14px;flex-wrap:wrap;font-size:13px;color:var(--ink-2)}
  .nums b{font-variant-numeric:tabular-nums}
  .ok b{color:var(--ok)} .bad b{color:var(--bad)} .skip b{color:var(--skip)}
  .fails{margin-top:12px;padding-top:12px;border-top:1px dashed var(--line)}
  .fails .lbl{font-size:12px;color:var(--bad);font-weight:700;margin-bottom:6px}
  .chip{display:inline-block;font:12px/1.5 ui-monospace,Consolas,monospace;direction:ltr;
        background:#fdeaea;color:#b4282c;border-radius:6px;padding:2px 7px;margin:2px}
  .empty{color:var(--ink-3);text-align:center;padding:40px 0}
  a.btn{display:inline-block;text-decoration:none;font-size:13px;font-weight:600;color:var(--brand);
        border:1px solid var(--line);background:var(--sheet);padding:7px 14px;border-radius:999px}
  @media (prefers-color-scheme:dark){
    :root{--ink:#eceef5;--ink-2:#a8adc0;--ink-3:#787e93;--line:#2a2d3a;--sheet:#1b1d26;--bg:#12131a}
    .chip{background:#3a1f22;color:#ff9a9d}
  }
</style>
</head>
<body>
<div class="wrap">
  <h1>متابعة نتائج اختبار Xtreme CompanyCash</h1>
  <div class="sub">
    <?= count($testers) ?> مختبر ·
    <a class="btn" href="?token=<?= e($token) ?>&amp;csv=1">تنزيل CSV</a>
  </div>

<?php if (! $testers) { ?>
  <div class="card"><div class="empty">لسه مفيش نتائج محفوظة.</div></div>
<?php } ?>

<?php foreach ($testers as $name => $rec) {
    $results = isset($rec['results']) && is_array($rec['results']) ? $rec['results'] : [];
    $pass = $fail = $skip = 0;
    $failIds = [];
    foreach ($results as $id => $v) {
        if ($v === 'p') {
            $pass++;
        } elseif ($v === 'f') {
            $fail++;
            $failIds[] = $id;
        } elseif ($v === 's') {
            $skip++;
        }
    }
    $done = count($results);
    $total = isset($rec['total']) ? (int) $rec['total'] : 0;
    $pc = $total ? min(100, round($done / $total * 100)) : 0;
    natsort($failIds);
    ?>
  <div class="card">
    <div class="head">
      <span class="name"><?= e($name) ?></span>
      <?php if ($fail) { ?><span class="tag" style="border-color:var(--bad);color:var(--bad)"><?= $fail ?> فشل</span><?php } ?>
      <span class="sp"></span>
      <span class="tag">آخر تحديث: <?= e(ago(isset($rec['updated']) ? $rec['updated'] : 0)) ?></span>
      <?php if (! empty($rec['device'])) { ?><span class="tag"><?= e($rec['device']) ?></span><?php } ?>
    </div>
    <div class="bar"><i style="width:<?= $pc ?>%"></i></div>
    <div class="nums">
      <span><b><?= $done ?></b><?= $total ? ' / '.$total : '' ?> خطوة مُعلَّمة<?= $total ? ' ('.$pc.'%)' : '' ?></span>
      <span class="ok">نجح <b><?= $pass ?></b></span>
      <span class="bad">فشل <b><?= $fail ?></b></span>
      <span class="skip">متخطّية <b><?= $skip ?></b></span>
    </div>
    <?php if ($failIds) { ?>
    <div class="fails">
      <div class="lbl">الخطوات اللي فشلت</div>
      <?php foreach ($failIds as $id) { ?><span class="chip"><?= e($id) ?></span><?php } ?>
    </div>
    <?php } ?>
  </div>
<?php } ?>
</div>
</body>
</html>
