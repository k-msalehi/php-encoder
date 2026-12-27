<?php
declare(strict_types=1);

/**
 * Projects (pyp.project.json) and the built-in license store (data/licenses.json, handled by the
 * reference PYP\LicenseServer class from the encoder package).
 */

// ---------------------------------------------------------------------------
// Projects
// ---------------------------------------------------------------------------

function project_generate(string $name): array
{
    $kp = sodium_crypto_sign_keypair();
    return [
        'project' => 'prj_' . bin2hex(random_bytes(6)),
        'name' => $name,
        'secret' => base64_encode(random_bytes(32)),
        'sign_public' => base64_encode(sodium_crypto_sign_publickey($kp)),
        'sign_secret' => base64_encode(sodium_crypto_sign_secretkey($kp)),
    ];
}

/** Validate a pyp.project.json structure and return the normalized project array. */
function project_validate(mixed $p): array
{
    if (!is_array($p)) {
        throw new AppException('The project file is not valid JSON.');
    }
    $id = is_string($p['project'] ?? null) ? $p['project'] : '';
    $name = is_string($p['name'] ?? null) ? trim($p['name']) : '';
    $secret = is_string($p['secret'] ?? null) ? base64_decode($p['secret'], true) : false;
    $pub = is_string($p['sign_public'] ?? null) ? base64_decode($p['sign_public'], true) : false;
    $sec = is_string($p['sign_secret'] ?? null) ? base64_decode($p['sign_secret'], true) : false;
    if (!preg_match('/^[A-Za-z0-9_-]{4,64}$/', $id)) {
        throw new AppException('The project file has an invalid project id.');
    }
    if ($secret === false || strlen($secret) !== 32) {
        throw new AppException('The project file has an invalid secret (expected 32 bytes, base64).');
    }
    if ($pub === false || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
        || $sec === false || strlen($sec) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        throw new AppException('The project file has an invalid Ed25519 signing key pair.');
    }
    if (!hash_equals(sodium_crypto_sign_publickey_from_secretkey($sec), $pub)) {
        throw new AppException('The project signing keys do not belong together.');
    }
    if ($name === '') {
        $name = $id;
    }
    if (mb_strlen($name) > 100) {
        throw new AppException('The project name can have at most 100 characters.');
    }
    return [
        'project' => $id,
        'name' => $name,
        'secret' => base64_encode($secret),
        'sign_public' => base64_encode($pub),
        'sign_secret' => base64_encode($sec),
    ];
}

function project_file(string $id): string
{
    if (!project_valid_id($id)) {
        throw new AppException('Invalid project id.');
    }
    return data_path('projects/' . $id . '.json');
}

function project_meta_file(string $id): string
{
    return data_path('projects/' . $id . '.meta.json');
}

function project_meta_load(string $id): array
{
    $file = project_meta_file($id);
    $m = is_file($file) ? json_decode((string)@file_get_contents($file), true) : [];
    return array_merge(['license_url' => '', 'product' => '', 'created_at' => null, 'updated_at' => null], is_array($m) ? $m : []);
}

