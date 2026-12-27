<?php
declare(strict_types=1);

/**
 * Source selection, ZIP uploads, ProtectYourePHP encoding and package building.
 */

const BUILD_TREE_LIMIT = 3000;
const BUILD_MESSAGE_TYPES = ['missing', 'expired', 'unauthorized', 'unreachable', 'invalid', 'key', 'corrupt'];

// ---------------------------------------------------------------------------
// Allowed source roots and browsing
// ---------------------------------------------------------------------------

/** Directories the UI may read from. Configure with ENCODER_SOURCE_ROOTS (colon separated). */
function source_roots(): array
{
    $env = (string)(getenv('ENCODER_SOURCE_ROOTS') ?: '');
    $raw = $env !== '' ? explode(PATH_SEPARATOR, $env) : [dirname(APP_ROOT)];
    $roots = [];
    foreach ($raw as $r) {
        $r = trim($r);
        if ($r === '') {
            continue;
        }
        $real = realpath($r);
        if ($real !== false && is_dir($real) && !in_array($real, $roots, true)) {
            $roots[] = rtrim($real, DIRECTORY_SEPARATOR) ?: DIRECTORY_SEPARATOR;
        }
    }
    if (!$roots) {
        $real = realpath(APP_ROOT);
        if ($real !== false) {
            $roots[] = $real;
        }
    }
    return $roots;
}

