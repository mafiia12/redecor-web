<?php
/*
 * Arabic installer for one Laravel + MySQL system on cPanel. The same file serves every company system: build.sh puts
 * the system's own settings (systems/<name>.php) in place of the marker below and names the result public/install.php.
 *
 * It works before the application does, so it uses no library and only syntax that PHP 7.2 understands: an old PHP
 * version then gets a clear message instead of a blank page. It never touches DNS, e-mail, other folders or a database
 * that holds another system's tables, and it only answers someone who can read a key file outside the web folder.
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
$inst_memory = ini_get('memory_limit'); // what the site itself will get
@set_time_limit(300);
@ini_set('memory_limit', '512M');

$system = null; /*SYSTEM*/

function inst_find_app($system)
{
    $candidates = array(dirname(__DIR__));
    for ($dir = dirname(__DIR__), $i = 0; $i < 4; $i++, $dir = dirname($dir)) {
        $candidates[] = $dir.'/'.$system['folder'];
    }
    foreach ($candidates as $path) {
        if (@is_file($path.'/bootstrap/app.php') && @is_file($path.'/artisan')) {
            return $path;
        }
    }

    return null;
}

$app = inst_find_app($system);
$lock = $app.'/storage/app/installed.lock';
$keyFile = $app.'/storage/app/install.key';
$release = $app && is_file($app.'/RELEASE.json') ? json_decode(file_get_contents($app.'/RELEASE.json'), true) : array();
$installed = $app && is_file($lock);

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

/* ---------- checks ---------- */

function inst_bytes($v)
{
    $v = trim((string) $v);
    $n = (float) $v;
    $u = strtolower(substr($v, -1));

    return $n * ($u === 'g' ? 1073741824 : ($u === 'm' ? 1048576 : ($u === 'k' ? 1024 : 1)));
}

function inst_checks($system, $app)
{
    $out = array();
    $add = function ($label, $ok, $detail, $fix, $must = true) use (&$out) {
        $out[] = array('label' => $label, 'ok' => (bool) $ok, 'detail' => (string) $detail, 'fix' => $ok ? '' : $fix, 'must' => $must);
    };
    $add('إصدار PHP', version_compare(PHP_VERSION, $system['php'], '>='), PHP_VERSION, 'من cPanel افتح MultiPHP Manager واختار PHP '.$system['php'].' أو أحدث للدومين ده بس.');
    $missing = array();
    foreach ($system['extensions'] as $e) {
        if (! extension_loaded($e)) {
            $missing[] = $e;
        }
    }
    $add('إضافات PHP', ! $missing, $missing ? 'ناقص: '.implode(', ', $missing) : count($system['extensions']).' إضافة موجودة', 'فعّلها من Select PHP Version أو اطلبها من الاستضافة.');
    $add('مجلد النظام', $app !== null, $app ? $app : '', 'فك الحزمة بحيث يبقى مجلد '.$system['folder'].' جنب public_html، مش جواه.');
    if ($app) {
        $bad = array();
        foreach (array('', '/storage', '/storage/app', '/storage/framework', '/storage/framework/views', '/storage/logs', '/bootstrap/cache') as $d) {
            if (! is_dir($app.$d)) {
                @mkdir($app.$d, 0755, true);
            }
            if (! is_writable($app.$d)) {
                $bad[] = $d === '' ? $system['folder'] : ltrim($d, '/');
            }
        }
        $add('صلاحيات الكتابة', ! $bad, $bad ? implode(', ', $bad) : 'تمام', 'غيّر صلاحيات المجلدات دي لـ755 من File Manager.');
        $free = @disk_free_space($app);
        $add('مساحة فاضية', $free === false || $free > $system['disk_mb'] * 1048576, $free === false ? 'غير معروفة' : round($free / 1048576).' MB', 'محتاجين '.$system['disk_mb'].' MB على الأقل.');
        $inside = strpos(str_replace('\\', '/', $app).'/', str_replace('\\', '/', __DIR__).'/') === 0;
        $add('ملفات النظام برّه مجلد الويب', ! $inside, $inside ? 'جوه مجلد الويب' : 'تمام', 'انقل مجلد '.$system['folder'].' برّه مجلد الدومين. وجوده جواه بيعرّض كلمات السر.');
    }
    foreach ($system['limits'] as $name => $need) {
        $have = $name === 'memory_limit' ? $GLOBALS['inst_memory'] : ini_get($name);
        $n = inst_bytes($have);
        $add('حد '.$name, $n <= 0 || $n >= inst_bytes($need), $have, 'ارفعه لـ'.$need.' من MultiPHP INI Editor للدومين ده.', false);
    }

    return $out;
}