function project_meta_save(string $id, array $meta): void
{
    $meta['updated_at'] = gmdate('c');
    atomic_write(project_meta_file($id), json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", 0600);
}

function project_load(string $id): ?array
{
    if (!project_valid_id($id)) {
        return null;
    }
    $file = project_file($id);
    if (!is_file($file)) {
        return null;
    }
    $p = json_decode((string)@file_get_contents($file), true);
    return is_array($p) ? $p : null;
}

/** @return array<string, array> project id => ['project'=>array, 'meta'=>array, 'updated'=>int] */
function projects_all(): array
{
    $out = [];
    foreach ((array)glob(data_path('projects/*.json')) as $file) {
        if (str_ends_with((string)$file, '.meta.json')) {
            continue;
        }
        $id = basename((string)$file, '.json');
        $p = project_load($id);
        if ($p === null) {
            continue;
        }
        $out[$id] = ['project' => $p, 'meta' => project_meta_load($id), 'updated' => (int)@filemtime((string)$file)];
    }
    uasort($out, static fn(array $a, array $b): int => strcasecmp((string)$a['project']['name'], (string)$b['project']['name']));
    return $out;
}

/** Create a new project from scratch, save it and register it with the built-in license store. */
function project_create(string $name): array
{
    $name = trim($name);
    if ($name === '') {
        throw new AppException('Please enter a project name.');
    }
    if (mb_strlen($name) > 100) {
        throw new AppException('The project name can have at most 100 characters.');
    }
    $p = project_validate(project_generate($name));
    project_save_new($p, ['license_url' => '', 'product' => $p['name'], 'created_at' => gmdate('c')]);
    return $p;
}

function project_save_new(array $project, array $meta): void
{
    ensure_data_dirs();
    $id = $project['project'];
    if (is_file(project_file($id))) {
        throw new AppException("A project with the id {$id} already exists. Delete it first or import under a different project.");
    }
    atomic_write(project_file($id), json_encode($project, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", 0600);
    project_meta_save($id, $meta);
    license_store_sync_project($project);
}

/** Import a pyp.project.json (array or JSON text). */
function project_import(string|array $data): array
{
    if (is_string($data)) {
        $data = json_decode($data, true);
    }
    $p = project_validate($data);
    if (is_file(project_file($p['project']))) {
        throw new AppException("The project {$p['project']} already exists in this encoder. Delete it first if you really want to re-import it.");
    }
    project_save_new($p, ['license_url' => '', 'product' => $p['name'], 'created_at' => gmdate('c')]);
    return $p;
}

/** JSON text of pyp.project.json for download. Contains secrets. */
function project_export_json(string $id): string
{
    $p = project_load($id);
    if ($p === null) {
        throw new AppException('Project not found.');
    }
    return json_encode($p, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
}

function project_set_license_url(string $id, string $url): void
{
    $meta = project_meta_load($id);
    if ($meta['license_url'] !== $url) {
        $meta['license_url'] = $url;
        project_meta_save($id, $meta);
    }
}

/** Delete a project. Refuses while licenses exist for it. */
function project_delete(string $id): void
{
    if (project_load($id) === null) {
        throw new AppException('Project not found.');
    }
    $count = 0;
    foreach (license_store_load()['licenses'] as $l) {
        if (($l['project'] ?? '') === $id) {
            $count++;
        }
    }
    if ($count > 0) {
        throw new AppException("This project still has $count license(s). Delete those licenses first.");
    }
    @unlink(project_file($id));
    @unlink(project_meta_file($id));
    license_store()->update(static function (array &$d) use ($id): void {
        unset($d['projects'][$id]);
    });
}

// ---------------------------------------------------------------------------
// Built-in license store (compatible with Pyp\LicenseServer / pyp.server.json)
// ---------------------------------------------------------------------------

function license_store(): Pyp\LicenseServer
{
    ensure_data_dirs();
    $limit = getenv('PYP_RATE_LIMIT');
    $limit = $limit === false || $limit === '' ? 120 : max(0, (int)$limit);
    return new Pyp\LicenseServer(data_path('licenses.json'), $limit);
}

/** @return array{projects: array, licenses: array} */
function license_store_load(): array
{
    return license_store()->load();
}

/** Make sure the built-in license endpoint knows this project's keys. */
function license_store_sync_project(array $project): void
{
    license_store()->update(static function (array &$d) use ($project): void {
        $d['projects'][$project['project']] = [
            'name' => (string)($project['name'] ?? ''),
            'secret' => $project['secret'],
            'sign_secret' => $project['sign_secret'],
        ];
    });
}

function license_find(string $key): ?array
{
    $key = Pyp\Loader::normalizeKey($key);
    $all = license_store_load();
    $lic = $all['licenses'][$key] ?? null;
    return is_array($lic) ? ['key' => $key, 'data' => $lic] : null;
}

function license_status(array $lic): string
{
    if (!empty($lic['revoked'])) {
        return 'revoked';
    }
    if (!empty($lic['expires_at'])) {
        $ts = strtotime((string)$lic['expires_at']);
        if ($ts === false || $ts < time()) {
            return 'expired';
        }
    }
    return 'active';
}

/** @return string[] */
function parse_token_list(string $raw): array
{
    $parts = preg_split('/[\s,;]+/', trim($raw)) ?: [];
    return array_values(array_unique(array_filter(array_map('trim', $parts), 'strlen')));
}

/** @return string[] */
function parse_line_list(string $raw): array
{
    $parts = preg_split('/\r\n|\r|\n/', trim($raw)) ?: [];
    return array_values(array_unique(array_filter(array_map('trim', $parts), 'strlen')));
}

/**
 * Validate and normalize one domain pattern (example.com, *.example.com).
 * @return string
 */
function normalize_domain(string $domain): string
{
    $d = strtolower(trim($domain));
    if ($d === '') {
        throw new AppException('Please enter a domain.');
    }
    $re = '/^(\*\.)?[a-z0-9]([a-z0-9-]{0,62}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,62}[a-z0-9])?)*$/';
    if (!preg_match($re, $d) && !filter_var($d, FILTER_VALIDATE_IP)) {
        throw new AppException("Invalid domain: $d — use a hostname like example.com or a wildcard like *.example.com (no http://, port or path).");
    }
    return $d;
}

/** @return string[] */
function parse_domains(string $raw): array
{
    $out = [];
    foreach (parse_token_list($raw) as $d) {
        $out[] = normalize_domain($d);
    }
    return array_values(array_unique($out));
}

function license_date_to_iso(string $value, string $label): ?string
{
    $v = trim($value);
    if ($v === '') {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v, new DateTimeZone('UTC'));
    if (!$d || $d->format('Y-m-d') !== $v) {
        throw new AppException("Please enter the $label as YYYY-MM-DD.");
    }
    return $v . 'T23:59:59Z';
}

function license_iso_to_date(?string $iso): string
{
    return $iso ? substr((string)$iso, 0, 10) : '';
}

/**
 * Validate license form input and return the stored fields.
 * @return array<string, mixed>
 */
function license_input(array $in): array
{
    $domains = parse_domains((string)($in['domains'] ?? ''));

    $ips = parse_token_list((string)($in['ips'] ?? ''));
    foreach ($ips as $ip) {
        [$addr, $bits] = array_pad(explode('/', $ip, 2), 2, null);
        $max = str_contains((string)$addr, ':') ? 128 : 32;
        if (!filter_var($addr, FILTER_VALIDATE_IP) || ($bits !== null && (!ctype_digit((string)$bits) || (int)$bits > $max))) {
            throw new AppException("Invalid IP address or CIDR range: $ip");
        }
    }

    $macs = array_map(static fn(string $m): string => strtolower(str_replace('-', ':', $m)), parse_token_list((string)($in['macs'] ?? '')));
    foreach ($macs as $mac) {
        if (!preg_match('/^([0-9a-f]{2}:){5}[0-9a-f]{2}$/', $mac)) {
            throw new AppException("Invalid MAC address: $mac");
        }
    }

    $paths = [];
    foreach (parse_line_list((string)($in['paths'] ?? '')) as $p) {
        $p = str_replace('\\', '/', $p);
        $p = rtrim($p, '/') ?: '/';
        if (!preg_match('#^(/|[A-Za-z]:/)[^\x00-\x1f*]*(/\*)?$#', $p)) {
            throw new AppException("Invalid installation path: $p — use an absolute path, optionally ending in /*");
        }
        $paths[] = $p;
    }
    $paths = array_values(array_unique($paths));

    $type = trim((string)($in['type'] ?? ''));
    if (mb_strlen($type) > 50) {
        throw new AppException('The license type can have at most 50 characters.');
    }
    $customer = trim((string)($in['customer'] ?? ''));
    if (mb_strlen($customer) > 200) {
        throw new AppException('The customer name can have at most 200 characters.');
    }
    $email = trim((string)($in['email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new AppException('Please enter a valid e-mail address or leave it empty.');
    }
    $message = trim((string)($in['message'] ?? ''));
    if (mb_strlen($message) > 500) {
        throw new AppException('The refused message can have at most 500 characters.');
    }
    $note = trim((string)($in['note'] ?? ''));
    if (mb_strlen($note) > 2000) {
        throw new AppException('The note can have at most 2000 characters.');
    }

    $ttl = (int)($in['ttl'] ?? 3600);
    if ($ttl < 0 || $ttl > 604800) {
        throw new AppException('The cache time must be between 0 and 604800 seconds (7 days).');
    }

    return [
        'customer' => $customer,
        'email' => $email,
        'type' => $type === '' ? null : $type,
        'expires_at' => license_date_to_iso((string)($in['expires_at'] ?? ''), 'expiry date'),
        'support_until' => license_date_to_iso((string)($in['support_until'] ?? ''), 'support end date'),
        'updates_until' => license_date_to_iso((string)($in['updates_until'] ?? ''), 'updates end date'),
        'domains' => $domains,
        'ips' => $ips,
        'macs' => $macs,
        'paths' => $paths,
        'cli' => !empty($in['cli']),
        'message' => $message === '' ? null : $message,
        'note' => $note,
        'ttl' => $ttl,
    ];
}

/** Create a license for a project in the built-in store. Returns the new key. */
function license_create(string $projectId, array $in): string
{
    $project = project_load($projectId);
    if ($project === null) {
        throw new AppException('Project not found.');
    }
    $fields = license_input($in);
    $key = Pyp\LicenseServer::generateKey();
    $now = gmdate('c');
    license_store()->update(static function (array &$d) use ($project, $fields, $key, $now): void {
        $d['projects'][$project['project']] = [
            'name' => (string)($project['name'] ?? ''),
            'secret' => $project['secret'],
            'sign_secret' => $project['sign_secret'],
        ];
        $d['licenses'][$key] = [
            'project' => $project['project'],
            'id' => 'lic_' . bin2hex(random_bytes(4)),
        ] + $fields + [
            'revoked' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    });
    return $key;
}

function license_update_fields(string $key, array $in): void
{
    $key = Pyp\Loader::normalizeKey($key);
    $fields = license_input($in);
    $found = license_store()->update(static function (array &$d) use ($key, $fields): bool {
        if (!isset($d['licenses'][$key]) || !is_array($d['licenses'][$key])) {
            return false;
        }
        $keep = [
            'project' => $d['licenses'][$key]['project'] ?? '',
            'id' => $d['licenses'][$key]['id'] ?? '',
            'revoked' => !empty($d['licenses'][$key]['revoked']),
            'created_at' => $d['licenses'][$key]['created_at'] ?? gmdate('c'),
        ];
        $d['licenses'][$key] = $keep + $fields + ['updated_at' => gmdate('c')];
        return true;
    });
    if (!$found) {
        throw new AppException('License not found.');
    }
}

function license_set_revoked(string $key, bool $revoked): void
{
    $key = Pyp\Loader::normalizeKey($key);
    $found = license_store()->update(static function (array &$d) use ($key, $revoked): bool {
        if (!isset($d['licenses'][$key]) || !is_array($d['licenses'][$key])) {
            return false;
        }
        $d['licenses'][$key]['revoked'] = $revoked;
        $d['licenses'][$key]['updated_at'] = gmdate('c');
        return true;
    });
    if (!$found) {
        throw new AppException('License not found.');
    }
}

function license_delete(string $key): void
{
    $key = Pyp\Loader::normalizeKey($key);
    $found = license_store()->update(static function (array &$d) use ($key): bool {
        if (!isset($d['licenses'][$key])) {
            return false;
        }
        unset($d['licenses'][$key]);
        return true;
    });
    if (!$found) {
        throw new AppException('License not found.');
    }
}

function license_add_domain(string $key, string $domain): void
{
    $key = Pyp\Loader::normalizeKey($key);
    $domain = normalize_domain($domain);
    $result = license_store()->update(static function (array &$d) use ($key, $domain): string {
        if (!isset($d['licenses'][$key]) || !is_array($d['licenses'][$key])) {
            return 'missing';
        }
        $domains = array_values((array)($d['licenses'][$key]['domains'] ?? []));
        if (in_array($domain, $domains, true)) {
            return 'duplicate';
        }
        $domains[] = $domain;
        $d['licenses'][$key]['domains'] = $domains;
        $d['licenses'][$key]['updated_at'] = gmdate('c');
        return 'ok';
    });
    if ($result === 'missing') {
        throw new AppException('License not found.');
    }
    if ($result === 'duplicate') {
        throw new AppException("The domain $domain is already allowed by this license.");
    }
}

function license_remove_domain(string $key, string $domain): void
{
    $key = Pyp\Loader::normalizeKey($key);
    $domain = strtolower(trim($domain));
    $result = license_store()->update(static function (array &$d) use ($key, $domain): string {
        if (!isset($d['licenses'][$key]) || !is_array($d['licenses'][$key])) {
            return 'missing';
        }
        $domains = array_values((array)($d['licenses'][$key]['domains'] ?? []));
        $left = array_values(array_filter($domains, static fn($x): bool => strtolower((string)$x) !== $domain));
        if (count($left) === count($domains)) {
            return 'absent';
        }
        $d['licenses'][$key]['domains'] = $left;
        $d['licenses'][$key]['updated_at'] = gmdate('c');
        return 'ok';
    });
    if ($result === 'missing') {
        throw new AppException('License not found.');
    }
    if ($result === 'absent') {
        throw new AppException("The domain $domain is not in this license's allowed domains.");
    }
}