function path_within(string $path, string $root): bool
{
    if ($path === $root) {
        return true;
    }
    return str_starts_with($path, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
}

/** Real path of an existing directory inside the allowed roots, or null. */
function resolve_allowed_dir(string $path): ?string
{
    if ($path === '' || str_contains($path, "\0")) {
        return null;
    }
    $real = realpath($path);
    if ($real === false || !is_dir($real)) {
        return null;
    }
    foreach (source_roots() as $root) {
        if (path_within($real, $root)) {
            return rtrim($real, DIRECTORY_SEPARATOR) ?: DIRECTORY_SEPARATOR;
        }
    }
    return null;
}

/** Directory browser state: current dir (validated), containing root, breadcrumb. */
function browse_state(string $requested): array
{
    $roots = source_roots();
    $dir = resolve_allowed_dir($requested);
    if ($dir === null) {
        $dir = $roots[0] ?? APP_ROOT;
    }
    $root = $dir;
    foreach ($roots as $r) {
        if (path_within($dir, $r)) {
            $root = $r;
            break;
        }
    }
    $crumbs = [['name' => basename($root) ?: $root, 'path' => $root]];
    $rel = ltrim(substr($dir, strlen(rtrim($root, DIRECTORY_SEPARATOR))), DIRECTORY_SEPARATOR);
    if ($rel !== '') {
        $acc = rtrim($root, DIRECTORY_SEPARATOR);
        foreach (explode(DIRECTORY_SEPARATOR, $rel) as $seg) {
            $acc .= DIRECTORY_SEPARATOR . $seg;
            $crumbs[] = ['name' => $seg, 'path' => $acc];
        }
    }
    $dirs = [];
    $entries = @scandir($dir) ?: [];
    foreach ($entries as $name) {
        if ($name === '.' || $name === '..' || $name[0] === '.') {
            continue;
        }
        $full = $dir . DIRECTORY_SEPARATOR . $name;
        if (is_link($full) || !is_dir($full)) {
            continue;
        }
        $real = realpath($full);
        if ($real !== false && path_within($real, $root)) {
            $dirs[] = ['name' => $name, 'path' => $real];
        }
    }
    usort($dirs, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
    return ['path' => $dir, 'root' => $root, 'crumbs' => $crumbs, 'dirs' => array_slice($dirs, 0, 500)];
}

// ---------------------------------------------------------------------------
// Recursive helpers (skip VCS folders and symlinks)
// ---------------------------------------------------------------------------

function source_iterator(string $root): RecursiveIteratorIterator
{
    $dir = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
    $filter = new RecursiveCallbackFilterIterator($dir, static function (SplFileInfo $f): bool {
        if ($f->isLink()) {
            return false;
        }
        return !in_array($f->getFilename(), ['.git', '.svn', '.hg'], true);
    });
    return new RecursiveIteratorIterator($filter, RecursiveIteratorIterator::LEAVES_ONLY);
}

/**
 * Every file and directory under a source root.
 * @return array{files: array<string,string>, dirs: array<string,true>, size: int}
 */
function source_all_files(string $root): array
{
    $base = rtrim($root, DIRECTORY_SEPARATOR);
    $max = (int)(getenv('ENCODER_MAX_FILES') ?: 20000);
    $files = [];
    $dirs = [];
    $size = 0;
    foreach (source_iterator($base) as $file) {
        /** @var SplFileInfo $file */
        if (!$file->isFile()) {
            continue;
        }
        $abs = $file->getPathname();
        $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($abs, strlen($base) + 1));
        $files[$rel] = $abs;
        $size += (int)$file->getSize();
        if (count($files) > $max) {
            throw new AppException("This source has more than $max files. Select a smaller folder, upload a ZIP, or raise ENCODER_MAX_FILES.");
        }
        $d = dirname($rel);
        while ($d !== '.' && $d !== '' && $d !== '/') {
            $dirs[$d] = true;
            $d = dirname($d);
        }
    }
    return ['files' => $files, 'dirs' => $dirs, 'size' => $size];
}

/**
 * Tree for the checkbox picker. Stops collecting nodes after the display limit.
 * @return array{children: array, files: int, dirs: int, size: int, truncated: bool, limit: int}
 */
function source_tree(string $root): array
{
    $base = rtrim($root, DIRECTORY_SEPARATOR);
    $limit = BUILD_TREE_LIMIT;
    $nodes = ['' => ['name' => '', 'rel' => '', 'type' => 'dir', 'children' => []]];
    $shown = 0;
    $files = 0;
    $size = 0;
    $truncated = false;
    $maxScan = (int)(getenv('ENCODER_MAX_FILES') ?: 20000) + 1;
    foreach (source_iterator($base) as $file) {
        /** @var SplFileInfo $file */
        if (!$file->isFile()) {
            continue;
        }
        $abs = $file->getPathname();
        $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($abs, strlen($base) + 1));
        $files++;
        $size += (int)$file->getSize();
        if ($truncated) {
            if ($files >= $maxScan) {
                break; // the source is too large to encode anyway; do not scan the whole disk tree
            }
            continue;
        }
        if ($shown + 1 > $limit) {
            $truncated = true;
            continue;
        }
        $d = dirname($rel);
        while ($d !== '.' && $d !== '' && $d !== '/' && !isset($nodes[$d])) {
            $nodes[$d] = ['name' => basename($d), 'rel' => $d, 'type' => 'dir', 'children' => []];
            $d = dirname($d);
        }
        $nodes[$rel] = ['name' => basename($rel), 'rel' => $rel, 'type' => 'file', 'size' => (int)$file->getSize()];
        $shown++;
    }
    $dirCount = 0;
    foreach ($nodes as $rel => $n) {
        if ($rel !== '' && $n['type'] === 'dir') {
            $dirCount++;
        }
    }
    if ($truncated) {
        return ['children' => [], 'files' => $files, 'dirs' => $dirCount, 'size' => $size, 'truncated' => true, 'limit' => $limit, 'capped' => $files >= $maxScan];
    }
    // Attach children deepest-first so each parent already contains its complete subtree.
    $rels = array_keys($nodes);
    usort($rels, static function (string $a, string $b): int {
        $da = $a === '' ? -1 : substr_count($a, '/');
        $db = $b === '' ? -1 : substr_count($b, '/');
        return $db <=> $da ?: strcmp($a, $b);
    });
    foreach ($rels as $rel) {
        if ($rel === '') {
            continue;
        }
        $parent = dirname($rel);
        if ($parent === '.') {
            $parent = '';
        }
        $nodes[$parent]['children'][] = $nodes[$rel];
    }
    $rootNode = $nodes[''];
    $sort = static function (array &$node) use (&$sort): void {
        usort($node['children'], static function (array $a, array $b): int {
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'dir' ? -1 : 1;
            }
            return strnatcasecmp($a['name'], $b['name']);
        });
        foreach ($node['children'] as &$c) {
            if ($c['type'] === 'dir') {
                $sort($c);
            }
        }
    };
    $sort($rootNode);
    return ['children' => $rootNode['children'], 'files' => $files, 'dirs' => $dirCount, 'size' => $size, 'truncated' => false, 'limit' => $limit, 'capped' => false];
}

