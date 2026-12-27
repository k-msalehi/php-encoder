<?php
declare(strict_types=1);

/**
 * End-to-end test for the PYP Encoder UI.
 *
 *   php tests/e2e.php
 *
 * Starts the app with a temporary data directory and source root, drives the real UI over HTTP
 * (login, projects, source tree, encoding, licenses/domains, uploads), runs encoded builds with
 * the PYP loader (CLI + HTTP activation + WordPress-style plugin) and checks licence enforcement.
 */

$appRoot = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/pyp-ui-e2e-' . bin2hex(random_bytes(4));
$dataDir = "$tmp/data";
$srcRoot = "$tmp/src";
$cookieJar = "$tmp/cookies.txt";
@mkdir($dataDir, 0700, true);
@mkdir($srcRoot, 0700, true);
@mkdir("$tmp/home", 0700, true);
$procs = [];
$fails = 0;
$passes = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $fails, $passes;
    if ($ok) {
        $passes++;
        echo "  ok   $name\n";
    } else {
        $fails++;
        echo "  FAIL $name" . ($detail === '' ? '' : "\n         " . str_replace("\n", "\n         ", $detail)) . "\n";
    }
}

function free_port(): int
{
    $s = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $name = stream_socket_get_name($s, false);
    fclose($s);
    return (int)substr((string)$name, strrpos((string)$name, ':') + 1);
}

function start_server(string $docroot, array $env, ?int $port = null): array
{
    global $tmp, $procs;
    $port = $port ?? free_port();
    $log = "$tmp/server-$port.log";
    $cmd = [PHP_BINARY, '-d', 'error_reporting=E_ALL', '-d', 'display_errors=1', '-S', "127.0.0.1:$port", '-t', $docroot];
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $pipes, null, $env + getenv());
    $procs[] = $proc;
    for ($i = 0; $i < 80; $i++) {
        $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
        if ($fp) {
            fclose($fp);
            return ['port' => $port, 'url' => "http://127.0.0.1:$port", 'log' => $log, 'proc' => $proc];
        }
        usleep(50000);
    }
    throw new RuntimeException("server on port $port did not start: " . @file_get_contents($log));
}

function stop_all(): void
{
    global $procs;
    foreach ($procs as $p) {
        if (is_resource($p)) {
            $pid = proc_get_status($p)['pid'];
            proc_terminate($p);
            @posix_kill((int)$pid, 9);
            proc_close($p);
        }
    }
    $procs = [];
}

function http(string $method, string $url, mixed $body = null, array $headers = []): array
{
    global $cookieJar;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
    }
    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return ['status' => 0, 'headers' => [], 'body' => '', 'error' => $err];
    }
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hsize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $head = substr((string)$raw, 0, $hsize);
    $respBody = substr((string)$raw, $hsize);
    $parsed = [];
    foreach (preg_split('/\r\n|\n|\r/', $head) as $line) {
        if (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $parsed[strtolower(trim($k))] = trim($v);
        }
    }
    return ['status' => $status, 'headers' => $parsed, 'body' => $respBody, 'error' => ''];
}

function csrf(string $html): string
{
    return preg_match('/name="_token" value="([^"]+)"/', $html, $m) ? html_entity_decode($m[1]) : '';
}

function run_php(array $args, array $env = [], ?string $cwd = null): array
{
    global $tmp;
    $baseEnv = getenv();
    unset($baseEnv['PYP_LICENSE'], $baseEnv['PYP_DOMAIN'], $baseEnv['PYP_CACHE_DIR'], $baseEnv['TEST_PYP_KEY'], $baseEnv['PYP_ACTIVATION_TOKEN']);
    $proc = proc_open(array_merge([PHP_BINARY, '-d', 'error_reporting=E_ALL', '-d', 'display_errors=stderr'], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd ?? "$tmp/home", $env + $baseEnv);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['out' => trim((string)$out), 'err' => trim((string)$err), 'code' => proc_close($proc)];
}

function write_file(string $path, string $content): void
{
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0700, true);
    }
    file_put_contents($path, $content);
}

function make_zip(string $zipPath, array $entries): void
{
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException("cannot create $zipPath");
    }
    foreach ($entries as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();
}

function extract_zip(string $zipPath, string $dest): void
{
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        throw new RuntimeException("cannot open $zipPath");
    }
    $zip->extractTo($dest);
    $zip->close();
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        @unlink($dir);
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

function build_meta_from_redirect(string $dataDir, array $response): array
{
    return json_decode((string)file_get_contents("$dataDir/builds/" . build_id_from_redirect($response) . '/meta.json'), true) ?: [];
}

function build_id_from_redirect(array $response): string
{
    return preg_match('/[?&]id=([A-Za-z0-9-]+)/', $response['headers']['location'] ?? '', $m) ? $m[1] : '';
}

// ---------------------------------------------------------------------------
// Fixtures
// ---------------------------------------------------------------------------

$sampleDir = "$srcRoot/sample-app";
write_file("$sampleDir/index.php", <<<'PHP'
<?php
require __DIR__ . '/lib/calc.php';
$xml = \Pyp\Loader::read(__DIR__ . '/config/menu.xml');
echo json_encode([
    'sum' => e2e_add(2, 3),
    'xml' => trim($xml),
    'file' => basename(__FILE__),
    'dir' => basename(__DIR__),
]);
PHP
);
write_file("$sampleDir/lib/calc.php", <<<'PHP'
<?php
function e2e_add(int $a, int $b): int
{
    $result = $a + $b;
    return $result;
}
PHP
);
write_file("$sampleDir/config/menu.xml", "<menu><item>Hello</item></menu>\n");
write_file("$sampleDir/assets/style.css", "body { color: #123; }\n");
write_file("$sampleDir/readme.txt", "Sample app readme\n");
write_file("$sampleDir/tests/ignored.php", "<?php echo 'should not be selected';\n");
write_file("$sampleDir/pyp.project.json", '{"secret":"do-not-ship"}');

