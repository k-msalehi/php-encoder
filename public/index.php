<?php
declare(strict_types=1);

/**
 * PYP Encoder UI - front controller.
 */

require __DIR__ . '/../src/bootstrap.php';

// ---------------------------------------------------------------------------
// Output helpers
// ---------------------------------------------------------------------------

/** Render a view inside the layout and exit. */
function render_page(string $view, array $vars, string $title, string $active, bool $chrome = true): never
{
    $admin = $chrome ? current_admin() : null;
    $flashes = flash_pull();
    $vars['title'] = $title;
    $vars['active'] = $active;
    $vars['flashes'] = $flashes;
    $vars['admin'] = $admin;
    extract($vars, EXTR_SKIP);
    ob_start();
    require APP_ROOT . '/src/views/' . $view . '.php';
    $content = (string)ob_get_clean();
    require APP_ROOT . '/src/views/layout.php';
    exit;
}

function render_auth(string $view, array $vars, string $title): never
{
    render_page($view, $vars, $title, '', false);
}

function render_error(int $code, string $message, string $detail = ''): never
{
    http_response_code($code);
    $vars = ['code' => $code, 'message' => $message, 'detail' => $detail];
    if (current_admin() !== null) {
        render_page('error', $vars, 'Error ' . $code, '');
    }
    $flashes = [];
    $admin = null;
    $title = 'Error ' . $code;
    $active = '';
    extract($vars);
    ob_start();
    require APP_ROOT . '/src/views/error.php';
    $content = (string)ob_get_clean();
    require APP_ROOT . '/src/views/layout.php';
    exit;
}

// ---------------------------------------------------------------------------
// Login throttling (per client address + username)
// ---------------------------------------------------------------------------

function login_attempt_file(string $username): string
{
    $who = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '|' . strtolower(trim($username));
    return data_path('ratelimit/login-' . hash('sha256', $who) . '.json');
}

function login_attempts(string $username): array
{
    $file = login_attempt_file($username);
    $d = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    if (!is_array($d) || (int)($d['start'] ?? 0) + 900 <= time()) {
        return ['start' => time(), 'n' => 0];
    }
    return ['start' => (int)$d['start'], 'n' => (int)($d['n'] ?? 0)];
}

function login_record_failure(string $username): void
{
    $d = login_attempts($username);
    $d['n']++;
    @file_put_contents(login_attempt_file($username), json_encode($d));
}

// ---------------------------------------------------------------------------
// Bootstrap the request
// ---------------------------------------------------------------------------