// ---------------------------------------------------------------------------
// ZIP uploads
// ---------------------------------------------------------------------------

function upload_token_valid(string $token): bool
{
    return (bool)preg_match('/^[a-f0-9]{24}$/', $token);
}

function upload_meta(string $token): ?array
{
    if (!upload_token_valid($token)) {
        return null;
    }
    $file = data_path('uploads/' . $token . '.json');
    if (!is_file($file) || !is_dir(data_path('uploads/' . $token))) {
        return null;
    }
    $m = json_decode((string)@file_get_contents($file), true);
    return is_array($m) ? $m : null;
}

/**
 * The folder inside data/uploads/<token>/ that is treated as the source root.
 * A ZIP with a single top-level folder (the usual WordPress plugin ZIP) is unwrapped so the loader
 * lands inside that folder in the encoded package.
 */
function upload_root(array $meta): string
{
    $base = data_path('uploads/' . (string)$meta['token']);
    $top = (string)($meta['top_dir'] ?? '');
    return $top !== '' ? $base . '/' . $top : $base;
}

/** Default ZIP top-level folder for an uploaded archive ('' when the single top-level folder is part of the source). */
function upload_default_prefix(array $meta): string
{
    $top = (string)($meta['top_dir'] ?? '');
    $name = $top !== '' ? $top : (string)pathinfo((string)($meta['name'] ?? 'upload.zip'), PATHINFO_FILENAME);
    return sanitize_folder_name($name) ?: 'package';
}

function upload_store(string $tmpFile, string $originalName): array
{
    if (!class_exists('ZipArchive')) {
        throw new AppException('The PHP zip extension is required to extract uploaded ZIP files.');
    }
    $maxUpload = (int)(getenv('ENCODER_MAX_UPLOAD_MB') ?: 64) * 1048576;
    $maxUnzip = (int)(getenv('ENCODER_MAX_UNZIP_MB') ?: 256) * 1048576;
    clearstatcache(true, $tmpFile);
    $size = (int)@filesize($tmpFile);
    if ($size <= 0) {
        throw new AppException('The uploaded file is empty.');
    }
    if ($size > $maxUpload) {
        throw new AppException('The ZIP is larger than the upload limit (' . format_bytes($maxUpload) . ').');
    }
    $zip = new ZipArchive();
    if ($zip->open($tmpFile, ZipArchive::RDONLY) !== true) {
        throw new AppException('The uploaded file is not a readable ZIP archive.');
    }
    try {
        if ($zip->numFiles > 50000) {
            throw new AppException('The ZIP contains too many entries.');
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $total += (int)($st['size'] ?? 0);
            if ($total > $maxUnzip) {
                throw new AppException('The ZIP expands to more than ' . format_bytes($maxUnzip) . '.');
            }
        }
        $token = bin2hex(random_bytes(12));
        $dir = data_path('uploads/' . $token);
        if (!@mkdir($dir, 0700, true)) {
            throw new RuntimeException('Cannot create upload directory.');
        }
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $st = $zip->statIndex($i);
                $name = str_replace('\\', '/', (string)($st['name'] ?? ''));
                if ($name === '' || str_contains($name, "\0") || str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name)) {
                    throw new AppException('The ZIP contains an unsafe path: ' . str_replace("\0", '?', $name));
                }
                $parts = [];
                foreach (explode('/', $name) as $seg) {
                    if ($seg === '' || $seg === '.') {
                        continue;
                    }
                    if ($seg === '..') {
                        throw new AppException('The ZIP contains an unsafe path: ' . $name);
                    }
                    $parts[] = $seg;
                }
                if (!$parts || $parts[0] === '__MACOSX' || end($parts) === '.DS_Store') {
                    continue;
                }
                if (str_ends_with($name, '/')) {
                    continue; // directory entry
                }
                $rel = implode('/', $parts);
                $dest = $dir . '/' . $rel;
                if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0700, true) && !is_dir(dirname($dest))) {
                    throw new RuntimeException('Cannot create directory for extracted file.');
                }
                $in = $zip->getStream((string)$st['name']);
                if (!is_resource($in)) {
                    throw new AppException('Cannot extract ' . $rel . ' from the ZIP (encrypted ZIPs are not supported).');
                }
                $out = @fopen($dest, 'wb');
                if (!is_resource($out)) {
                    fclose($in);
                    throw new RuntimeException('Cannot write extracted file.');
                }
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
            }
            $topDirs = [];
            $topFiles = 0;
            foreach ((array)@scandir($dir) as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                if (is_dir($dir . '/' . $entry)) {
                    $topDirs[] = $entry;
                } else {
                    $topFiles++;
                }
            }
            $topDir = (count($topDirs) === 1 && $topFiles === 0) ? $topDirs[0] : '';
            if ($topDirs === [] && $topFiles === 0) {
                throw new AppException('The ZIP archive is empty.');
            }
            $meta = [
                'token' => $token,
                'name' => basename($originalName) ?: 'upload.zip',
                'size' => $size,
                'created_at' => gmdate('c'),
                'top_dir' => $topDir,
            ];
            atomic_write(data_path('uploads/' . $token . '.json'), json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", 0600);
            return $meta;
        } catch (Throwable $e) {
            remove_dir($dir);
            throw $e;
        }
    } finally {
        $zip->close();
    }
}