$wpDir = "$srcRoot/wp-plugin";
write_file("$wpDir/wp-plugin.php", <<<'PHP'
<?php
/**
 * Plugin Name: E2E Protected Plugin
 * Description: Fixture plugin for the encoder end-to-end test.
 * Version: 2.3.4
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: E2E
 * License: GPL-2.0-or-later
 * Text Domain: wp-plugin
 *
 * @package E2E
 */

defined( 'ABSPATH' ) || exit;

define( 'E2E_PLUGIN_VERSION', '2.3.4' );
define( 'E2E_PLUGIN_FILE', __FILE__ );
define( 'E2E_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );

require_once E2E_PLUGIN_PATH . 'includes/functions.php';

register_activation_hook( __FILE__, 'e2e_plugin_activate' );
register_deactivation_hook( __FILE__, 'e2e_plugin_deactivate' );
add_action( 'plugins_loaded', 'e2e_plugin_boot' );
PHP
);
write_file("$wpDir/includes/functions.php", <<<'PHP'
<?php
function e2e_plugin_hello( $name ) {
    $greeting = 'Hello, ' . $name;
    return $greeting;
}
class E2E_Plugin_Test {
    public function value() {
        $x = 41;
        return $x + 1;
    }
}
function e2e_plugin_activate() {}
function e2e_plugin_deactivate() {}
function e2e_plugin_boot() {}
PHP
);
write_file("$wpDir/uninstall.php", "<?php\ndefined('WP_UNINSTALL_PLUGIN') || exit;\nfunction e2e_plugin_uninstall() { \$drop = true; return \$drop; }\n");
write_file("$wpDir/templates/notice.php", "<?php \$text = 'notice'; echo strtoupper(\$text); ?>\n");
write_file("$wpDir/assets/app.js", "console.log('asset');\n");
write_file("$wpDir/readme.txt", "=== E2E Protected Plugin ===\nStable tag: 2.3.4\n");
write_file("$wpDir/pyp.project.json", '{"secret":"must-not-be-copied"}');

$flatZip = "$tmp/flat-app.zip";
make_zip($flatZip, [
    'flat-app/index.php' => "<?php require __DIR__ . '/lib/util.php'; echo 'flat-' . flat_value();\n",
    'flat-app/lib/util.php' => "<?php function flat_value() { \$v = 'ok'; return \$v; }\n",
    'flat-app/assets/site.css' => "body{}\n",
]);
$evilZip = "$tmp/evil.zip";
make_zip($evilZip, ['../evil.php' => "<?php echo 'bad';\n", 'ok.php' => "<?php echo 'ok';\n"]);

// Harness that loads the plugin like WordPress does (only the functions used at load time).
$harness = "$tmp/wp-harness.php";
write_file($harness, <<<'PHP'
<?php
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');
define('ABSPATH', __DIR__ . '/');
$GLOBALS['e2e_hooks'] = [];
function plugin_dir_path($f) { return rtrim(dirname($f), '/') . '/'; }
function plugin_dir_url($f) { return 'https://allowed.test/plugins/' . basename(dirname($f)) . '/'; }
function register_activation_hook($f, $cb) { $GLOBALS['e2e_hooks'][] = ['activation', is_array($cb) ? implode('::', $cb) : $cb]; }
function register_deactivation_hook($f, $cb) { $GLOBALS['e2e_hooks'][] = ['deactivation', is_array($cb) ? implode('::', $cb) : $cb]; }
function add_action($h, $cb, $p = 10, $a = 1) { $GLOBALS['e2e_hooks'][] = [$h, is_array($cb) ? implode('::', $cb) : $cb]; }
require $argv[1];
echo json_encode([
    'version' => defined('E2E_PLUGIN_VERSION') ? E2E_PLUGIN_VERSION : null,
    'file' => defined('E2E_PLUGIN_FILE') ? basename(E2E_PLUGIN_FILE) : null,
    'path' => defined('E2E_PLUGIN_PATH') ? basename(rtrim(E2E_PLUGIN_PATH, '/')) : null,
    'hello' => function_exists('e2e_plugin_hello') ? e2e_plugin_hello('World') : null,
    'class' => class_exists('E2E_Plugin_Test') ? (new E2E_Plugin_Test())->value() : null,
    'hooks' => $GLOBALS['e2e_hooks'],
]);
PHP
);

// WordPress header parser (same regex as WordPress get_file_data()).
function wp_plugin_headers(string $file): array
{
    $data = (string)file_get_contents($file, false, null, 0, 8192);
    $data = str_replace("\r", "\n", $data);
    $want = ['Name' => 'Plugin Name', 'Version' => 'Version', 'TextDomain' => 'Text Domain', 'RequiresPHP' => 'Requires PHP'];
    $out = [];
    foreach ($want as $k => $label) {
        $out[$k] = preg_match('/^(?:[ \t]*<\?(?:php)?)?[ \t\/*#@]*' . preg_quote($label, '/') . ':(.*)$/mi', $data, $m) ? trim($m[1]) : '';
    }
    return $out;
}

// ---------------------------------------------------------------------------
// Start the app
// ---------------------------------------------------------------------------

$adminPassword = 'E2eTestPassword!23';
$appPort = free_port();
$base = "http://127.0.0.1:$appPort";
$app = start_server("$appRoot/public", [
    'ENCODER_DATA_DIR' => $dataDir,
    'ENCODER_SOURCE_ROOTS' => $srcRoot,
    'ENCODER_BASE_URL' => $base,
    'ENCODER_ADMIN_USER' => 'admin',
    'ENCODER_ADMIN_PASSWORD' => $adminPassword,
    'PYP_RATE_LIMIT' => '0',
], $appPort);

try {
    echo "== Authentication ==\n";
    $r = http('GET', "$base/?page=projects");
    check('unauthenticated request redirects to login', $r['status'] === 303 && str_contains($r['headers']['location'] ?? '', 'page=login'), json_encode($r['headers']));
    $r = http('POST', "$base/?page=login", 'username=admin&password=' . urlencode($adminPassword));
    check('POST without CSRF token is rejected', $r['status'] === 400, 'status ' . $r['status']);

    $r = http('GET', "$base/?page=login");
    $token = csrf($r['body']);
    check('login page renders with a CSRF token', $r['status'] === 200 && strlen($token) === 64);
    $r = http('POST', "$base/?page=login", http_build_query(['_token' => $token, 'username' => 'admin', 'password' => 'wrong-password']));
    check('wrong password is refused', $r['status'] === 200 && str_contains($r['body'], 'Wrong username or password.'));
    $r = http('POST', "$base/?page=login", http_build_query(['_token' => csrf($r['body']), 'username' => 'admin', 'password' => $adminPassword]));
    check('correct login redirects back to the requested page', $r['status'] === 303 && ($r['headers']['location'] ?? '') === '/?page=projects', json_encode($r['headers']));

    $r = http('GET', "$base/?page=dashboard");
    $token = csrf($r['body']);
    check('dashboard renders after login', $r['status'] === 200 && str_contains($r['body'], 'Dashboard') && $token !== '');
    check('built-in endpoint URL shown on dashboard', str_contains($r['body'], "$base/license-api.php"));
    $authedToken = $token;

    echo "== Projects ==\n";
    $cfg = json_decode((string)@file_get_contents("$dataDir/config.json"), true);
    check('admin provisioned from environment', is_array($cfg) && !empty($cfg['password_hash']) && ($cfg['username'] ?? '') === 'admin');
    $r = http('GET', "$base/?page=projects");
    check('no projects exist yet', (glob("$dataDir/projects/*.json") ?: []) === [] && str_contains($r['body'], 'No projects yet'));

    $r = http('POST', "$base/?page=projects", http_build_query(['_token' => $authedToken, 'action' => 'create', 'name' => 'E2E App']));
    check('create project redirects', $r['status'] === 303 && ($r['headers']['location'] ?? '') === '?page=projects', json_encode($r['headers']));
    $files = array_values(array_filter(glob("$dataDir/projects/*.json") ?: [], static fn($f) => !str_ends_with($f, '.meta.json')));
    check('project file was written', count($files) === 1, implode("\n", $files));
    $id1 = basename($files[0], '.json');
    $pj = json_decode((string)file_get_contents($files[0]), true);
    check('project has the pyp.project.json fields', isset($pj['project'], $pj['name'], $pj['secret'], $pj['sign_public'], $pj['sign_secret']) && $pj['name'] === 'E2E App');
    check('project keys are valid and belong together', strlen(base64_decode($pj['secret'], true)) === 32
        && sodium_crypto_sign_publickey_from_secretkey(base64_decode($pj['sign_secret'], true)) === base64_decode($pj['sign_public'], true));
    check('project file is private (0600)', (fileperms($files[0]) & 0777) === 0600, decoct(fileperms($files[0]) & 0777));
    $store = json_decode((string)file_get_contents("$dataDir/licenses.json"), true);
    check('project registered with built-in license store', ($store['projects'][$id1]['sign_secret'] ?? '') === $pj['sign_secret'] && ($store['projects'][$id1]['secret'] ?? '') === $pj['secret']);

    // Import a project from pasted JSON (generated the way pyp init does).
    $kp = sodium_crypto_sign_keypair();
    $import = [
        'project' => 'prj_' . bin2hex(random_bytes(6)),
        'name' => 'Imported Project',
        'secret' => base64_encode(random_bytes(32)),
        'sign_public' => base64_encode(sodium_crypto_sign_publickey($kp)),
        'sign_secret' => base64_encode(sodium_crypto_sign_secretkey($kp)),
    ];
    $r = http('POST', "$base/?page=projects", http_build_query(['_token' => $authedToken, 'action' => 'import', 'project_json' => json_encode($import)]));
    check('import project redirects', $r['status'] === 303);
    check('imported project file matches', is_file("$dataDir/projects/{$import['project']}.json")
        && json_decode((string)file_get_contents("$dataDir/projects/{$import['project']}.json"), true)['secret'] === $import['secret']);
    $r = http('POST', "$base/?page=projects", http_build_query(['_token' => $authedToken, 'action' => 'import', 'project_json' => json_encode($import)]));
    $r = http('GET', "$base/?page=projects");
    check('duplicate import is refused', str_contains($r['body'], 'already exists'));
    $bad = $import;
    $bad['project'] = 'prj_badbadbadbad';
    $bad['sign_public'] = base64_encode(random_bytes(32));
    http('POST', "$base/?page=projects", http_build_query(['_token' => $authedToken, 'action' => 'import', 'project_json' => json_encode($bad)]));
    check('mismatched signing keys are rejected', !is_file("$dataDir/projects/prj_badbadbadbad.json"));

    $r = http('GET', "$base/?page=projects&download=$id1");
    $exported = json_decode($r['body'], true);
    check('project JSON download works', $r['status'] === 200 && str_contains($r['headers']['content-disposition'] ?? '', 'pyp.project.json')
        && ($exported['secret'] ?? '') === $pj['secret'] && ($exported['sign_secret'] ?? '') === $pj['sign_secret']);

    echo "== Source selection & encoding ==\n";
    $r = http('GET', "$base/?page=encode&source_path=" . urlencode('/etc'));
    check('source folder outside allowed roots is refused', $r['status'] === 200 && str_contains($r['body'], 'outside the allowed source folders'));
    $r = http('GET', "$base/?page=encode&source_path=" . urlencode($sampleDir) . "&project=$id1");
    check('source tree loads for allowed folder', $r['status'] === 200 && str_contains($r['body'], 'Files to encode') && str_contains($r['body'], 'name="sel[]" value="index.php"'));
    check('tree lists nested PHP and data files', str_contains($r['body'], 'value="lib/calc.php"') && str_contains($r['body'], 'value="config/menu.xml"'));
    $r = http('GET', "$base/?page=encode&browse=" . urlencode($srcRoot));
    check('folder browser lists allowed directories', $r['status'] === 200 && str_contains($r['body'], 'sample-app') && str_contains($r['body'], 'wp-plugin'));
    $r = http('GET', "$base/?page=encode&browse=" . urlencode('/etc'));
    check('folder browser falls back for paths outside roots', $r['status'] === 200 && !str_contains($r['body'], 'passwd'));

    $encodeData = [
        '_token' => $authedToken, 'action' => 'encode', 'source_type' => 'server', 'source_path' => $sampleDir,
        'project_id' => $id1, 'license_url' => "$base/license-api.php", 'product' => 'E2E App',
        'php_ext' => 'php,phtml,inc', 'data_ext' => 'xml', 'exclude' => '', 'obfuscate' => '1',
        'zip_folder' => 'sample-app', 'grace' => '259200', 'loader_dir' => 'pyp',
        'sel' => ['index.php', 'lib/calc.php', 'assets/style.css', 'config/menu.xml'],
    ];
    $r = http('POST', "$base/?page=encode", http_build_query($encodeData));
    check('encode redirects to the build page', $r['status'] === 303 && str_starts_with($r['headers']['location'] ?? '', '?page=build&id='), ($r['body'] ?? '') . json_encode($r['headers']));
    $buildId = build_id_from_redirect($r);
    $meta = build_meta_from_redirect($dataDir, $r);
    check('build stats: 2 PHP, 1 data, 1 copied', ($meta['stats'] ?? null) === ['php' => 2, 'data' => 1, 'copied' => 1, 'skipped' => 0], json_encode($meta['stats'] ?? null));
    check('build metadata records license URL and folder', ($meta['server_url'] ?? '') === "$base/license-api.php" && ($meta['zip_folder'] ?? '') === 'sample-app');
    check('unselected files are not in the build', !is_file("$dataDir/builds/$buildId/files/tests/ignored.php") && !is_file("$dataDir/builds/$buildId/files/readme.txt"));
    check('selected PYP PHP file uses the encrypted stub', str_contains((string)file_get_contents("$dataDir/builds/$buildId/files/index.php"), '__halt_compiler();') && str_contains((string)file_get_contents("$dataDir/builds/$buildId/files/index.php"), '/pyp/pyp-loader.php'));
    check('data file is encrypted (no plaintext XML)', !str_contains((string)file_get_contents("$dataDir/builds/$buildId/files/config/menu.xml"), '<menu>'));
    check('loader directory was created', is_file("$dataDir/builds/$buildId/files/pyp/pyp-loader.php") && is_file("$dataDir/builds/$buildId/files/pyp/activate.php") && is_file("$dataDir/builds/$buildId/files/pyp/pyp-config.php"));
    $config = include "$dataDir/builds/$buildId/files/pyp/pyp-config.php";
    check('pyp-config has server url + public key and no secret', ($config['server']['url'] ?? '') === "$base/license-api.php" && ($config['server']['pk'] ?? '') === $pj['sign_public'] && !str_contains((string)file_get_contents("$dataDir/builds/$buildId/files/pyp/pyp-config.php"), $pj['secret']));

    $r = http('GET', "$base/?page=build&id=$buildId");
    check('build page shows summary', $r['status'] === 200 && str_contains($r['body'], 'Build complete') && str_contains($r['body'], 'PHP files encrypted'));
    $r = http('GET', "$base/?page=builds&download=$buildId");
    $zipPath = "$tmp/build-$buildId.zip";
    file_put_contents($zipPath, $r['body']);
    check('build ZIP download works', $r['status'] === 200 && ($r['headers']['content-type'] ?? '') === 'application/zip' && is_file($zipPath));
    $zip = new ZipArchive();
    $zip->open($zipPath);
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    $zip->close();
    sort($names);
    check('ZIP has top-level folder and expected files', in_array('sample-app/index.php', $names, true) && in_array('sample-app/lib/calc.php', $names, true)
        && in_array('sample-app/pyp/pyp-loader.php', $names, true) && in_array('sample-app/assets/style.css', $names, true)
        && !in_array('sample-app/tests/ignored.php', $names, true), implode(', ', $names));
    extract_zip($zipPath, "$tmp/www");
    check('encoded app extracted for runtime tests', is_file("$tmp/www/sample-app/index.php"));

    echo "== Licenses & allowed domains ==\n";
    $r = http('GET', "$base/?page=license&action=new&project=$id1");
    check('new license form renders', $r['status'] === 200 && str_contains($r['body'], 'New license') && str_contains($r['body'], 'Allowed domains'));
    $r = http('GET', "$base/?page=licenses");
    check('licenses page shows the built-in endpoint', str_contains($r['body'], "$base/license-api.php"));

    $licensePost = [
        '_token' => $authedToken, 'action' => 'create', 'project' => $id1, 'customer' => 'E2E Customer',
        'email' => 'customer@example.com', 'type' => 'regular',
        'domains' => "allowed.test\n*.allowed.test\n127.0.0.1", 'ips' => '', 'macs' => '', 'paths' => '',
        'ttl' => '0', 'message' => 'Please contact support.', 'note' => 'Order 42', 'cli' => '1',
    ];
    $r = http('POST', "$base/?page=license", http_build_query($licensePost));
    check('create license redirects to the license page', $r['status'] === 303 && str_starts_with($r['headers']['location'] ?? '', '?page=license&id=PYP-'), json_encode($r['headers']));
    $key = '';
    if (preg_match('/id=(PYP-[A-Z0-9-]+)/', $r['headers']['location'] ?? '', $m)) {
        $key = $m[1];
    }
    $store = json_decode((string)file_get_contents("$dataDir/licenses.json"), true);
    $lic = $store['licenses'][$key] ?? null;
    check('license stored with domains and fields', is_array($lic) && $lic['domains'] === ['allowed.test', '*.allowed.test', '127.0.0.1'] && $lic['ttl'] === 0 && $lic['cli'] === true && $lic['customer'] === 'E2E Customer' && $lic['message'] === 'Please contact support.', json_encode($lic));
    file_put_contents("$tmp/license-key.txt", $key);

    $r = http('GET', "$base/?page=license&id=$key");
    check('license page shows domains with remove forms', $r['status'] === 200 && str_contains($r['body'], 'Allowed domains') && substr_count($r['body'], 'value="domain_remove"') === 3 && str_contains($r['body'], 'value="allowed.test"'));
    $r = http('POST', "$base/?page=license&id=$key", http_build_query(['_token' => $authedToken, 'action' => 'domain_add', 'domain' => 'Extra.Test']));
    check('adding a domain redirects to #domains', $r['status'] === 303 && str_ends_with($r['headers']['location'] ?? '', '#domains'));
    $store = json_decode((string)file_get_contents("$dataDir/licenses.json"), true);
    check('domain added (normalized lowercase)', in_array('extra.test', $store['licenses'][$key]['domains'], true));
    $r = http('POST', "$base/?page=license&id=$key", http_build_query(['_token' => $authedToken, 'action' => 'domain_add', 'domain' => 'extra.test']));
    $r = http('GET', "$base/?page=license&id=$key");
    check('duplicate domain is refused with a message', str_contains($r['body'], 'already allowed by this license'));
    $r = http('POST', "$base/?page=license&id=$key", http_build_query(['_token' => $authedToken, 'action' => 'domain_add', 'domain' => 'https://bad.test/path']));
    $r = http('GET', "$base/?page=license&id=$key");
    check('invalid domain is refused with a message', str_contains($r['body'], 'Invalid domain'));
    $store = json_decode((string)file_get_contents("$dataDir/licenses.json"), true);
    check('invalid domain was not stored', !in_array('https://bad.test/path', $store['licenses'][$key]['domains'], true));
    $r = http('POST', "$base/?page=license&id=$key", http_build_query(['_token' => $authedToken, 'action' => 'domain_remove', 'domain' => 'extra.test']));
    $store = json_decode((string)file_get_contents("$dataDir/licenses.json"), true);
    check('domain removed', !in_array('extra.test', $store['licenses'][$key]['domains'], true) && count($store['licenses'][$key]['domains']) === 3);
    $r = http('POST', "$base/?page=license&id=$key", http_build_query(['_token' => $authedToken, 'action' => 'domain_remove', 'domain' => 'not-there.test']));
    $r = http('GET', "$base/?page=license&id=$key");
    check('removing an absent domain shows an error', str_contains($r['body'], 'is not in this license'));

    // Edit form validation keeps the input and rejects bad dates.
    $editPost = [
        '_token' => $authedToken, 'action' => 'update', 'customer' => 'E2E Customer 2', 'email' => 'customer@example.com',
        'type' => 'extended', 'expires_at' => 'not-a-date', 'support_until' => '', 'updates_until' => '',
        'domains' => "allowed.test\n*.allowed.test\n127.0.0.1", 'ips' => '', 'macs' => '', 'paths' => '', 'ttl' => '0',
        'message' => '', 'note' => 'Order 42', 'cli' => '1',
    ];
    $r = http('POST', "$base/?page=license&id=$key", http_build_query($editPost));
    check('invalid expiry re-renders the edit form with an error', $r['status'] === 200 && str_contains($r['body'], 'Please enter the expiry date') && str_contains($r['body'], 'E2E Customer 2'));
    $editPost['expires_at'] = gmdate('Y-m-d', time() + 30 * 86400);
    $r = http('POST', "$base/?page=license&id=$key", http_build_query($editPost));
    check('valid edit saves and redirects', $r['status'] === 303 && str_contains($r['headers']['location'] ?? '', "id=$key"));
    $store = json_decode((string)file_get_contents("$dataDir/licenses.json"), true);
    check('edited fields stored (expiry at end of UTC day)', $store['licenses'][$key]['customer'] === 'E2E Customer 2'
        && $store['licenses'][$key]['expires_at'] === gmdate('Y-m-d', time() + 30 * 86400) . 'T23:59:59Z' && $store['licenses'][$key]['type'] === 'extended');
    $editPost['customer'] = 'E2E Customer';
    $editPost['type'] = 'regular';

    echo "== Built-in license endpoint ==\n";
    $r = http('GET', "$base/license-api.php");
    check('license endpoint rejects GET with 405 JSON', $r['status'] === 405 && str_contains($r['body'], '"status":"invalid"'));
    $r = http('POST', "$base/license-api.php", 'not-json', ['Content-Type: application/json']);
    check('license endpoint rejects invalid JSON with 400', $r['status'] === 400 && str_contains($r['body'], 'Invalid JSON'));

    echo "== Encoded app runtime: license, domains, activation ==\n";
    $runApp = static function (array $env) use ($tmp): array {
        return run_php(["$tmp/www/sample-app/index.php"], $env);
    };
    $ok = $runApp(['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-dom1"]);
    $json = json_decode($ok['out'], true);
    check('encoded app runs with valid license on allowed domain', $ok['code'] === 0 && $json === ['sum' => 5, 'xml' => '<menu><item>Hello</item></menu>', 'file' => 'index.php', 'dir' => 'sample-app'], $ok['out'] . $ok['err']);
    check('encrypted data file is readable via Loader::read and __DIR__/__FILE__ work', $ok['code'] === 0 && ($json['xml'] ?? '') === '<menu><item>Hello</item></menu>');

    $deny = $runApp(['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'evil.test', 'PYP_CACHE_DIR' => "$tmp/c-dom2"]);
    check('wrong domain is refused before any code runs', $deny['code'] === 255 && str_contains($deny['err'], 'not licensed for this server') && $deny['out'] === '', $deny['out'] . '|' . $deny['err']);
    $wild = $runApp(['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'shop.allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-dom3"]);
    check('wildcard *.allowed.test matches subdomains', $wild['code'] === 0 && str_contains($wild['out'], '"sum":5'), $wild['out'] . $wild['err']);
    $cli = $runApp(['PYP_LICENSE' => $key, 'PYP_CACHE_DIR' => "$tmp/c-dom4"]);
    check('CLI run without domain works when allowed on the license', $cli['code'] === 0 && str_contains($cli['out'], '"sum":5'), $cli['out'] . $cli['err']);
    $missing = $runApp(['PYP_CACHE_DIR' => "$tmp/c-dom5"]);
    check('missing license is refused', $missing['code'] === 255 && str_contains($missing['err'], 'No license key'));
    $invalid = $runApp(['PYP_LICENSE' => 'PYP-00000-00000-00000-00000-00000', 'PYP_DOMAIN' => 'allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-dom6"]);
    check('unknown license key is refused as invalid', $invalid['code'] === 255 && str_contains($invalid['err'], 'license is invalid'), $invalid['out'] . $invalid['err']);

    // Remove apex + CLI permission through the edit form -> both must be refused.
    $editPost['domains'] = "*.allowed.test\n127.0.0.1";
    unset($editPost['cli']);
    http('POST', "$base/?page=license&id=$key", http_build_query($editPost));
    $store = json_decode((string)file_get_contents("$dataDir/licenses.json"), true);
    check('edit can remove domains and CLI permission', $store['licenses'][$key]['domains'] === ['*.allowed.test', '127.0.0.1'] && $store['licenses'][$key]['cli'] === false);
    $apex = $runApp(['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-dom7"]);
    check('wildcard does not match the bare apex domain', $apex['code'] === 255 && str_contains($apex['err'], 'not licensed'));
    $cli2 = $runApp(['PYP_LICENSE' => $key, 'PYP_CACHE_DIR' => "$tmp/c-dom8"]);
    check('domainless CLI run is refused when CLI permission is off', $cli2['code'] === 255 && str_contains($cli2['err'], 'not licensed'));
    $cli3 = $runApp(['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'shop.allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-dom9"]);
    check('domainless CLI refusal is bypassed by PYP_DOMAIN on an allowed host', $cli3['code'] === 0 && str_contains($cli3['out'], '"sum":5'));
    // restore domains + cli
    $editPost['domains'] = "allowed.test\n*.allowed.test\n127.0.0.1";
    $editPost['cli'] = '1';
    http('POST', "$base/?page=license&id=$key", http_build_query($editPost));

    // Revoke / restore.
    $r = http('POST', "$base/?page=license&id=$key", http_build_query(['_token' => $authedToken, 'action' => 'revoke']));
    check('revoke redirects to license page', $r['status'] === 303);
    $rev = $runApp(['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-rev"]);
    check('revoked license is refused', $rev['code'] === 255 && str_contains($rev['err'], 'not licensed'));
    $r = http('POST', "$base/?page=license&id=$key", http_build_query(['_token' => $authedToken, 'action' => 'restore']));
    $res = $runApp(['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-res"]);
    check('restored license works again', $res['code'] === 0 && str_contains($res['out'], '"sum":5'));

    // Expiry in the past.
    $editPost['expires_at'] = gmdate('Y-m-d', time() - 2 * 86400);
    http('POST', "$base/?page=license&id=$key", http_build_query($editPost));
    $exp = $runApp(['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-exp"]);
    check('expired license is refused', $exp['code'] === 255 && str_contains($exp['err'], 'expired'));
    $editPost['expires_at'] = '';
    $editPost['message'] = 'Custom refusal from the license';
    http('POST', "$base/?page=license&id=$key", http_build_query($editPost));
    $custMsg = $runApp(['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'evil.test', 'PYP_CACHE_DIR' => "$tmp/c-msg"]);
    check('per-license refusal message overrides the default text', $custMsg['code'] === 255 && $custMsg['err'] === 'Custom refusal from the license', $custMsg['out'] . '|' . $custMsg['err']);
    $editPost['message'] = '';
    http('POST', "$base/?page=license&id=$key", http_build_query($editPost));

    // HTTP flow: redirect to activation page, activate with the key, run.
    $web = start_server("$tmp/www", []);
    $appUrl = $web['url'] . '/sample-app/index.php';
    // fresh browser-like session for the app (separate cookie jar)
    $appJar = "$tmp/app-cookies.txt";
    $appReq = static function (string $method, string $url, mixed $body = null, array $headers = []) use ($appJar): array {
        global $cookieJar;
        $cookieJar = $appJar;
        $r = http($method, $url, $body, $headers);
        return $r;
    };
    @unlink("$tmp/www/sample-app/pyp/license.php");
    @unlink($appJar);
    $r = $appReq('GET', $appUrl);
    check('unlicensed browser request redirects to activate.php', $r['status'] === 302 && str_starts_with($r['headers']['location'] ?? '', '/sample-app/pyp/activate.php?reason=missing&return='), json_encode($r['headers']));
    $r = $appReq('GET', $web['url'] . '/sample-app/pyp/activate.php?reason=missing&return=%2Fsample-app%2Findex.php');
    check('activation page renders a form', $r['status'] === 200 && str_contains($r['body'], 'name="license"') && preg_match('/name="csrf" value="([0-9a-f]{64})"/', $r['body'], $cm) === 1, $r['body']);
    $r = $appReq('POST', $web['url'] . '/sample-app/pyp/activate.php', http_build_query([
        'pyp_action' => 'activate', 'csrf' => $cm[1] ?? '', 'license' => $key, 'return' => '/sample-app/index.php',
    ]));
    check('activation with valid key stores license and redirects', $r['status'] === 303 && ($r['headers']['location'] ?? '') === '/sample-app/index.php' && is_file("$tmp/www/sample-app/pyp/license.php"), $r['status'] . ' ' . json_encode($r['headers']) . ' ' . substr($r['body'], 0, 300));
    $r = $appReq('GET', $appUrl);
    $outJson = json_decode($r['body'], true);
    check('activated site serves the encoded app', $r['status'] === 200 && ($outJson['sum'] ?? null) === 5 && ($outJson['xml'] ?? '') === '<menu><item>Hello</item></menu>', $r['status'] . ' ' . substr($r['body'], 0, 400));
    // JSON/XHR request without a license gets 403 JSON with activation_url.
    @unlink("$tmp/www/sample-app/pyp/license.php");
    $r = $appReq('GET', $appUrl, null, ['Accept: application/json']);
    $errJson = json_decode($r['body'], true);
    check('unlicensed XHR/JSON request gets 403 JSON with activation_url', $r['status'] === 403 && ($errJson['error'] ?? '') === 'missing' && str_contains((string)($errJson['activation_url'] ?? ''), '/sample-app/pyp/activate.php'), $r['status'] . ' ' . substr($r['body'], 0, 300));
    $cookieJar = "$tmp/cookies.txt";

    echo "== WordPress plugin ==\n";
    $wpEnc = [
        '_token' => $authedToken, 'action' => 'encode', 'source_type' => 'server', 'source_path' => $wpDir,
        'project_id' => $id1, 'license_url' => "$base/license-api.php", 'product' => 'E2E Plugin',
        'php_ext' => 'php,phtml,inc', 'data_ext' => '', 'exclude' => '', 'obfuscate' => '1',
        'zip_folder' => 'wp-plugin', 'grace' => '259200', 'loader_dir' => 'pyp', 'select_all' => '1',
    ];
    $r = http('POST', "$base/?page=encode", http_build_query($wpEnc));
    check('WordPress plugin encode starts', $r['status'] === 303, substr($r['body'], 0, 300));
    $wpBuild = build_id_from_redirect($r);
    $wpMeta = build_meta_from_redirect($dataDir, $r);
    check('WordPress header detected and preserved', ($wpMeta['wp_headers'] ?? []) === ['wp-plugin.php'], json_encode($wpMeta['wp_headers'] ?? null));
    check('secret file inside plugin is skipped with a warning', !is_file("$dataDir/builds/$wpBuild/files/pyp.project.json") && count(array_filter((array)($wpMeta['warnings'] ?? []), static fn($w) => str_contains($w, 'pyp.project.json'))) === 1, json_encode($wpMeta['warnings'] ?? null));
    check('plugin PHP files encoded, assets copied', ($wpMeta['stats']['php'] ?? 0) === 4 && ($wpMeta['stats']['copied'] ?? 0) === 2 && ($wpMeta['stats']['skipped'] ?? 0) === 1, json_encode($wpMeta['stats'] ?? null));
    $encodedMain = (string)file_get_contents("$dataDir/builds/$wpBuild/files/wp-plugin.php");
    $headers = wp_plugin_headers("$dataDir/builds/$wpBuild/files/wp-plugin.php");
    check('WordPress sees the plugin header in the encoded file', $headers['Name'] === 'E2E Protected Plugin' && $headers['Version'] === '2.3.4' && $headers['TextDomain'] === 'wp-plugin' && $headers['RequiresPHP'] === '7.4', json_encode($headers));
    check('plugin header is within the first 8 KB and above the encrypted stub', strpos($encodedMain, 'Plugin Name: E2E Protected Plugin') < 8192 && strpos($encodedMain, 'Plugin Name') < strpos($encodedMain, '__halt_compiler();'));
    check('plugin code is encrypted (no plaintext function body)', !str_contains($encodedMain, 'e2e_plugin_hello') && !str_contains((string)file_get_contents("$dataDir/builds/$wpBuild/files/includes/functions.php"), 'e2e_plugin_hello'));
    $r = http('GET', "$base/?page=build&id=$wpBuild");
    check('build page mentions preserved WordPress header', str_contains($r['body'], 'WordPress header preserved'));

    $r = http('GET', "$base/?page=builds&download=$wpBuild");
    file_put_contents("$tmp/wp-build.zip", $r['body']);
    extract_zip("$tmp/wp-build.zip", "$tmp/www");
    check('plugin ZIP installs under a single top-level folder', is_file("$tmp/www/wp-plugin/wp-plugin.php") && is_file("$tmp/www/wp-plugin/pyp/pyp-loader.php"));

    $runWp = static function (string $pluginMain, array $env) use ($harness, $tmp): array {
        return run_php([$harness, $pluginMain], $env);
    };
    $orig = $runWp("$wpDir/wp-plugin.php", []);
    $origData = json_decode($orig['out'], true);
    check('original fixture plugin loads in the harness', $orig['code'] === 0 && ($origData['version'] ?? '') === '2.3.4' && ($origData['hello'] ?? '') === 'Hello, World', $orig['out'] . $orig['err']);
    $encd = $runWp("$tmp/www/wp-plugin/wp-plugin.php", ['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-wp1"]);
    $encdData = json_decode($encd['out'], true);
    check('encoded plugin loads with a valid license and behaves identically', $encd['code'] === 0 && $encdData === $origData, $encd['out'] . ' | ' . $encd['err']);
    check('encoded plugin constants, hooks and included template work', ($encdData['version'] ?? '') === '2.3.4' && ($encdData['hello'] ?? '') === 'Hello, World' && ($encdData['class'] ?? 0) === 42
        && in_array(['activation', 'e2e_plugin_activate'], $encdData['hooks'] ?? [], true) && in_array(['plugins_loaded', 'e2e_plugin_boot'], $encdData['hooks'] ?? [], true), json_encode($encdData));
    $encdDeny = $runWp("$tmp/www/wp-plugin/wp-plugin.php", ['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'not-allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-wp2"]);
    check('encoded plugin refuses to load on an unlicensed domain', $encdDeny['code'] === 255 && $encdDeny['out'] === '' && str_contains($encdDeny['err'], 'not licensed'), $encdDeny['out'] . '|' . $encdDeny['err']);
    // Template file included directly also enforces the license.
    $tpl = run_php(["$tmp/www/wp-plugin/templates/notice.php"], ['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-wp3"]);
    check('encoded PHP template runs under the license', $tpl['code'] === 0 && $tpl['out'] === 'NOTICE', $tpl['out'] . $tpl['err']);
    $tplDeny = run_php(["$tmp/www/wp-plugin/templates/notice.php"], ['PYP_DOMAIN' => 'allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-wp4"]);
    check('encoded PHP template refuses without a license', $tplDeny['code'] === 255 && $tplDeny['out'] === '');

    echo "== External key build ==\n";
    $extEnc = [
        '_token' => $authedToken, 'action' => 'encode', 'source_type' => 'server', 'source_path' => $sampleDir,
        'project_id' => $id1, 'license_url' => "$base/license-api.php", 'product' => 'E2E Ext',
        'php_ext' => 'php,phtml,inc', 'data_ext' => 'xml', 'exclude' => '', 'obfuscate' => '1',
        'zip_folder' => 'ext-app', 'grace' => '259200', 'loader_dir' => 'pyp',
        'external_type' => 'env', 'external_ref' => 'TEST_PYP_KEY', 'external_value' => '',
        'sel' => ['index.php', 'lib/calc.php', 'config/menu.xml'],
    ];
    $r = http('POST', "$base/?page=encode", http_build_query($extEnc));
    check('external-key encode starts', $r['status'] === 303, substr($r['body'], 0, 300));
    $extMeta = build_meta_from_redirect($dataDir, $r);
    $extSecret = (string)($extMeta['external']['secret'] ?? '');
    check('external key generated and recorded', ($extMeta['external']['type'] ?? '') === 'env' && ($extMeta['external']['ref'] ?? '') === 'TEST_PYP_KEY' && !empty($extMeta['external']['generated']) && strlen($extSecret) >= 24);
    $r = http('GET', "$base/?page=build&id={$extMeta['id']}");
    check('external key value shown on the build page', str_contains($r['body'], $extSecret) && str_contains($r['body'], 'External key'));
    $r = http('GET', "$base/?page=builds&download={$extMeta['id']}");
    file_put_contents("$tmp/ext-build.zip", $r['body']);
    extract_zip("$tmp/ext-build.zip", "$tmp/ext-www");
    $extOk = run_php(["$tmp/ext-www/ext-app/index.php"], ['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-ext1", 'TEST_PYP_KEY' => $extSecret]);
    check('build with external key runs when the key is present', $extOk['code'] === 0 && str_contains($extOk['out'], '"sum":5'), $extOk['out'] . $extOk['err']);
    $extNo = run_php(["$tmp/ext-www/ext-app/index.php"], ['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-ext2"]);
    check('build with external key refuses without the key', $extNo['code'] === 255 && str_contains($extNo['err'], 'decryption key is missing'), $extNo['out'] . $extNo['err']);

    echo "== ZIP upload ==\n";
    $r = http('GET', "$base/?page=encode");
    $uploadToken = csrf($r['body']);
    $r = http('POST', "$base/?page=encode&action=upload", [
        '_token' => $uploadToken, 'action' => 'upload',
        'zip' => new CURLFile($flatZip, 'application/zip', 'flat-app.zip'),
    ]);
    $uploadId = '';
    if (preg_match('/upload=([a-f0-9]{24})/', $r['headers']['location'] ?? '', $m)) {
        $uploadId = $m[1];
    }
    check('ZIP upload extracts and redirects', $r['status'] === 303 && $uploadId !== '' && is_dir("$dataDir/uploads/$uploadId/flat-app"), json_encode($r['headers']) . ' ' . substr($r['body'], 0, 300));
    $r = http('GET', "$base/?page=encode&upload=$uploadId&project=$id1");
    check('uploaded ZIP with one top-level folder is unwrapped into the source tree', $r['status'] === 200 && str_contains($r['body'], 'value="index.php"') && str_contains($r['body'], 'value="lib/util.php"') && !str_contains($r['body'], 'value="flat-app/index.php"') && str_contains($r['body'], 'Uploaded ZIP'));
    check('package folder defaults to the uploaded folder name', str_contains($r['body'], 'name="zip_folder"') && preg_match('/name="zip_folder"[^>]*value="flat-app"/', $r['body']) === 1);
    $r = http('POST', "$base/?page=encode", http_build_query([
        '_token' => $authedToken, 'action' => 'encode', 'source_type' => 'upload', 'upload' => $uploadId,
        'project_id' => $id1, 'license_url' => "$base/license-api.php", 'product' => 'Flat App',
        'php_ext' => 'php,phtml,inc', 'data_ext' => '', 'exclude' => '', 'obfuscate' => '1',
        'zip_folder' => 'flat-app', 'grace' => '259200', 'loader_dir' => 'pyp',
        'sel' => ['index.php', 'lib/util.php', 'assets/site.css'],
    ]));
    check('encode from uploaded ZIP starts', $r['status'] === 303, substr($r['body'], 0, 300));
    $upMeta = build_meta_from_redirect($dataDir, $r);
    check('uploaded ZIP is encoded as one installable folder', ($upMeta['zip_folder'] ?? 'x') === 'flat-app' && ($upMeta['stats']['php'] ?? 0) === 2 && ($upMeta['stats']['copied'] ?? 0) === 1, json_encode($upMeta));
    $r = http('GET', "$base/?page=builds&download={$upMeta['id']}");
    $upZip = new ZipArchive();
    file_put_contents("$tmp/up.zip", $r['body']);
    $upZip->open("$tmp/up.zip");
    $names = [];
    for ($i = 0; $i < $upZip->numFiles; $i++) {
        $names[] = $upZip->getNameIndex($i);
    }
    $upZip->close();
    check('flat ZIP package keeps paths intact and puts pyp/ inside the plugin folder', in_array('flat-app/index.php', $names, true) && in_array('flat-app/pyp/pyp-loader.php', $names, true) && !in_array('pyp/pyp-loader.php', $names, true), implode(', ', $names));
    extract_zip("$tmp/up.zip", "$tmp/up-www");
    $upRun = run_php(["$tmp/up-www/flat-app/index.php"], ['PYP_LICENSE' => $key, 'PYP_DOMAIN' => 'allowed.test', 'PYP_CACHE_DIR' => "$tmp/c-up"]);
    check('app from uploaded ZIP runs with the license', $upRun['code'] === 0 && $upRun['out'] === 'flat-ok', $upRun['out'] . $upRun['err']);

    // Zip-slip upload must be rejected and leave nothing behind.
    $before = glob("$dataDir/uploads/*") ?: [];
    $r = http('POST', "$base/?page=encode&action=upload", [
        '_token' => $uploadToken, 'action' => 'upload',
        'zip' => new CURLFile($evilZip, 'application/zip', 'evil.zip'),
    ]);
    $r = http('GET', "$base/?page=encode");
    check('ZIP with ../ entry is refused', str_contains($r['body'], 'unsafe path') && count(glob("$dataDir/uploads/*") ?: []) === count($before), substr_count($r['body'], 'unsafe path') . ' ' . count($before) . '/' . count(glob("$dataDir/uploads/*") ?: []));
    check('no file escaped the upload directory', !is_file("$dataDir/uploads/evil.php") && !is_file("$dataDir/evil.php"));

    echo "== Selection validation, error handling, builds/projects management ==\n";
    $r = http('POST', "$base/?page=encode", http_build_query([
        '_token' => $authedToken, 'action' => 'encode', 'source_type' => 'server', 'source_path' => $sampleDir,
        'project_id' => $id1, 'license_url' => "$base/license-api.php", 'obfuscate' => '1', 'zip_folder' => 'x',
        'sel' => ['../etc/passwd'],
    ]));
    check('path traversal in selection fails', $r['status'] === 303);
    $r = http('GET', "$base/?page=encode&source_path=" . urlencode($sampleDir) . "&project=$id1");
    check('selection error shown and options preserved', str_contains($r['body'], 'not in the source'));
    $beforeBuilds = count(glob("$dataDir/builds/*") ?: []);

    // Empty selection is rejected.
    $r = http('POST', "$base/?page=encode", http_build_query([
        '_token' => $authedToken, 'action' => 'encode', 'source_type' => 'server', 'source_path' => $sampleDir,
        'project_id' => $id1, 'license_url' => "$base/license-api.php", 'obfuscate' => '1', 'zip_folder' => 'x',
    ]));
    $r = http('GET', "$base/?page=encode&source_path=" . urlencode($sampleDir) . "&project=$id1");
    check('empty selection is rejected with a message', str_contains($r['body'], 'Select at least one file or folder'));
    check('failed encodes leave no build directory behind', count(glob("$dataDir/builds/*") ?: []) === $beforeBuilds);

    // Syntax error in a PHP file is reported without leaving a build.
    write_file("$srcRoot/broken/bad.php", "<?php function broken( { return 1; }\n");
    $r = http('POST', "$base/?page=encode", http_build_query([
        '_token' => $authedToken, 'action' => 'encode', 'source_type' => 'server', 'source_path' => "$srcRoot/broken",
        'project_id' => $id1, 'license_url' => "$base/license-api.php", 'obfuscate' => '1', 'zip_folder' => 'broken', 'select_all' => '1',
    ]));
    $r = http('GET', "$base/?page=encode&source_path=" . urlencode("$srcRoot/broken") . "&project=$id1");
    check('PHP syntax error is reported to the user', str_contains($r['body'], 'Syntax error in bad.php'));
    check('syntax error build is cleaned up', count(glob("$dataDir/builds/*") ?: []) === $beforeBuilds);

    // Delete build, download 404.
    $r = http('POST', "$base/?page=builds", http_build_query(['_token' => $authedToken, 'action' => 'delete', 'id' => $upMeta['id']]));
    check('delete build redirects', $r['status'] === 303 && !is_dir("$dataDir/builds/{$upMeta['id']}"));
    $r = http('GET', "$base/?page=builds&download={$upMeta['id']}");
    check('deleted build download returns 404', $r['status'] === 404);
    $r = http('GET', "$base/?page=build&id=nope-nope");
    check('unknown build returns 404 page', $r['status'] === 404 && str_contains($r['body'], 'Build not found'));

    // Project with licenses cannot be deleted; unused imported project can.
    http('POST', "$base/?page=projects", http_build_query(['_token' => $authedToken, 'action' => 'delete', 'id' => $id1]));
    $r = http('GET', "$base/?page=projects");
    check('project with licenses cannot be deleted', str_contains($r['body'], 'still has') && is_file("$dataDir/projects/$id1.json"));
    http('POST', "$base/?page=projects", http_build_query(['_token' => $authedToken, 'action' => 'delete', 'id' => $import['project']]));
    check('unused project can be deleted', !is_file("$dataDir/projects/{$import['project']}.json"));
    $store = json_decode((string)file_get_contents("$dataDir/licenses.json"), true);
    check('deleted project removed from license store', !isset($store['projects'][$import['project']]));

    echo "== Guide, settings, access control ==\n";
    $r = http('GET', "$base/?page=guide");
    check('guide covers license server setup and adding/removing domains', $r['status'] === 200
        && str_contains($r['body'], 'Add &amp; remove allowed domains (built-in endpoint)')
        && str_contains($r['body'], 'Add &amp; remove allowed domains (full PYP License Server)')
        && str_contains($r['body'], 'Reset activation') && str_contains($r['body'], 'PYP_TRUST_PROXY')
        && str_contains($r['body'], 'domains') && str_contains($r['body'], 'Remove'));
    $r = http('GET', "$base/?page=settings");
    check('settings page renders', $r['status'] === 200 && str_contains($r['body'], 'Public base URL') && str_contains($r['body'], 'Change password'));

    $r = http('POST', "$base/?page=settings", http_build_query(['_token' => $authedToken, 'action' => 'save_base_url', 'base_url' => 'https://tools.example.test/']));
    $r = http('GET', "$base/?page=licenses");
    check('saved base URL changes the built-in endpoint URL', str_contains($r['body'], 'https://tools.example.test/license-api.php'));
    $r = http('POST', "$base/?page=settings", http_build_query(['_token' => $authedToken, 'action' => 'save_base_url', 'base_url' => 'ftp://bad']));
    $r = http('GET', "$base/?page=settings");
    check('invalid base URL rejected', str_contains($r['body'], 'Enter a full URL'));
    http('POST', "$base/?page=settings", http_build_query(['_token' => $authedToken, 'action' => 'save_base_url', 'base_url' => '']));

    // CSRF and auth on downloads.
    $r = http('POST', "$base/?page=builds", http_build_query(['action' => 'delete', 'id' => $wpBuild]));
    check('POST without a valid CSRF token is rejected', $r['status'] === 400);
    $r = http('GET', "$base/?page=builds&download=$wpBuild");
    check('authenticated download still works', $r['status'] === 200 && strlen($r['body']) > 1000);
    $r = http('GET', "$base/?page=builds&download=../../etc/passwd");
    check('download id path traversal is rejected', $r['status'] === 404);

    // Logout & unauthenticated download.
    $r = http('POST', "$base/?page=logout", http_build_query(['_token' => $authedToken]));
    check('logout redirects to login', $r['status'] === 303 && ($r['headers']['location'] ?? '') === '?page=login');
    $r = http('GET', "$base/?page=builds&download=$wpBuild");
    check('unauthenticated download redirects to login', $r['status'] === 303 && str_contains($r['headers']['location'] ?? '', 'page=login'));
} catch (Throwable $e) {
    check('unexpected test exception', false, $e->getMessage() . "\n" . $e->getTraceAsString());
} finally {
    stop_all();
}

echo "\n";
$logs = glob("$tmp/server-*.log") ?: [];
$warnings = [];
foreach ($logs as $log) {
    foreach (file((string)$log, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (preg_match('/PHP (Warning|Notice|Deprecated|Fatal error)/i', $line) && !str_contains($line, 'favicon')) {
            $warnings[] = basename($log) . ': ' . $line;
        }
    }
}
if ($warnings) {
    check('no PHP warnings/notices in server logs', false, implode("\n", array_slice($warnings, 0, 8)));
} else {
    check('no PHP warnings/notices in server logs', true);
}

echo "\n$passes passed, $fails failed\n";
if ($fails === 0) {
    rrmdir($tmp);
}
exit($fails === 0 ? 0 : 1);