try {
    ensure_data_dirs();
    provision_admin_from_env();
    start_admin_session();
} catch (Throwable $e) {
    error_log('PYP Encoder UI: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'PYP Encoder UI is not configured correctly: ' . $e->getMessage() . "\n";
    exit;
}

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header('Cache-Control: no-store');

$page = query_string('page', 'dashboard');

try {
    // -----------------------------------------------------------------------
    // First-run setup
    // -----------------------------------------------------------------------
    if (!admin_exists()) {
        if ($page !== 'setup') {
            redirect(url('setup'));
        }
        $error = '';
        $oldUser = 'admin';
        if (is_post()) {
            require_csrf();
            $oldUser = post_string('username', 'admin') ?: 'admin';
            $pw = (string)($_POST['password'] ?? '');
            $pw2 = (string)($_POST['password_confirm'] ?? '');
            if (!preg_match('/^[A-Za-z0-9._@-]{2,60}$/', $oldUser)) {
                $error = 'Username may contain letters, digits and . _ @ - (2-60 characters).';
            } elseif (strlen($pw) < 10) {
                $error = 'Use a password with at least 10 characters.';
            } elseif (!hash_equals($pw, $pw2)) {
                $error = 'The two passwords do not match.';
            } else {
                $c = settings();
                $c['username'] = $oldUser;
                $c['password_hash'] = password_hash_value($pw);
                $c['created_at'] = gmdate('c');
                settings_save($c);
                admin_login($oldUser);
                flash('success', 'Administrator account created. Welcome to PYP Encoder.');
                redirect(url('dashboard'));
            }
        }
        render_auth('setup', ['error' => $error, 'oldUser' => $oldUser], 'Set up');
    }

    // -----------------------------------------------------------------------
    // Login / logout
    // -----------------------------------------------------------------------
    if ($page === 'logout') {
        if (is_post()) {
            require_csrf();
            admin_logout();
            redirect(url('login'));
        }
        redirect(url('dashboard'));
    }

    $admin = current_admin();
    if ($admin === null) {
        if ($page !== 'login') {
            if ($page !== 'dashboard') {
                $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? null;
            }
            redirect(url('login'));
        }
        $error = '';
        $oldUser = '';
        if (is_post()) {
            require_csrf();
            $oldUser = post_string('username');
            $pw = (string)($_POST['password'] ?? '');
            $attempts = login_attempts($oldUser);
            $c = settings();
            if ($attempts['n'] >= 8) {
                $error = 'Too many failed attempts. Please wait 15 minutes and try again.';
            } elseif ($oldUser === '' || $pw === '') {
                $error = 'Enter your username and password.';
            } elseif (!hash_equals((string)($c['username'] ?? 'admin'), $oldUser) || !password_verify($pw, (string)($c['password_hash'] ?? ''))) {
                login_record_failure($oldUser);
                $error = 'Wrong username or password.';
            } else {
                @unlink(login_attempt_file($oldUser));
                if (password_needs_rehash((string)$c['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
                    $c['password_hash'] = password_hash_value($pw);
                    settings_save($c);
                }
                admin_login($oldUser);
                $after = $_SESSION['after_login'] ?? null;
                unset($_SESSION['after_login']);
                redirect(is_string($after) && str_starts_with($after, '/') && !str_starts_with($after, '//') ? $after : url('dashboard'));
            }
        }
        render_auth('login', ['error' => $error, 'oldUser' => $oldUser], 'Sign in');
    }

    if ($page === 'login' || $page === 'setup') {
        redirect(url('dashboard'));
    }

    // -----------------------------------------------------------------------
    // Authenticated routes
    // -----------------------------------------------------------------------
    switch ($page) {
        // -------------------------------------------------------------------
        case 'dashboard':
            $projects = projects_all();
            $store = license_store_load();
            $licenses = [];
            foreach ($store['licenses'] as $key => $l) {
                if (is_array($l)) {
                    $licenses[$key] = ['key' => (string)$key, 'data' => $l, 'status' => license_status($l)];
                }
            }
            $counts = ['active' => 0, 'expired' => 0, 'revoked' => 0];
            foreach ($licenses as $l) {
                $counts[$l['status']]++;
            }
            $builds = builds_all();
            $checks = [
                ['PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '8.1.0', '>='), 'Encoder needs PHP 8.1+'],
                ['sodium extension', extension_loaded('sodium'), 'Required for encryption and signing'],
                ['tokenizer extension', extension_loaded('tokenizer'), 'Required for obfuscation'],
                ['zip extension', class_exists('ZipArchive'), 'Required to build download packages'],
                ['Data directory writable', is_writable(DATA_DIR), DATA_DIR],
                ['Source folders accessible', source_roots() !== [], implode(', ', source_roots())],
            ];
            render_page('dashboard', [
                'projectCount' => count($projects),
                'licenseCount' => count($licenses),
                'licenseCounts' => $counts,
                'buildCount' => count($builds),
                'recentBuilds' => array_slice($builds, 0, 4, true),
                'checks' => $checks,
                'endpoint' => builtin_license_url(),
            ], 'Dashboard', 'dashboard');
            break;

        // -------------------------------------------------------------------
        case 'encode':
            if (is_post()) {
                require_csrf();
                $action = post_string('action', 'encode');
                if ($action === 'upload') {
                    try {
                        $meta = upload_from_request('zip');
                        flash('success', 'ZIP uploaded and extracted. Choose the files to encode below.');
                        redirect(url('encode', ['upload' => $meta['token']]));
                    } catch (AppException $e) {
                        flash('error', $e->getMessage());
                        redirect(url('encode'));
                    }
                }
                if ($action === 'encode') {
                    $sourceType = post_string('source_type');
                    $projectId = post_string('project_id');
                    $sourceQuery = [];
                    try {
                        if ($sourceType === 'server') {
                            $root = resolve_allowed_dir(post_string('source_path'));
                            if ($root === null) {
                                throw new AppException('The source folder is not inside the allowed source folders.');
                            }
                            $label = basename($root) ?: $root;
                            $sourceQuery = ['source_path' => $root];
                        } elseif ($sourceType === 'upload') {
                            $token = post_string('upload');
                            $umeta = upload_meta($token);
                            if ($umeta === null) {
                                throw new AppException('The uploaded ZIP was not found (it may have expired). Upload it again.');
                            }
                            $root = upload_root($umeta);
                            $label = (string)($umeta['top_dir'] ?? '') !== '' ? (string)$umeta['top_dir'] : (string)$umeta['name'];
                            $sourceQuery = ['upload' => $token];
                        } else {
                            throw new AppException('Choose a source folder or upload a ZIP first.');
                        }
                        $project = project_load($projectId);
                        if ($project === null) {
                            throw new AppException('Choose a project.');
                        }
                        $form = [
                            'project_id' => $projectId,
                            'license_url' => post_string('license_url'),
                            'product' => post_string('product'),
                            'license_key' => post_string('license_key'),
                            'php_ext' => post_string('php_ext', 'php,phtml,inc'),
                            'data_ext' => post_string('data_ext'),
                            'exclude' => (string)($_POST['exclude'] ?? ''),
                            'external_type' => post_string('external_type'),
                            'external_ref' => post_string('external_ref'),
                            'external_value' => (string)($_POST['external_value'] ?? ''),
                            'grace' => post_string('grace', '259200'),
                            'loader_dir' => post_string('loader_dir', 'pyp'),
                            'activation_url' => post_string('activation_url'),
                            'banner' => (string)($_POST['banner'] ?? ''),
                            'zip_folder' => post_string('zip_folder'),
                            'messages' => is_array($_POST['messages'] ?? null) ? $_POST['messages'] : [],
                            'obfuscate' => !empty($_POST['obfuscate']),
                            'keep_docblocks' => !empty($_POST['keep_docblocks']),
                            'allow_change' => !empty($_POST['allow_change']),
                            'require_ext' => !empty($_POST['require_ext']),
                            'binary' => !empty($_POST['binary']),
                            'sel' => is_array($_POST['sel'] ?? null) ? $_POST['sel'] : [],
                            'dirs' => is_array($_POST['dirs'] ?? null) ? $_POST['dirs'] : [],
                            'select_all' => !empty($_POST['select_all']),
                        ];
                        $meta = build_create($form, $root, $label, $project, $sourceType);
                        $serverUrl = trim((string)$form['license_url']);
                        project_set_license_url($projectId, $serverUrl === builtin_license_url() ? '' : $serverUrl);
                        flash('success', 'Encoded ' . (int)$meta['stats']['php'] . ' PHP file(s) and built the ZIP package.');
                        redirect(url('build', ['id' => $meta['id']]));
                    } catch (AppException $e) {
                        $_SESSION['encode_old'] = array_merge($_POST, ['project_id' => $projectId]);
                        flash('error', $e->getMessage());
                        redirect(url('encode', array_merge($sourceQuery, $projectId !== '' ? ['project' => $projectId] : [])));
                    }
                }
                flash('error', 'Unknown action.');
                redirect(url('encode'));
            }

            cleanup_old_files();
            $sourceError = '';
            $source = null;
            $uploadQ = query_string('upload');
            $pathQ = query_string('source_path');
            if ($uploadQ !== '') {
                $umeta = upload_meta($uploadQ);
                if ($umeta === null) {
                    $sourceError = 'That uploaded ZIP was not found or has expired. Upload it again.';
                } else {
                    $topDir = (string)($umeta['top_dir'] ?? '');
                    $source = [
                        'type' => 'upload', 'root' => upload_root($umeta),
                        'label' => $topDir !== '' ? $topDir : (string)$umeta['name'],
                        'original' => (string)$umeta['name'],
                        'param' => 'upload', 'value' => $uploadQ, 'default_prefix' => upload_default_prefix($umeta),
                    ];
                }
            } elseif ($pathQ !== '') {
                $dir = resolve_allowed_dir($pathQ);
                if ($dir === null) {
                    $sourceError = 'That folder was not found or is outside the allowed source folders (' . implode(', ', source_roots()) . ').';
                } else {
                    $source = [
                        'type' => 'server', 'root' => $dir, 'label' => basename($dir) ?: $dir,
                        'param' => 'source_path', 'value' => $dir, 'default_prefix' => sanitize_folder_name(basename($dir) ?: 'package') ?: 'package',
                    ];
                }
            }

            $projects = projects_all();
            $projectId = query_string('project');
            if ($projectId === '' || !isset($projects[$projectId])) {
                $projectId = array_key_first($projects) ?? '';
            }
            $old = $_SESSION['encode_old'] ?? null;
            unset($_SESSION['encode_old']);
            $project = $projectId !== '' ? $projects[$projectId]['project'] : null;
            $projectMeta = $projectId !== '' ? $projects[$projectId]['meta'] : [];
            $defaultUrl = (string)($projectMeta['license_url'] ?? '') ?: builtin_license_url();
            $form = [
                'project_id' => $projectId,
                'license_url' => $defaultUrl,
                'product' => (string)($projectMeta['product'] ?? '') ?: (string)($project['name'] ?? ''),
                'license_key' => '', 'php_ext' => 'php,phtml,inc', 'data_ext' => '', 'exclude' => '',
                'external_type' => '', 'external_ref' => '', 'external_value' => '',
                'grace' => '259200', 'loader_dir' => 'pyp', 'activation_url' => '', 'banner' => '',
                'zip_folder' => $source['default_prefix'] ?? '', 'messages' => [],
                'obfuscate' => true, 'keep_docblocks' => false, 'allow_change' => false, 'require_ext' => false, 'binary' => false,
            ];
            if (is_array($old)) {
                foreach ($form as $k => $v) {
                    if ($k === 'zip_folder' && ($old[$k] ?? '') === '' && isset($source['default_prefix'])) {
                        continue;
                    }
                    if (array_key_exists($k, $old)) {
                        $form[$k] = $k === 'messages' ? (is_array($old[$k]) ? $old[$k] : []) : (is_bool($v) ? !empty($old[$k]) : (string)$old[$k]);
                    } elseif (is_bool($v)) {
                        $form[$k] = false; // unchecked checkboxes are absent from $_POST
                    }
                }
                if (isset($old['project_id']) && isset($projects[$old['project_id']])) {
                    $form['project_id'] = (string)$old['project_id'];
                }
            }
            if ($form['zip_folder'] === '' && isset($source['default_prefix'])) {
                $form['zip_folder'] = $source['default_prefix'];
            }
            $phpExtPreview = array_values(array_filter(array_map('trim', explode(',', strtolower($form['php_ext'])))));
            if (!$phpExtPreview) {
                $phpExtPreview = ['php', 'phtml', 'inc'];
            }
            $tree = $source !== null ? source_tree($source['root']) : null;
            $browse = $source === null ? browse_state(query_string('browse')) : null;
            $projectDefaults = [];
            foreach ($projects as $pid => $p) {
                $projectDefaults[$pid] = [
                    'url' => (string)($p['meta']['license_url'] ?? '') ?: builtin_license_url(),
                    'product' => (string)($p['meta']['product'] ?? '') ?: (string)$p['project']['name'],
                ];
            }
            render_page('encode', [
                'projects' => $projects,
                'projectId' => $projectId,
                'projectDefaults' => $projectDefaults,
                'form' => $form,
                'source' => $source,
                'sourceError' => $sourceError,
                'tree' => $tree,
                'phpExtPreview' => $phpExtPreview,
                'browse' => $browse,
                'roots' => source_roots(),
                'allowedLicenseUrl' => builtin_license_url(),
                'uploadLimit' => ini_get('upload_max_filesize'),
            ], 'Encode', 'encode');
            break;

        // -------------------------------------------------------------------
        case 'build':
            $meta = build_load(query_string('id'));
            if ($meta === null) {
                render_error(404, 'Build not found.', 'It may have been deleted or removed by automatic cleanup.');
            }
            render_page('build', ['meta' => $meta, 'endpoint' => builtin_license_url()], 'Build ' . $meta['id'], 'builds');
            break;

        // -------------------------------------------------------------------
        case 'builds':
            if (is_post()) {
                require_csrf();
                if (post_string('action') === 'delete') {
                    try {
                        build_delete(post_string('id'));
                        flash('success', 'Build deleted.');
                    } catch (AppException $e) {
                        flash('error', $e->getMessage());
                    }
                }
                redirect(url('builds'));
            }
            if (query_string('download') !== '') {
                $meta = build_load(query_string('download'));
                if ($meta === null) {
                    render_error(404, 'Build not found.');
                }
                $zip = build_dir((string)$meta['id']) . '/package.zip';
                if (!is_file($zip)) {
                    render_error(404, 'The ZIP package for this build is missing.');
                }
                $filename = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string)($meta['zip_name'] ?? 'package.zip')) ?: 'package.zip';
                header('Content-Type: application/zip');
                header('Content-Length: ' . filesize($zip));
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                readfile($zip);
                exit;
            }
            cleanup_old_files();
            render_page('builds', ['builds' => builds_all(), 'endpoint' => builtin_license_url()], 'Builds', 'builds');
            break;

        // -------------------------------------------------------------------
        case 'projects':
            if (is_post()) {
                require_csrf();
                $action = post_string('action');
                try {
                    if ($action === 'create') {
                        $p = project_create(post_string('name'));
                        flash('success', 'Project created: ' . $p['name'] . ' (' . $p['project'] . ').');
                    } elseif ($action === 'import') {
                        $json = '';
                        if (isset($_FILES['project_file']) && is_array($_FILES['project_file']) && (int)($_FILES['project_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
                            && is_uploaded_file((string)$_FILES['project_file']['tmp_name'])) {
                            $json = (string)file_get_contents((string)$_FILES['project_file']['tmp_name']);
                        } else {
                            $json = (string)($_POST['project_json'] ?? '');
                        }
                        if (trim($json) === '') {
                            throw new AppException('Choose a pyp.project.json file or paste its JSON contents.');
                        }
                        $p = project_import($json);
                        flash('success', 'Project imported: ' . $p['name'] . ' (' . $p['project'] . ').');
                    } elseif ($action === 'delete') {
                        project_delete(post_string('id'));
                        flash('success', 'Project deleted.');
                    }
                } catch (AppException $e) {
                    flash('error', $e->getMessage());
                }
                redirect(url('projects'));
            }
            if (query_string('download') !== '') {
                $id = query_string('download');
                try {
                    $json = project_export_json($id);
                } catch (AppException $e) {
                    render_error(404, $e->getMessage());
                }
                header('Content-Type: application/json');
                header('Content-Length: ' . strlen($json));
                header('Content-Disposition: attachment; filename="pyp.project.json"');
                echo $json;
                exit;
            }
            $projects = projects_all();
            $licenseCounts = [];
            try {
                foreach (license_store_load()['licenses'] as $l) {
                    $pid = (string)($l['project'] ?? '');
                    $licenseCounts[$pid] = ($licenseCounts[$pid] ?? 0) + 1;
                }
            } catch (Throwable $e) {
                // project list is still usable when the license store is unreadable
            }
            render_page('projects', ['projects' => $projects, 'licenseCounts' => $licenseCounts, 'endpoint' => builtin_license_url()], 'Projects', 'projects');
            break;

        // -------------------------------------------------------------------
        case 'licenses':
            $storeError = '';
            $licenses = [];
            try {
                $store = license_store_load();
                foreach ($store['licenses'] as $key => $l) {
                    if (is_array($l)) {
                        $licenses[(string)$key] = ['key' => (string)$key, 'data' => $l, 'status' => license_status($l)];
                    }
                }
            } catch (Throwable $e) {
                $storeError = 'The license store could not be read: ' . $e->getMessage();
            }
            uasort($licenses, static fn(array $a, array $b): int => strcmp((string)($b['data']['created_at'] ?? ''), (string)($a['data']['created_at'] ?? '')));
            $projects = projects_all();
            $filter = query_string('project');
            $shown = $filter === '' ? $licenses : array_filter($licenses, static fn(array $l): bool => ($l['data']['project'] ?? '') === $filter);
            render_page('licenses', [
                'licenses' => $shown, 'total' => count($licenses), 'projects' => $projects, 'filter' => $filter,
                'storeError' => $storeError, 'endpoint' => builtin_license_url(),
            ], 'Licenses & domains', 'licenses');
            break;

        // -------------------------------------------------------------------
        case 'license':
            $projects = projects_all();
            $key = Pyp\Loader::normalizeKey(query_string('id'));
            $action = query_string('action', 'view');

            // Delete (POST, from the detail page)
            if (is_post() && post_string('action') === 'delete') {
                require_csrf();
                try {
                    $found = license_find(post_string('id'));
                    if ($found === null) {
                        throw new AppException('License not found.');
                    }
                    license_delete($found['key']);
                    flash('success', 'License deleted.');
                } catch (AppException $e) {
                    flash('error', $e->getMessage());
                }
                redirect(url('licenses'));
            }

            if ($key === '' || $action === 'new') {
                // Create form
                $selectedProject = $key === '' ? query_string('project') : '';
                if ($selectedProject === '' || !isset($projects[$selectedProject])) {
                    $selectedProject = array_key_first($projects) ?? '';
                }
                $form = [
                    'project' => $selectedProject, 'customer' => '', 'email' => '', 'type' => 'regular',
                    'expires_at' => '', 'support_until' => '', 'updates_until' => '',
                    'domains' => '', 'ips' => '', 'macs' => '', 'paths' => '',
                    'ttl' => '3600', 'message' => '', 'note' => '', 'cli' => true,
                ];
                $formError = '';
                if (is_post() && post_string('action') === 'create') {
                    require_csrf();
                    $form['project'] = post_string('project');
                    foreach (['customer', 'email', 'type', 'expires_at', 'support_until', 'updates_until', 'domains', 'ips', 'macs', 'paths', 'ttl', 'message', 'note'] as $f) {
                        $form[$f] = post_string($f);
                    }
                    $form['cli'] = !empty($_POST['cli']);
                    try {
                        $newKey = license_create($form['project'], $form);
                        flash('success', 'License created. Copy the key and send it to your customer.');
                        redirect(url('license', ['id' => $newKey]));
                    } catch (AppException $e) {
                        $formError = $e->getMessage();
                    }
                }
                if (!$projects && $formError === '') {
                    $formError = 'Create a project first — every license belongs to a project.';
                }
                render_page('license_form', [
                    'mode' => 'new', 'form' => $form, 'formError' => $formError, 'projects' => $projects,
                    'key' => '', 'endpoint' => builtin_license_url(),
                ], 'New license', 'licenses');
                break;
            }

            $found = license_find($key);
            if ($found === null) {
                render_error(404, 'License not found.', 'It may have been deleted. Check the key and try again.');
            }
            $lic = $found['data'];
            $key = $found['key'];

            if (is_post()) {
                require_csrf();
                $postAction = post_string('action');
                if ($postAction === 'update') {
                    $form = ['project' => (string)($lic['project'] ?? '')];
                    foreach (['customer', 'email', 'type', 'expires_at', 'support_until', 'updates_until', 'domains', 'ips', 'macs', 'paths', 'ttl', 'message', 'note'] as $f) {
                        $form[$f] = post_string($f);
                    }
                    $form['cli'] = !empty($_POST['cli']);
                    try {
                        license_update_fields($key, $form);
                        flash('success', 'License saved.');
                        redirect(url('license', ['id' => $key]));
                    } catch (AppException $e) {
                        render_page('license_form', [
                            'mode' => 'edit', 'form' => $form, 'formError' => $e->getMessage(), 'projects' => $projects,
                            'key' => $key, 'endpoint' => builtin_license_url(), 'license' => $lic,
                        ], 'Edit license', 'licenses');
                    }
                }
                try {
                    if ($postAction === 'domain_add') {
                        license_add_domain($key, post_string('domain'));
                        flash('success', 'Domain added to the allowed domains.');
                        redirect(url('license', ['id' => $key]) . '#domains');
                    } elseif ($postAction === 'domain_remove') {
                        license_remove_domain($key, post_string('domain'));
                        flash('success', 'Domain removed from the allowed domains.');
                        redirect(url('license', ['id' => $key]) . '#domains');
                    } elseif ($postAction === 'revoke' || $postAction === 'restore') {
                        license_set_revoked($key, $postAction === 'revoke');
                        flash('success', $postAction === 'revoke'
                            ? 'License revoked. Installations are refused once their cached license answer expires.'
                            : 'License restored.');
                        redirect(url('license', ['id' => $key]));
                    }
                } catch (AppException $e) {
                    flash('error', $e->getMessage());
                    redirect(url('license', ['id' => $key]) . ($postAction === 'domain_add' || $postAction === 'domain_remove' ? '#domains' : ''));
                }
                redirect(url('license', ['id' => $key]));
            }

            if ($action === 'edit') {
                $form = [
                    'project' => (string)($lic['project'] ?? ''),
                    'customer' => (string)($lic['customer'] ?? ''),
                    'email' => (string)($lic['email'] ?? ''),
                    'type' => (string)($lic['type'] ?? ''),
                    'expires_at' => license_iso_to_date($lic['expires_at'] ?? null),
                    'support_until' => license_iso_to_date($lic['support_until'] ?? null),
                    'updates_until' => license_iso_to_date($lic['updates_until'] ?? null),
                    'domains' => implode("\n", array_map('strval', (array)($lic['domains'] ?? []))),
                    'ips' => implode("\n", array_map('strval', (array)($lic['ips'] ?? []))),
                    'macs' => implode("\n", array_map('strval', (array)($lic['macs'] ?? []))),
                    'paths' => implode("\n", array_map('strval', (array)($lic['paths'] ?? []))),
                    'ttl' => (string)($lic['ttl'] ?? 3600),
                    'message' => (string)($lic['message'] ?? ''),
                    'note' => (string)($lic['note'] ?? ''),
                    'cli' => ($lic['cli'] ?? true) !== false,
                ];
                render_page('license_form', [
                    'mode' => 'edit', 'form' => $form, 'formError' => '', 'projects' => $projects,
                    'key' => $key, 'endpoint' => builtin_license_url(), 'license' => $lic,
                ], 'Edit license', 'licenses');
                break;
            }

            render_page('license_show', [
                'license' => $lic, 'key' => $key, 'status' => license_status($lic), 'projects' => $projects,
                'endpoint' => builtin_license_url(),
            ], 'License', 'licenses');
            break;

        // -------------------------------------------------------------------
        case 'guide':
            render_page('guide', ['endpoint' => builtin_license_url(), 'baseUrl' => base_url()], 'License server guide', 'guide');
            break;

        // -------------------------------------------------------------------
        case 'settings':
            if (is_post()) {
                require_csrf();
                $action = post_string('action');
                try {
                    if ($action === 'save_base_url') {
                        $url = post_string('base_url');
                        if ($url !== '') {
                            $url = rtrim($url, '/');
                            $parts = parse_url($url);
                            if (!in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true) || empty($parts['host'])) {
                                throw new AppException('Enter a full URL such as https://tools.example.com (or leave it empty to detect it automatically).');
                            }
                        }
                        $c = settings();
                        $c['base_url'] = $url;
                        settings_save($c);
                        flash('success', 'Public base URL saved.');
                    } elseif ($action === 'change_password') {
                        $c = settings();
                        $current = (string)($_POST['current_password'] ?? '');
                        $new = (string)($_POST['new_password'] ?? '');
                        $confirm = (string)($_POST['new_password_confirm'] ?? '');
                        if (!password_verify($current, (string)($c['password_hash'] ?? ''))) {
                            throw new AppException('The current password is wrong.');
                        }
                        if (strlen($new) < 10) {
                            throw new AppException('Use a new password with at least 10 characters.');
                        }
                        if (!hash_equals($new, $confirm)) {
                            throw new AppException('The two new passwords do not match.');
                        }
                        $c['password_hash'] = password_hash_value($new);
                        settings_save($c);
                        session_regenerate_id(true);
                        flash('success', 'Password changed.');
                    }
                } catch (AppException $e) {
                    flash('error', $e->getMessage());
                }
                redirect(url('settings'));
            }
            render_page('settings', [
                'endpoint' => builtin_license_url(), 'baseUrl' => base_url(), 'roots' => source_roots(),
                'retentionDays' => (int)(getenv('ENCODER_RETENTION_DAYS') !== false && getenv('ENCODER_RETENTION_DAYS') !== '' ? getenv('ENCODER_RETENTION_DAYS') : 7),
                'dataDir' => DATA_DIR,
            ], 'Settings', 'settings');
            break;

        default:
            render_error(404, 'Page not found.', 'The page you requested does not exist.');
    }
} catch (AppException $e) {
    render_error(400, $e->getMessage());
} catch (Throwable $e) {
    error_log('PYP Encoder UI error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    render_error(500, 'Something went wrong while handling the request.', getenv('ENCODER_DEBUG') ? $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')' : 'The error was logged on the server.');
}