/** Handle the uploaded ZIP from the current request and return its meta. */
function upload_from_request(string $field = 'zip'): array
{
    @set_time_limit(0);
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        $limit = ini_get('post_max_size');
        throw new AppException("No file was uploaded. If the ZIP is large, it may exceed the server limit (post_max_size = $limit).");
    }
    $f = $_FILES[$field];
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        throw new AppException('The ZIP is larger than the server upload limit (upload_max_filesize = ' . ini_get('upload_max_filesize') . ').');
    }
    if ($err === UPLOAD_ERR_NO_FILE) {
        throw new AppException('Please choose a ZIP file to upload.');
    }
    if ($err !== UPLOAD_ERR_OK || empty($f['tmp_name']) || !is_uploaded_file((string)$f['tmp_name'])) {
        throw new AppException('The upload failed (error code ' . $err . ').');
    }
    return upload_store((string)$f['tmp_name'], (string)($f['name'] ?? 'upload.zip'));
}

// ---------------------------------------------------------------------------
// WordPress plugin/theme header preservation
// ---------------------------------------------------------------------------

/**
 * Returns the WordPress plugin/theme header comment block of a PHP file, if it has one.
 * WordPress reads the first 8 KB of the main plugin file for header lines such as "Plugin Name:".
 * The block is put back at the top of the encrypted file so WordPress still detects the plugin.
 */
function extract_wp_header(string $code): ?string
{
    $head = substr($code, 0, 8192);
    if (str_starts_with($head, "\xEF\xBB\xBF")) {
        $head = substr($head, 3);
    }
    if (!preg_match_all('/\/\*.*?\*\//s', $head, $blocks)) {
        return null;
    }
    $line = '/(?:\A|[\r\n])[ \t]*(?:\/\*)?[ \t]*\*?[ \t]*(?:Plugin Name|Theme Name)[ \t]*:/i';
    foreach ($blocks[0] as $block) {
        if (preg_match($line, $block)) {
            // A closing PHP tag inside a comment would end the PHP block in the encoded file.
            return str_replace('?>', '? >', $block);
        }
    }
    return null;
}

// ---------------------------------------------------------------------------
// Selection, ZIP packaging and build storage
// ---------------------------------------------------------------------------

function sanitize_folder_name(string $name): string
{
    $name = trim($name);
    $clean = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?? '';
    $clean = trim($clean, ".-_");
    return $clean === '' ? '' : $clean;
}

/**
 * Expand posted checkboxes (files, folders, or "select all") to a list of relative file paths.
 * @return array<string,string> relative path => absolute path
 */
