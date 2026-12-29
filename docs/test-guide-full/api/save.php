<?php

/**
 * دليل اختبار Xtreme CompanyCash — تخزين نتائج الاختبار في ملف JSON داخل المشروع.
 *
 * مفيش قاعدة بيانات. كل النتائج بتتخزن في:  api/data/results.json
 *
 * الطلبات (كلها على نفس الملف):
 *   GET  save.php?action=ping                  → اختبار إن الـ API شغال
 *   GET  save.php?action=load&tester=CODE      → تحميل نتائج مختبر
 *   POST save.php?action=save                  → حفظ تعديلات  { tester, patch, total }
 *   GET  save.php?action=all&token=TOKEN       → كل النتائج (للمطوّر)
 *
 * غيّر التوكن دة قبل الرفع:
 */
define('ADMIN_TOKEN', 'cc9827f657c5e056e59814af8719c453');

/* ------------------------------------------------------------------ */

define('DATA_DIR', __DIR__.'/data');
// الملف بامتداد .php وبيبدأ بسطر حماية، عشان لو حد فتحه من المتصفح
// مباشرةً ميقراش النتائج — حتى لو السيرفر مش بيحترم .htaccess
define('DATA_FILE', DATA_DIR.'/results.php');
define('GUARD', '<?php http_response_code(404); exit; ?>
');
define('MAX_BODY', 512000); // 500KB لكل طلب
define('MAX_PATCH_KEYS', 3000);
define('MAX_TESTER_KEYS', 5000);
define('MAX_TESTERS', 200);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function out($data, $code = 200)
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail($msg, $code = 400)
{
    out(['ok' => false, 'error' => $msg], $code);
}

/** تأمين مجلد البيانات: ينشئه ويمنع قراءته من المتصفح */
function ensure_dir()
{
    if (! is_dir(DATA_DIR)) {
        if (! @mkdir(DATA_DIR, 0775, true) && ! is_dir(DATA_DIR)) {
            fail('cannot create data dir', 500);
        }
    }
    $ht = DATA_DIR.'/.htaccess';
    if (! file_exists($ht)) {
        @file_put_contents($ht, "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
}

/** كود المختبر: حروف/أرقام لاتينية أو عربية، شرطة وشرطة سفلية، 40 حرف كحد أقصى */
function clean_tester($raw)
{
    $t = trim((string) $raw);
    $t = preg_replace('/[^\p{Arabic}A-Za-z0-9_\-. ]/u', '', $t);
    $t = preg_replace('/\s+/u', ' ', $t);
    $t = trim($t);
    if ($t === '') {
        return null;
    }
    if (mb_strlen($t, 'UTF-8') > 40) {
        $t = mb_substr($t, 0, 40, 'UTF-8');
    }

    return $t;
}

/** يشيل سطر الحماية من أول الملف ويرجّع الـ JSON الخام */
function strip_guard($raw)
{
    $raw = (string) $raw;
    if (substr($raw, 0, 5) === '<?php') {
        $p = strpos($raw, '?>');
        $raw = ($p === false) ? '' : substr($raw, $p + 2);
    }

    return ltrim($raw);
}

function read_store()
{
    if (! file_exists(DATA_FILE)) {
        return ['testers' => []];
    }
    $raw = strip_guard(@file_get_contents(DATA_FILE));
    if ($raw === '') {
        return ['testers' => []];
    }
    $d = json_decode($raw, true);
    if (! is_array($d) || ! isset($d['testers']) || ! is_array($d['testers'])) {
        return ['testers' => []];
    }

    return $d;
}

/**
 * قراءة + تعديل + كتابة تحت قفل حصري، عشان متصفحين مفتوحين
 * في نفس الوقت ميضيّعوش تعديلات بعض.
 */
function with_lock($modify)
{
    ensure_dir();
    $fh = @fopen(DATA_FILE, 'c+');
    if (! $fh) {
        fail('cannot open data file', 500);
    }
    if (! flock($fh, LOCK_EX)) {
        fclose($fh);
        fail('cannot lock data file', 500);
    }

    $raw = '';
    while (! feof($fh)) {
        $raw .= fread($fh, 8192);
    }
    $store = json_decode(strip_guard($raw), true);
    if (! is_array($store) || ! isset($store['testers']) || ! is_array($store['testers'])) {
        $store = ['testers' => []];
    }

    $result = $modify($store);

    $json = json_encode($store, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) {
        flock($fh, LOCK_UN);
        fclose($fh);
        fail('encode failed', 500);
    }

    rewind($fh);
    ftruncate($fh, 0);
    fwrite($fh, GUARD.$json);
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);

    return $result;
}

/* ------------------------------------------------------------------ */

$action = isset($_GET['action']) ? $_GET['action'] : '';

if ($action === 'ping') {
    out(['ok' => true, 'ping' => 'pong', 'time' => time()]);
}

if ($action === 'load') {
    $tester = clean_tester(isset($_GET['tester']) ? $_GET['tester'] : '');
    if ($tester === null) {
        fail('missing tester');
    }
    $store = read_store();
    $rec = isset($store['testers'][$tester]) ? $store['testers'][$tester] : null;
    out([
        'ok' => true,
        'tester' => $tester,
        'results' => ($rec && isset($rec['results']) && is_array($rec['results'])) ? $rec['results'] : new stdClass,
        'updated' => $rec && isset($rec['updated']) ? (int) $rec['updated'] : 0,
    ]);
}

if ($action === 'save') {
    if (strtoupper($_SERVER['REQUEST_METHOD']) !== 'POST') {
        fail('POST required', 405);
    }

    $len = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
    if ($len > MAX_BODY) {
        fail('payload too large', 413);
    }

    $body = file_get_contents('php://input', false, null, 0, MAX_BODY + 1);
    if ($body === false || strlen($body) > MAX_BODY) {
        fail('payload too large', 413);
    }

    $in = json_decode($body, true);
    if (! is_array($in)) {
        fail('invalid json');
    }

    $tester = clean_tester(isset($in['tester']) ? $in['tester'] : '');
    if ($tester === null) {
        fail('missing tester');
    }

    $patch = isset($in['patch']) && is_array($in['patch']) ? $in['patch'] : [];
    if (count($patch) > MAX_PATCH_KEYS) {
        fail('patch too large', 413);
    }

    // تنظيف التعديلات: المفاتيح زي  T3-7  والقيم  p/f/s  أو null للحذف
    $clean = [];
    foreach ($patch as $id => $val) {
        if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_\-]{1,40}$/', $id)) {
            continue;
        }
        if ($val === null || $val === '') {
            $clean[$id] = null;

            continue;
        }
        if (! is_string($val) || ! in_array($val, ['p', 'f', 's'], true)) {
            continue;
        }
        $clean[$id] = $val;
    }

    $total = isset($in['total']) ? max(0, min(100000, (int) $in['total'])) : 0;
    $wipe = ! empty($in['wipe']);
    $device = isset($in['device']) && is_string($in['device'])
                ? mb_substr(preg_replace('/[^\p{L}\p{N} _\-.()\/]/u', '', $in['device']), 0, 120, 'UTF-8')
                : '';

    $res = with_lock(function (&$store) use ($tester, $clean, $total, $wipe, $device) {
        if (! isset($store['testers'][$tester])) {
            if (count($store['testers']) >= MAX_TESTERS) {
                return ['ok' => false, 'error' => 'too many testers'];
            }
            $store['testers'][$tester] = [
                'results' => [],
                'created' => time(),
                'updated' => time(),
                'total' => 0,
                'device' => '',
            ];
        }
        $rec = &$store['testers'][$tester];
        if (! isset($rec['results']) || ! is_array($rec['results'])) {
            $rec['results'] = [];
        }

        if ($wipe) {
            $rec['results'] = [];
        }

        foreach ($clean as $id => $val) {
            if ($val === null) {
                unset($rec['results'][$id]);
            } else {
                if (! isset($rec['results'][$id]) && count($rec['results']) >= MAX_TESTER_KEYS) {
                    continue;
                }
                $rec['results'][$id] = $val;
            }
        }

        $rec['updated'] = time();
        if ($total) {
            $rec['total'] = $total;
        }
        if ($device) {
            $rec['device'] = $device;
        }

        return [
            'ok' => true,
            'tester' => $tester,
            'results' => $rec['results'] ? $rec['results'] : new stdClass,
            'updated' => $rec['updated'],
        ];
    });

    if (empty($res['ok'])) {
        fail(isset($res['error']) ? $res['error'] : 'save failed', 409);
    }
    out($res);
}

if ($action === 'all') {
    $token = isset($_GET['token']) ? (string) $_GET['token'] : '';
    if (! hash_equals(ADMIN_TOKEN, $token)) {
        fail('forbidden', 403);
    }
    $store = read_store();
    out(['ok' => true, 'testers' => $store['testers']]);
}

fail('unknown action', 404);