/* ---------- small helpers ---------- */

function inst_json($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function inst_fail($message, $field = '')
{
    inst_json(array('ok' => false, 'message' => $message, 'field' => $field), 422);
}

function inst_post($name)
{
    return isset($_POST[$name]) && is_string($_POST[$name]) ? trim($_POST[$name]) : '';
}

function inst_https()
{
    if ((! empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || (isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443')) {
        return true;
    }

    // The same rule as the application: a proxy is believed only when it runs on this machine or its private network.
    return isset($_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['REMOTE_ADDR']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https'
        && ! filter_var($_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

/** Opens the database and refuses one that is too old, or that already belongs to something else. */
function inst_database($system)
{
    $host = inst_post('db_host') === '' ? 'localhost' : inst_post('db_host');
    $port = inst_post('db_port') === '' ? '3306' : inst_post('db_port');
    foreach (array('db_name' => 'اكتب اسم قاعدة البيانات.', 'db_user' => 'اكتب مستخدم قاعدة البيانات.') as $f => $m) {
        if (inst_post($f) === '') {
            inst_fail($m, $f);
        }
    }
    if (! preg_match('/^[A-Za-z0-9._:-]+$/', $host) || ! ctype_digit($port) || ! preg_match('/^[A-Za-z0-9_$-]+$/', inst_post('db_name'))) {
        inst_fail('راجع السيرفر والمنفذ واسم القاعدة: حروف إنجليزي وأرقام و _ بس.', 'db_name');
    }
    try {
        $pdo = new PDO('mysql:host='.$host.';port='.$port.';dbname='.inst_post('db_name').';charset=utf8mb4', inst_post('db_user'), isset($_POST['db_pass']) ? (string) $_POST['db_pass'] : '', array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8));
    } catch (Exception $e) {
        $code = (int) $e->getCode();
        inst_fail($code === 1045 ? 'المستخدم أو كلمة السر غلط.' : ($code === 1044 ? 'المستخدم ده مش مربوط بالقاعدة. من MySQL Databases ضيفه عليها بـALL PRIVILEGES.' : ($code === 1049 ? 'القاعدة دي مش موجودة. الاسم في cPanel بيبدأ باسم الحساب، زي: user_redecor.' : 'السيرفر مش بيرد. جرّب localhost أو 127.0.0.1.')), $code === 1049 ? 'db_name' : 'db_user');
    }
    $raw = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $maria = stripos($raw, 'mariadb') !== false;
    $version = preg_match('/(\d+\.\d+\.\d+)(?=[^\d]*mariadb)/i', $raw, $m) || preg_match('/(\d+\.\d+\.\d+)/', $raw, $m) ? $m[1] : '0';
    if (version_compare($version, $maria ? '10.6.0' : '8.0.0', '<')) {
        inst_fail('قاعدة البيانات '.($maria ? 'MariaDB ' : 'MySQL ').$version.' قديمة. المطلوب MySQL 8 أو MariaDB 10.6 أو أحدث.', 'db_host');
    }
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    if ($tables && array_diff($system['own_tables'], $tables)) {
        inst_fail('القاعدة دي فيها جداول نظام تاني ('.count($tables).' جدول). كل نظام له قاعدة لوحده. اعمل قاعدة جديدة فاضية.', 'db_name');
    }
    $rights = false;
    try {
        $pdo->exec('CREATE TABLE install_check (id INT)');
        $pdo->exec('DROP TABLE install_check');
        $rights = true;
    } catch (Exception $e) {
        inst_fail('المستخدم مالوش صلاحية إنشاء جداول. اديله ALL PRIVILEGES على القاعدة دي بس.', 'db_user');
    }

    return array('server' => ($maria ? 'MariaDB ' : 'MySQL ').$version, 'tables' => count($tables), 'host' => $host, 'port' => $port, 'rights' => $rights);
}

/** Fills .env.example with the answers and keeps its comments. */
function inst_write_env($app, $values)
{
    $text = is_file($app.'/.env.example') ? file_get_contents($app.'/.env.example') : '';
    foreach ($values as $name => $value) {
        $value = str_replace(array("\r", "\n"), '', (string) $value);
        $line = $name.'='.(preg_match('/^[A-Za-z0-9_.:\/@,+-]*$/', $value) ? $value : '"'.addcslashes($value, '\\"$').'"');
        $count = 0;
        $text = preg_replace_callback('/^'.preg_quote($name, '/').'=.*$/m', function () use ($line) {
            return $line;
        }, $text, 1, $count);
        if (! $count) {
            $text = rtrim($text)."\n".$line."\n";
        }
    }
    $tmp = $app.'/.env.new';
    if (@file_put_contents($tmp, $text) === false || ! @chmod($tmp, 0600) || ! @rename($tmp, $app.'/.env')) {
        inst_fail('مش قادر أكتب ملف .env في '.$app.'. راجع صلاحيات المجلد.');
    }
}

function inst_artisan($app, $command, $args)
{
    static $kernel = null;
    if ($kernel === null) {
        foreach (array('STDIN' => 'php://stdin', 'STDOUT' => 'php://output', 'STDERR' => 'php://stderr') as $name => $target) {
            if (! defined($name)) {
                define($name, fopen($target, $name === 'STDIN' ? 'r' : 'w'));
            }
        }
        // Packages register their commands only when they believe they run in a terminal.
        putenv('APP_RUNNING_IN_CONSOLE=true');
        $_ENV['APP_RUNNING_IN_CONSOLE'] = $_SERVER['APP_RUNNING_IN_CONSOLE'] = 'true';
        require $app.'/vendor/autoload.php';
        $laravel = require $app.'/bootstrap/app.php';
        $laravel->usePublicPath(__DIR__);
        $kernel = $laravel->make('Illuminate\\Contracts\\Console\\Kernel');
        $kernel->bootstrap();
        $laravel->setLocale('ar');
    }
    $code = $kernel->call($command, $args + array('--no-interaction' => true));

    return array($code, trim((string) $kernel->output()));
}

function inst_php_cli()
{
    $v = PHP_MAJOR_VERSION.PHP_MINOR_VERSION;
    foreach (array('/usr/local/bin/ea-php'.$v, '/opt/cpanel/ea-php'.$v.'/root/usr/bin/php', '/opt/alt/php'.$v.'/usr/bin/php', PHP_BINDIR.'/php') as $bin) {
        if (@is_file($bin)) {
            return $bin;
        }
    }

    return 'php';
}

function inst_steps($system, $mode)
{
    $steps = array();
    foreach ($system[$mode === 'update' ? 'update_steps' : 'steps'] as $i => $s) {
        if (isset($s['when']) && inst_post($s['when']) !== '1') {
            continue;
        }
        $steps[] = array('id' => $i, 'label' => $s['label'], 'repeat' => ! empty($s['repeat']));
    }

    return $steps;
}

/* ---------- requests ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = inst_post('do');
    if (! $app) {
        inst_fail('مجلد النظام مش موجود.');
    }
    $key = is_file($keyFile) ? trim((string) preg_replace('/[^a-f0-9]/', '', substr(strrchr(file_get_contents($keyFile), ':'), 1))) : '';
    if (strlen($key) < 20 || ! hash_equals($key, preg_replace('/[^a-f0-9]/', '', strtolower(inst_post('key'))))) {
        usleep(700000);
        inst_fail('مفتاح التثبيت مش مظبوط. هتلاقيه في الملف المكتوب فوق الخانة.', 'key');
    }
    $mode = $installed ? 'update' : 'install';
    foreach (inst_checks($system, $app) as $c) {
        if ($c['must'] && ! $c['ok']) {
            inst_fail($c['label'].': '.$c['fix']);
        }
    }

    if ($do === 'database') {
        if ($installed) {
            inst_fail('النظام متثبت بالفعل.');
        }
        $db = inst_database($system);
        inst_json(array('ok' => true, 'message' => 'الاتصال تمام: '.$db['server'].($db['tables'] ? '، وفيها جداول تثبيت سابق ماكملش.' : '، والقاعدة فاضية.')));
    }

    if ($do === 'start') {
        if (! $installed) {
            $db = inst_database($system);
            $url = rtrim(inst_post('url'), '/');
            if (! preg_match('#^https?://[a-z0-9.-]+(:\d+)?$#i', $url)) {
                inst_fail('عنوان الموقع لازم يبقى زي https://www.example.com من غير حاجة بعده.', 'url');
            }
            $admin = ! empty($system['admin']);
            if ($admin && $system['admin'] === 'email' && ! filter_var(inst_post('admin_email'), FILTER_VALIDATE_EMAIL)) {
                inst_fail('اكتب إيميل صحيح للمدير.', 'admin_email');
            }
            if ($admin && $system['admin'] === 'username' && ! preg_match('/^[A-Za-z0-9._-]{3,50}$/', inst_post('admin_email'))) {
                inst_fail('اسم المستخدم حروف إنجليزي وأرقام من غير مسافات.', 'admin_email');
            }
            if ($admin && strlen((string) (isset($_POST['admin_pass']) ? $_POST['admin_pass'] : '')) < $system['password_min']) {
                inst_fail('كلمة سر المدير '.$system['password_min'].' حرف أو أكتر.', 'admin_pass');
            }
            $https = stripos($url, 'https://') === 0;
            $values = array();
            foreach ($system['env'] as $name => $from) {
                $values[$name] = $from;
            }
            foreach ($system['fields'] as $f) {
                if (isset($f['env'])) {
                    $values[$f['env']] = isset($f['secret']) && isset($_POST[$f['name']]) ? (string) $_POST[$f['name']] : inst_post($f['name']);
                }
            }
            if (isset($system['env_from'])) {
                $values = call_user_func($system['env_from'], $values, function ($n) {
                    return inst_post($n);
                });
            }
            $values['APP_URL'] = $url;
            $values['DB_HOST'] = $db['host'];
            $values['DB_PORT'] = $db['port'];
            $values['DB_DATABASE'] = inst_post('db_name');
            $values['DB_USERNAME'] = inst_post('db_user');
            $values['DB_PASSWORD'] = isset($_POST['db_pass']) ? (string) $_POST['db_pass'] : '';
            $values['SESSION_SECURE_COOKIE'] = $https ? 'true' : 'false';
            // An interrupted install keeps its secrets, so nothing already stored becomes unreadable.
            $old = is_file($app.'/.env') ? file_get_contents($app.'/.env') : '';
            foreach ($system['secrets'] as $name => $kind) {
                $values[$name] = preg_match('/^'.$name.'="?([^"\r\n]{20,})"?\s*$/m', $old, $m) ? $m[1] : ($kind === 'laravel' ? 'base64:'.base64_encode(random_bytes(32)) : bin2hex(random_bytes(32)));
            }
            inst_write_env($app, $values);
        }
        // Prepared files of another version can stop the application from starting at all.
        foreach (array('/bootstrap/cache/*.php', '/bootstrap/cache/filament/*.php', '/bootstrap/cache/filament/*/*.php', '/storage/framework/views/*.php') as $pattern) {
            foreach (glob($app.$pattern) ?: array() as $f) {
                @unlink($f);
            }
        }
        inst_json(array('ok' => true, 'steps' => inst_steps($system, $mode)));
    }

    if ($do === 'step') {
        $steps = $system[$mode === 'update' ? 'update_steps' : 'steps'];
        $i = (int) inst_post('id');
        if (! isset($steps[$i])) {
            inst_fail('خطوة غير معروفة.');
        }
        $s = $steps[$i];
        $n = (int) inst_post('n');
        $args = array();
        foreach ($s['args'] as $k => $v) {
            $args[$k] = is_string($v) ? str_replace(array('{n}', '{admin_email}', '{admin_name}', '{admin_pass}'), array($n, inst_post('admin_email'), inst_post('admin_name'), isset($_POST['admin_pass']) ? (string) $_POST['admin_pass'] : ''), $v) : $v;
        }
        if (! empty($s['admin'])) {
            putenv('INSTALL_ADMIN_PASSWORD='.(isset($_POST['admin_pass']) ? $_POST['admin_pass'] : ''));
        }
        // A fatal error must still answer in words the person can act on.
        register_shutdown_function(function () {
            $e = error_get_last();
            if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true) && ! headers_sent()) {
                inst_json(array('ok' => false, 'message' => stripos($e['message'], 'memory') !== false ? 'الذاكرة خلصت. ارفع memory_limit لـ256M وكمّل.' : 'الخطوة وقفت: '.$e['message']), 500);
            }
        });
        ob_start();
        try {
            list($code, $output) = inst_artisan($app, $s['command'], $args);
        } catch (Throwable $e) {
            ob_end_clean();
            inst_json(array('ok' => false, 'message' => 'الخطوة وقفت: '.substr(preg_replace('/\(Connection:.*$/s', '', $e->getMessage()), 0, 300), 'detail' => basename($e->getFile()).':'.$e->getLine()), 500);
        }
        ob_end_clean();
        if ($code !== 0) {
            inst_json(array('ok' => false, 'message' => substr($output, 0, 600), 'field' => empty($s['admin']) ? '' : 'admin_pass'), 422);
        }
        $more = null;
        if (! empty($s['repeat']) && ($info = json_decode(substr($output, strpos($output, '{') ?: 0), true))) {
            $more = array('steps' => (int) $info['steps'], 'label' => isset($info['label']) ? $info['label'] : '');
        }
        inst_json(array('ok' => true, 'more' => $more));
    }

    if ($do === 'finish') {
        $url = preg_match('/^APP_URL="?([^"\r\n]+)/m', (string) @file_get_contents($app.'/.env'), $m) ? $m[1] : '';
        $state = array('system' => $system['id'], 'version' => isset($release['version']) ? $release['version'] : '', 'commit' => isset($release['commit']) ? $release['commit'] : '', 'url' => $url, 'at' => date('c'), 'mode' => $mode);
        if (! @file_put_contents($lock, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))) {
            inst_fail('مش قادر أكتب ملف القفل في storage/app.');
        }
        @chmod($lock, 0600);
        @unlink($keyFile);
        $gone = @unlink(__FILE__);
        // A second copy waits in the application's own public folder when the site runs from public_html.
        $copy = $app.'/public/install.php';
        if (realpath($copy) !== false) {
            @unlink($copy);
        }
        inst_json(array('ok' => true, 'removed' => $gone, 'cron' => '* * * * * '.inst_php_cli().' '.$app.'/artisan schedule:run >/dev/null 2>&1', 'login' => $url.$system['login'], 'url' => $url));
    }
    inst_fail('طلب غير معروف.');
}

if ($app && is_dir($app.'/storage/app') && ! is_file($keyFile)) {
    @file_put_contents($keyFile, 'install key: '.bin2hex(random_bytes(12))."\n");
    @chmod($keyFile, 0600);
}
$checks = inst_checks($system, $app);
$blocked = false;
foreach ($checks as $c) {
    $blocked = $blocked || ($c['must'] && ! $c['ok']);
}
$e = function ($v) {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};
$host = isset($_SERVER['HTTP_HOST']) ? preg_replace('/[^A-Za-z0-9.:-]/', '', $_SERVER['HTTP_HOST']) : '';
$here = (inst_https() ? 'https://' : 'http://').$host;
$input = function ($name, $label, $value = '', $type = 'text', $hint = '', $optional = false) use ($e) {
    return '<div class="f"><label for="i-'.$e($name).'">'.$e($label).($optional ? ' <small>اختياري</small>' : '').'</label><input id="i-'.$e($name).'" name="'.$e($name).'" type="'.$e($type).'" value="'.$e($value).'" dir="'.($name === 'admin_name' ? 'auto' : 'ltr').'" autocomplete="off" spellcheck="false">'.($hint ? '<p class="hint">'.$e($hint).'</p>' : '').'<p class="err" id="e-'.$e($name).'"></p></div>';
};
$groups = array();
foreach ($system['fields'] as $f) {
    $groups[$f['group']][] = $f;
}
?><!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?php echo ($installed ? 'تحديث ' : 'تثبيت ').$e($system['name']); ?></title>
<style>
:root{--ink:#26282b;--soft:#5c5f63;--line:#d5d6d2;--paper:#f3f3f1;--accent:<?php echo $e($system['accent']); ?>;--ok:#25683f;--bad:#a3261d}
*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:17px/1.8 "Segoe UI",Tahoma,Arial,sans-serif}
main{max-width:760px;margin:0 auto;padding:56px 22px 90px}h1{font-size:30px;line-height:1.4;margin:0 0 4px}h2{font-size:20px;margin:0 0 14px}p{margin:0}.soft{color:var(--soft)}
section{background:#fff;padding:26px 28px;margin-top:22px;border-radius:3px}
ul.checks{list-style:none;margin:0;padding:0}ul.checks li{display:grid;grid-template-columns:26px 1fr auto;gap:4px 10px;padding:9px 0;border-top:1px solid var(--line)}ul.checks li:first-child{border:0}
.mark{font-weight:700;color:var(--ok)}.no .mark{color:var(--bad)}.warn .mark{color:#8a6100}.fix{grid-column:2/-1;color:var(--bad)}.warn .fix{color:#8a6100}.val{unicode-bidi:plaintext;color:var(--soft);font-size:15px;max-width:300px;overflow-wrap:anywhere;text-align:left}
.g{display:grid;grid-template-columns:1fr 1fr;gap:18px 22px}.wide{grid-column:1/-1}@media(max-width:620px){.g{grid-template-columns:1fr}section{padding:22px 18px}ul.checks li{grid-template-columns:26px 1fr}.val{grid-column:2;text-align:right}}
label{display:block;font-weight:600;margin-bottom:5px}label small{font-weight:400;color:var(--soft)}input:not([type=checkbox]){width:100%;font:inherit;padding:10px 12px;border:1px solid #8d9095;border-radius:3px;background:#fff;color:inherit}input:focus-visible,button:focus-visible,a:focus-visible{outline:3px solid var(--accent);outline-offset:2px}[aria-invalid]{border-color:var(--bad)!important}
.hint{color:var(--soft);font-size:15px;margin-top:4px}.err{color:var(--bad);font-size:15px}.err:empty{display:none}.check{display:flex;gap:10px;align-items:flex-start}.check input{width:20px;height:20px;margin-top:6px}
button{font:inherit;font-weight:600;border:0;border-radius:3px;background:var(--ink);color:#fff;padding:13px 30px;cursor:pointer}button.second{background:none;color:var(--ink);box-shadow:inset 0 0 0 1px var(--ink);padding:9px 20px}button[disabled]{opacity:.5;cursor:default}
code,pre{font:15px/1.7 Consolas,Menlo,monospace;direction:ltr;unicode-bidi:isolate}pre{background:var(--paper);padding:12px 14px;margin:8px 0 0;overflow-x:auto;text-align:left;white-space:pre-wrap;overflow-wrap:anywhere}
.top{color:var(--bad);font-weight:600;margin-top:14px}.top:empty{display:none}ol.steps{list-style:none;margin:0;padding:0}ol.steps li{padding:8px 0;display:flex;gap:12px;color:var(--soft)}ol.steps li.now,ol.steps li.done{color:var(--ink)}ol.steps li::before{content:"○";width:20px}ol.steps li.now::before{content:"●";color:var(--accent)}ol.steps li.done::before{content:"✓";color:var(--ok)}ol.steps li.stop::before{content:"✕";color:var(--bad)}
[hidden]{display:none!important}.next li{margin-bottom:12px}
</style>
</head>
<body><main>
<h1><?php echo ($installed ? 'تحديث ' : 'تثبيت ').$e($system['name']); ?></h1>
<p class="soft"><?php echo $release ? 'نسخة '.$e($release['version']).($release['commit'] ? ' <code>'.$e(substr($release['commit'], 0, 7)).'</code>' : '') : ''; ?> المثبّت بيشتغل على النظام ده بس. مش بيلمس البريد ولا الـDNS ولا أي نظام أو قاعدة تانية.</p>

<section id="s-checks"><h2>فحص السيرفر</h2><ul class="checks"><?php foreach ($checks as $c) { ?>
<li class="<?php echo $c['ok'] ? '' : ($c['must'] ? 'no' : 'warn'); ?>"><span class="mark"><?php echo $c['ok'] ? '✓' : ($c['must'] ? '✕' : '!'); ?></span><span><?php echo $e($c['label']); ?></span><span class="val"><?php echo $e($c['detail']); ?></span><?php if ($c['fix']) { ?><span class="fix"><?php echo $e($c['fix']); ?></span><?php } ?></li><?php } ?></ul></section>
<?php if ($blocked) { ?>
<section><p>صلّح اللي عليه علامة ✕ وبعدين <a href="">حدّث الصفحة</a>.</p></section>
<?php } else { ?>
<form id="form" novalidate>
<section><h2>مفتاح التثبيت</h2>
<p class="soft">عشان نتأكد إنك صاحب الاستضافة، افتح الملف ده من File Manager وانسخ المفتاح اللي جواه:</p><pre><?php echo $e($keyFile); ?></pre>
<div style="margin-top:14px"><?php echo $input('key', 'المفتاح'); ?></div></section>
<?php if (! $installed) { ?>
<section><h2>قاعدة البيانات</h2><p class="soft" style="margin-bottom:16px">من cPanel، MySQL Databases: اعمل قاعدة جديدة ومستخدم جديد للنظام ده، واديله ALL PRIVILEGES عليها.</p>
<div class="g"><?php echo $input('db_name', 'اسم القاعدة').$input('db_user', 'المستخدم').$input('db_pass', 'كلمة سر المستخدم', '', 'password').$input('db_host', 'السيرفر', 'localhost', 'text', 'سيبها localhost في أغلب الاستضافات.'); ?>
<div class="wide"><button type="button" class="second" id="test">جرّب الاتصال</button> <span id="db-ok" role="status"></span></div></div></section>
<section><h2><?php echo empty($system['admin']) ? 'العنوان' : 'العنوان والمدير'; ?></h2><div class="g">
<?php echo '<div class="wide">'.$input('url', 'عنوان النظام', $here, 'url', inst_https() ? '' : 'العنوان http دلوقتي. فعّل AutoSSL وافتح الصفحة بـhttps الأول، عشان كلمات السر.').'</div>'
    .(empty($system['admin']) ? '' : $input('admin_name', 'اسم المدير').($system['admin'] === 'email' ? $input('admin_email', 'إيميل المدير', '', 'email') : $input('admin_email', 'اسم المستخدم للمدير')).'<div class="wide">'.$input('admin_pass', 'كلمة سر المدير', '', 'password', $system['password_hint']).'</div>'); ?></div></section>
<?php foreach ($groups as $title => $fields) { ?>
<section><h2><?php echo $e($title); ?></h2><div class="g"><?php foreach ($fields as $f) {
    if ($f['type'] === 'checkbox') {
        echo '<div class="wide"><label class="check"><input type="checkbox" name="'.$e($f['name']).'" value="1"'.(empty($f['default']) ? '' : ' checked').'><span>'.$e($f['label']).(isset($f['hint']) ? '<br><small>'.$e($f['hint']).'</small>' : '').'</span></label></div>';
    } else {
        echo (empty($f['wide']) ? '' : '<div class="wide">').$input($f['name'], $f['label'], isset($f['default']) ? $f['default'] : '', $f['type'], isset($f['hint']) ? $f['hint'] : '', ! empty($f['optional'])).(empty($f['wide']) ? '' : '</div>');
    }
} ?></div></section>
<?php } } else { ?>
<section><h2>هيحصل إيه</h2><p>النظام متثبت بالفعل. التحديث بياخد نسخة احتياطية من القاعدة الأول، وبعدين يضيف الجداول الجديدة ويجدد الملفات المؤقتة. البيانات والإعدادات زي ما هي.</p></section>
<?php } ?>
<section><button id="go"><?php echo $installed ? 'ابدأ التحديث' : 'ابدأ التثبيت'; ?></button><p class="top" id="top" role="alert"></p></section>
</form>
<section id="progress" hidden tabindex="-1"><h2>شغالين. سيب الصفحة مفتوحة</h2><ol class="steps" id="steps"></ol><p class="top" id="stop" role="alert"></p><button class="second" id="again" hidden style="margin-top:14px">كمّل من نفس الخطوة</button></section>
<section id="done" hidden tabindex="-1"><h2><?php echo $installed ? 'التحديث خلص' : 'التثبيت خلص'; ?></h2>
<ul class="checks" id="proof"></ul>
<ol class="next" style="padding-inline-start:22px;margin-top:20px">
<li id="n-remove" hidden><strong>امسح ملف <code>install.php</code> من مجلد الدومين دلوقتي.</strong> المثبّت اتقفل، بس الأحسن الملف مايفضلش.</li>
<li>من cPanel، Cron Jobs: ضيف السطر ده مرة واحدة. بيشغّل البريد والنسخ الاحتياطي:<pre id="cron"></pre></li>
<li>افتح النظام: <a id="login" href="" dir="ltr"></a></li>
<?php foreach (isset($system['after']) ? $system['after'] : array() as $line) { ?><li><?php echo $e($line); ?></li><?php } ?></ol></section>
<?php } ?>
</main>
<script>
(function () {
  var d = document, form = d.getElementById('form'); if (!form) { return; }
  var $ = function (i) { return d.getElementById(i); }, go = $('go'), steps = [], at = 0, n = 0;
  function send(data) {
    var body = new FormData(form); Object.keys(data).forEach(function (k) { body.set(k, data[k]); });
    return fetch(location.pathname, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) {
      try { return JSON.parse(t); } catch (e) { return { ok: false, message: 'السيرفر رد برسالة غير مفهومة. راجع Errors في cPanel. ' + t.replace(/<[^>]+>/g, ' ').trim().slice(0, 200) }; }
    }).catch(function () { return { ok: false, message: 'الاتصال اتقطع. راجع الإنترنت وكمّل.' }; });
  }
  function clear() { [].forEach.call(d.querySelectorAll('.err,#top'), function (p) { p.textContent = ''; }); [].forEach.call(d.querySelectorAll('[aria-invalid]'), function (i) { i.removeAttribute('aria-invalid'); }); }
  function refuse(r) {
    var i = r.field && form.elements[r.field], p = r.field && $('e-' + r.field);
    if (i && p) { p.textContent = r.message; i.setAttribute('aria-invalid', 'true'); i.focus(); } else { $('top').textContent = r.message; }
  }
  if ($('test')) { $('test').onclick = function () { clear(); $('db-ok').textContent = '...'; send({ 'do': 'database' }).then(function (r) { $('db-ok').textContent = r.ok ? r.message : ''; if (!r.ok) { refuse(r); } }); }; }
  form.onsubmit = function (e) {
    e.preventDefault(); if (go.disabled) { return; } clear(); go.disabled = true;
    send({ 'do': 'start' }).then(function (r) {
      go.disabled = false; if (!r.ok) { refuse(r); return; }
      steps = r.steps; $('steps').textContent = '';
      steps.forEach(function (s) { var li = d.createElement('li'), b = d.createElement('span'); b.textContent = s.label; li.appendChild(b); $('steps').appendChild(li); s.li = li; s.text = b; });
      form.hidden = true; $('s-checks').hidden = true; $('progress').hidden = false; $('progress').focus(); at = 0; n = 0; next();
    });
  };
  function next() {
    $('stop').textContent = ''; $('again').hidden = true;
    if (at >= steps.length) { finish(); return; }
    var s = steps[at]; s.li.className = 'now';
    send({ 'do': 'step', id: s.id, n: n }).then(function (r) {
      if (!r.ok) {
        s.li.className = 'stop';
        if (r.field) { form.hidden = false; $('progress').hidden = true; refuse(r); return; }
        $('stop').textContent = r.message + (r.detail ? ' (' + r.detail + ')' : ''); $('again').hidden = false; return;
      }
      if (r.more && n + 1 < r.more.steps) { n++; s.text.textContent = s.label + ' (' + n + ' من ' + r.more.steps + ')'; next(); return; }
      s.text.textContent = s.label; s.li.className = 'done'; at++; n = 0; next();
    });
  }
  $('again').onclick = next;
  function finish() {
    // Looked at from outside, the way a visitor would.
    var tests = <?php echo json_encode($system['proof'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    Promise.all(tests.map(function (t) {
      return fetch(t.path + (t.path.indexOf('?') < 0 ? '?' : '&') + 'check=' + Date.now(), { redirect: 'follow', credentials: 'omit' }).then(function (r) { return r.text().then(function (b) { return [r.status, b]; }); }, function () { return [0, '']; }).then(function (x) { t.code = x[0]; t.ok = t.expect.indexOf(x[0]) >= 0 && !(t.never && x[1].indexOf(t.never) >= 0) && !(t.has && x[1].indexOf(t.has) < 0); return t; });
    })).then(function (all) {
      all.forEach(function (t) { var li = d.createElement('li'); li.className = t.ok ? '' : 'no'; [['mark', t.ok ? '✓' : '✕'], ['', t.label], ['val', String(t.code)]].concat(t.ok ? [] : [['fix', t.fix]]).forEach(function (x) { var s = d.createElement('span'); s.className = x[0]; s.textContent = x[1]; li.appendChild(s); }); $('proof').appendChild(li); });
      if (!all[0].ok) { $('stop').textContent = all[0].fix; $('again').hidden = false; $('proof').textContent = ''; return; }
      send({ 'do': 'finish' }).then(function (r) {
        if (!r.ok) { $('stop').textContent = r.message; $('again').hidden = false; return; }
        $('cron').textContent = r.cron; $('login').textContent = r.login; $('login').href = r.login; $('n-remove').hidden = r.removed;
        $('progress').hidden = true; $('done').hidden = false; $('done').focus();
      });
    });
  }
})();
</script>
</body></html>