function selected_source_files(string $root, array $post): array
{
    $all = source_all_files($root);
    $files = $all['files'];
    $dirs = $all['dirs'];
    ksort($files, SORT_NATURAL | SORT_FLAG_CASE);

    if (!empty($post['select_all'])) {
        return $files;
    }
    $selFiles = $post['sel'] ?? [];
    $selDirs = $post['dirs'] ?? [];
    $selFiles = is_array($selFiles) ? $selFiles : [];
    $selDirs = is_array($selDirs) ? $selDirs : [];
    $validFiles = [];
    $validDirs = [];
    foreach ($selFiles as $rel) {
        if (!is_string($rel)) {
            continue;
        }
        if (!isset($files[$rel])) {
            if ($rel !== '' && !str_contains($rel, "\0") && !str_contains($rel, '..')) {
                if (isset($dirs[rtrim($rel, '/')])) {
                    $validDirs[rtrim($rel, '/')] = true;
                    continue;
                }
            }
            throw new AppException('The selection contains a file that is not in the source: ' . e($rel));
        }
        $validFiles[$rel] = true;
    }
    foreach ($selDirs as $rel) {
        if (!is_string($rel)) {
            continue;
        }
        $rel = rtrim($rel, '/');
        if (!isset($dirs[$rel])) {
            throw new AppException('The selection contains a folder that is not in the source: ' . e($rel));
        }
        $validDirs[$rel] = true;
    }
    if (!$validFiles && !$validDirs) {
        throw new AppException('Select at least one file or folder to encode.');
    }
    $out = [];
    foreach ($files as $rel => $abs) {
        if (isset($validFiles[$rel])) {
            $out[$rel] = $abs;
            continue;
        }
        $d = dirname($rel);
        while ($d !== '.' && $d !== '' && $d !== '/') {
            if (isset($validDirs[$d])) {
                $out[$rel] = $abs;
                continue 2;
            }
            $d = dirname($d);
        }
    }
    if (!$out) {
        throw new AppException('The selected folders contain no files to encode.');
    }
    return $out;
}

function remove_dir(string $dir): void
{
    if (is_link($dir) || is_file($dir)) {
        @unlink($dir);
        return;
    }
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        /** @var SplFileInfo $item */
        if ($item->isLink() || $item->isFile()) {
            @unlink($item->getPathname());
        } else {
            @rmdir($item->getPathname());
        }
    }
    @rmdir($dir);
}

/** Create data/builds/<id>/package.zip from an encoded output directory. */
function zip_directory(string $srcDir, string $zipPath, string $prefix = ''): int
{
    if (!class_exists('ZipArchive')) {
        throw new AppException('The PHP zip extension is required to build the download package.');
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Cannot create ZIP package.');
    }
    $count = 0;
    $base = rtrim($srcDir, DIRECTORY_SEPARATOR);
    foreach (source_iterator($base) as $file) {
        /** @var SplFileInfo $file */
        if (!$file->isFile()) {
            continue;
        }
        $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($base) + 1));
        $local = ($prefix !== '' ? $prefix . '/' : '') . $rel;
        if (!$zip->addFile($file->getPathname(), $local)) {
            $zip->close();
            throw new RuntimeException('Cannot add file to ZIP: ' . $rel);
        }
        $count++;
    }
    if (!$zip->close()) {
        throw new RuntimeException('Cannot write ZIP package.');
    }
    return $count;
}

function build_dir(string $id): string
{
    if (!preg_match('/^[A-Za-z0-9-]{6,64}$/', $id)) {
        throw new AppException('Invalid build id.');
    }
    return data_path('builds/' . $id);
}

function build_load(string $id): ?array
{
    if (!preg_match('/^[A-Za-z0-9-]{6,64}$/', $id)) {
        return null;
    }
    $file = data_path('builds/' . $id . '/meta.json');
    if (!is_file($file)) {
        return null;
    }
    $m = json_decode((string)@file_get_contents($file), true);
    return is_array($m) ? $m : null;
}

/** @return array<string, array> */
function builds_all(): array
{
    $out = [];
    foreach ((array)glob(data_path('builds/*/meta.json')) as $file) {
        $m = json_decode((string)@file_get_contents((string)$file), true);
        if (is_array($m) && !empty($m['id'])) {
            $out[(string)$m['id']] = $m;
        }
    }
    uasort($out, static fn(array $a, array $b): int => strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? '')));
    return $out;
}

function build_delete(string $id): void
{
    $dir = build_dir($id);
    if (!is_dir($dir)) {
        throw new AppException('Build not found.');
    }
    remove_dir($dir);
}

/** Remove old uploads/builds/work files according to ENCODER_RETENTION_DAYS (default 7, 0 = keep). */
function cleanup_old_files(): void
{
    $days = getenv('ENCODER_RETENTION_DAYS');
    $days = $days === false || $days === '' ? 7 : (int)$days;
    if ($days <= 0) {
        return;
    }
    $cutoff = time() - $days * 86400;
    foreach ((array)glob(data_path('builds/*'), GLOB_ONLYDIR) as $dir) {
        if ((int)@filemtime((string)$dir) < $cutoff) {
            remove_dir((string)$dir);
        }
    }
    foreach ((array)glob(data_path('uploads/*')) as $path) {
        $path = (string)$path;
        $isDir = is_dir($path);
        $token = $isDir ? basename($path) : basename($path, '.json');
        $dir = data_path('uploads/' . $token);
        $when = (int)@filemtime($isDir ? $path : $dir);
        if ($when > 0 && $when < $cutoff) {
            remove_dir($dir);
            @unlink(data_path('uploads/' . $token . '.json'));
        }
    }
    foreach ((array)glob(data_path('work/*'), GLOB_ONLYDIR) as $dir) {
        if ((int)@filemtime((string)$dir) < time() - 86400) {
            remove_dir((string)$dir);
        }
    }
}

/**
 * Validate options, stage selected files, run Pyp\Encoder, preserve WordPress headers and package a ZIP.
 *
 * @param array $in    normalized POST data (see public/index.php)
 * @param array $project validated pyp project
 * @return array build metadata
 */
function build_create(array $in, string $root, string $sourceLabel, array $project, string $sourceType): array
{
    @set_time_limit(0);
    $root = rtrim($root, DIRECTORY_SEPARATOR);
    $phpExt = array_values(array_unique(array_map('strtolower', parse_token_list((string)($in['php_ext'] ?? 'php,phtml,inc')))));
    if (!$phpExt) {
        $phpExt = ['php', 'phtml', 'inc'];
    }
    foreach ($phpExt as $ext) {
        if (!preg_match('/^[a-z0-9]{1,10}$/', $ext)) {
            throw new AppException("Invalid PHP extension: $ext");
        }
    }
    $dataExt = array_values(array_unique(array_map('strtolower', parse_token_list((string)($in['data_ext'] ?? '')))));
    foreach ($dataExt as $ext) {
        if (!preg_match('/^[a-z0-9]{1,10}$/', $ext)) {
            throw new AppException("Invalid data extension: $ext");
        }
    }
    $exclude = parse_line_list((string)($in['exclude'] ?? ''));

    $serverUrl = trim((string)($in['license_url'] ?? ''));
    if ($serverUrl !== '') {
        $parts = parse_url($serverUrl);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            throw new AppException('The license server URL must be a full http(s):// URL (for example https://licenses.example.com/api/v1/license).');
        }
    }
    $licenseKey = trim((string)($in['license_key'] ?? ''));
    if ($licenseKey !== '') {
        $licenseKey = Pyp\Loader::normalizeKey($licenseKey);
        if (!preg_match(Pyp\Loader::KEY_PATTERN, $licenseKey)) {
            throw new AppException('Invalid baked license key format. Expected PYP-XXXXX-XXXXX-XXXXX-XXXXX-XXXXX.');
        }
    }

    $external = null;
    $externalMeta = null;
    $extType = (string)($in['external_type'] ?? '');
    if ($extType !== '') {
        if (!in_array($extType, ['file', 'env'], true)) {
            throw new AppException('External key type must be file or env.');
        }
        $ref = trim((string)($in['external_ref'] ?? ''));
        if ($ref === '') {
            throw new AppException($extType === 'file' ? 'Enter the path of the external key file on the target server.' : 'Enter the environment variable name for the external key.');
        }
        if ($extType === 'env' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $ref)) {
            throw new AppException('The environment variable name may only contain letters, digits and underscores.');
        }
        $secret = (string)($in['external_value'] ?? '');
        $generated = false;
        if (trim($secret) === '') {
            $secret = base64_encode(random_bytes(24));
            $generated = true;
        }
        $external = ['type' => $extType, 'ref' => $ref, 'secret' => $secret];
        $externalMeta = ['type' => $extType, 'ref' => $ref, 'secret' => $secret, 'generated' => $generated];
    }

    $graceRaw = trim((string)($in['grace'] ?? '259200'));
    if ($graceRaw === '' || !ctype_digit($graceRaw)) {
        throw new AppException('Grace period must be a whole number of seconds (0 or more).');
    }
    $grace = (int)$graceRaw;

    $loaderDir = trim((string)($in['loader_dir'] ?? 'pyp')) ?: 'pyp';
    if (!preg_match('#^[A-Za-z0-9_.-]+(/[A-Za-z0-9_.-]+)*$#', $loaderDir) || str_contains($loaderDir, '..')) {
        throw new AppException('Loader directory must be a relative path without "..".');
    }

    $activationUrl = trim((string)($in['activation_url'] ?? ''));
    if ($activationUrl !== '' && !preg_match('#^(https?://|/)#i', $activationUrl)) {
        throw new AppException('Activation URL must start with http(s):// or /.');
    }

    $messages = [];
    $msgIn = is_array($in['messages'] ?? null) ? $in['messages'] : [];
    foreach (BUILD_MESSAGE_TYPES as $t) {
        $v = trim((string)($msgIn[$t] ?? ''));
        if ($v !== '') {
            $messages[$t] = $v;
        }
    }
    $banner = trim((string)($in['banner'] ?? ''));
    $banner = $banner === '' ? null : $banner;
    $product = trim((string)($in['product'] ?? ''));
    $product = $product === '' ? (string)($project['name'] ?? '') : $product;

    $zipFolder = trim((string)($in['zip_folder'] ?? ''));
    if ($zipFolder !== '' && (!preg_match('/^[A-Za-z0-9._-]{1,80}$/', $zipFolder) || $zipFolder === '.' || $zipFolder === '..')) {
        throw new AppException('ZIP folder name may only contain letters, digits, dots, dashes and underscores (no slashes).');
    }

    // Selection -> concrete files.
    $selected = selected_source_files($root, [
        'sel' => $in['sel'] ?? [],
        'dirs' => $in['dirs'] ?? [],
        'select_all' => $in['select_all'] ?? false,
    ]);

    $id = gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $dir = build_dir($id);
    $work = data_path('work/' . bin2hex(random_bytes(8)));
    $stage = $work . '/src';
    $out = $dir . '/files';
    if (!@mkdir($stage, 0700, true) || !@mkdir($out, 0700, true)) {
        remove_dir($work);
        remove_dir($dir);
        throw new RuntimeException('Cannot create build directories in the data directory.');
    }

    try {
        // Stage only the selected files, so the encoder output contains exactly the selection.
        $wpHeaders = [];
        foreach ($selected as $rel => $abs) {
            if (str_contains($rel, "\0") || str_starts_with($rel, '/') || preg_match('#(^|/)\.\.(/|$)#', $rel)) {
                throw new AppException('Unsafe relative path in selection: ' . e($rel));
            }
            $dst = $stage . '/' . $rel;
            if (!is_dir(dirname($dst)) && !@mkdir(dirname($dst), 0700, true) && !is_dir(dirname($dst))) {
                throw new RuntimeException('Cannot create staging directory.');
            }
            $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
            if (in_array($ext, $phpExt, true)) {
                $code = @file_get_contents($abs);
                if ($code === false) {
                    throw new RuntimeException('Cannot read source file: ' . $rel);
                }
                if (str_starts_with($code, "\xEF\xBB\xBF")) {
                    $code = substr($code, 3); // a BOM would be output before the stub and break redirects
                }
                $header = extract_wp_header($code);
                if ($header !== null) {
                    $wpHeaders[$rel] = $header;
                }
                if (@file_put_contents($dst, $code) === false) {
                    throw new RuntimeException('Cannot write staged source file: ' . $rel);
                }
            } else {
                if (!@copy($abs, $dst)) {
                    throw new RuntimeException('Cannot read source file: ' . $rel);
                }
            }
        }

        $enc = new Pyp\Encoder([
            'project' => $project,
            'product' => $product,
            'server_url' => $serverUrl !== '' ? $serverUrl : null,
            'license' => $licenseKey !== '' ? $licenseKey : null,
            'external' => $external,
            'obfuscate' => !empty($in['obfuscate']),
            'keep_docblocks' => !empty($in['keep_docblocks']),
            'php_ext' => $phpExt,
            'data_ext' => $dataExt,
            'exclude' => $exclude,
            'messages' => $messages,
            'grace' => $grace,
            'loader_dir' => $loaderDir,
            'activation_url' => $activationUrl !== '' ? $activationUrl : null,
            'allow_change' => !empty($in['allow_change']),
            'require_ext' => !empty($in['require_ext']),
            'armor' => empty($in['binary']),
            'banner' => $banner,
        ]);
        $stats = $enc->encodeDirectory($stage, $out);

        // Put WordPress plugin/theme headers back at the top of the encoded main file.
        $wpPreserved = [];
        foreach ($wpHeaders as $rel => $header) {
            $file = $out . '/' . $rel;
            if (!is_file($file)) {
                continue; // excluded by pattern
            }
            $encoded = (string)@file_get_contents($file);
            $pos = strpos($encoded, '<?php');
            if ($pos === false || $pos > 300) {
                continue;
            }
            $new = substr($encoded, 0, $pos + 5) . "\n" . $header . "\n" . substr($encoded, $pos + 5);
            if (@file_put_contents($file, $new) !== false) {
                $wpPreserved[] = $rel;
            }
        }

        $prefix = $zipFolder;
        $zipName = sanitize_folder_name($prefix !== '' ? $prefix : ($sourceType === 'server' ? basename($root) : pathinfo($sourceLabel, PATHINFO_FILENAME))) ?: 'package';
        $zipPath = $dir . '/package.zip';
        $zipped = zip_directory($out, $zipPath, $prefix);

        $meta = [
            'id' => $id,
            'created_at' => gmdate('c'),
            'project_id' => $project['project'],
            'project_name' => (string)($project['name'] ?? ''),
            'product' => $product,
            'source_type' => $sourceType,
            'source_label' => $sourceLabel,
            'source_root' => $root,
            'server_url' => $serverUrl,
            'license_baked' => $licenseKey !== '',
            'stats' => $stats,
            'selected' => count($selected),
            'files_in_package' => $zipped,
            'zip_folder' => $prefix,
            'zip_name' => $zipName . '.zip',
            'zip_bytes' => (int)@filesize($zipPath),
            'warnings' => array_values(array_unique($enc->warnings)),
            'wp_headers' => $wpPreserved,
            'external' => $externalMeta,
            'options' => [
                'php_ext' => $phpExt,
                'data_ext' => $dataExt,
                'exclude' => $exclude,
                'loader_dir' => $loaderDir,
                'obfuscate' => !empty($in['obfuscate']),
                'keep_docblocks' => !empty($in['keep_docblocks']),
                'allow_change' => !empty($in['allow_change']),
                'require_ext' => !empty($in['require_ext']),
                'binary' => !empty($in['binary']),
                'grace' => $grace,
                'activation_url' => $activationUrl,
                'banner' => $banner !== null,
                'messages' => array_keys($messages),
            ],
        ];
        atomic_write($dir . '/meta.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", 0600);
        return $meta;
    } catch (Throwable $e) {
        remove_dir($dir);
        if ($e instanceof InvalidArgumentException || $e instanceof RuntimeException) {
            throw new AppException($e->getMessage(), 0, $e);
        }
        throw $e;
    } finally {
        remove_dir($work);
    }
}
