<?php
/** @var string $endpoint @var string $baseUrl */
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Documentation</p>
    <h1>License server setup &amp; use</h1>
    <p class="subtitle">How ProtectYourePHP decides whether encoded files may run, and how to add or remove authorized domains — for the built-in endpoint and for the full PYP License Server.</p>
  </div>
</div>

<div class="guide-layout">
  <nav class="toc card" aria-label="On this page">
    <strong>On this page</strong>
    <a href="#how">1. How licensing works</a>
    <a href="#builtin">2. Built-in license endpoint</a>
    <a href="#builtin-domains">3. Add &amp; remove domains (built-in)</a>
    <a href="#full">4. Full PYP License Server</a>
    <a href="#full-domains">5. Add &amp; remove domains (full server)</a>
    <a href="#domain-rules">6. Domain matching rules</a>
    <a href="#wordpress">7. WordPress plugins</a>
    <a href="#troubleshooting">8. Troubleshooting</a>
    <a href="#limits">9. Security &amp; limits</a>
  </nav>

  <div class="guide-body">
    <section class="card" id="how">
      <h2>1. How licensing works</h2>
      <p>Every encoded PHP file is encrypted with its own XChaCha20-Poly1305 key. When a build includes a <strong>license server URL</strong>, part of each file key is not stored in the file: the loader must ask that URL and receive a <strong>signed answer</strong> containing the missing key share.</p>
      <ol class="steps">
        <li><span class="step-n">1</span><div><strong>Project</strong><p>A project (<code>pyp.project.json</code>) has an ID, a 32-byte secret and an Ed25519 signing key pair. The encoder uses the secret; the license server signs answers with the secret key; the loader verifies them with the public key embedded in each encoded file.</p></div></li>
        <li><span class="step-n">2</span><div><strong>License server URL</strong><p>Choose this when encoding (for example <code>https://licenses.example.com/api/v1/license</code> or this app's built-in endpoint). The URL is embedded in the encoded files.</p></div></li>
        <li><span class="step-n">3</span><div><strong>License key</strong><p>The customer's key (for example <code>PYP-7KQ2M-…</code>) belongs to one project and carries the rules: allowed domains, expiry, IPs, MACs, paths, cache time and an optional refusal message.</p></div></li>
        <li><span class="step-n">4</span><div><strong>Signed answer &amp; cache</strong><p>On a valid request the server returns the restrictions and a key share sealed to the loader's ephemeral key, signed with Ed25519. The loader caches the complete signed answer for the license's cache time (<code>ttl</code>). When the server is unreachable, a cached answer keeps working for <code>ttl</code> plus the build's grace period.</p></div></li>
      </ol>
      <p>Without a valid answer the loader stops <strong>before any protected code runs</strong>: browsers are redirected to the package's <code>pyp/activate.php</code>, JSON/XHR requests get a <code>403</code> JSON answer with an <code>activation_url</code>, and CLI runs print the message and exit with code 255.</p>
      <div class="callout callout-info"><?= icon('info', 18) ?><div>Two license servers work with the same encoder and protocol: the <strong>simple built-in endpoint</strong> in this app (quick setup, JSON store) and the separate <strong>full PYP License Server</strong> (SQLite, activation lock, activity log, two-factor authentication). You can also implement the signed JSON protocol yourself.</div></div>
    </section>

    <section class="card" id="builtin">
      <h2>2. Built-in license endpoint (quick start)</h2>
      <p>This app ships the reference <code>Pyp\LicenseServer</code> from the encoder package and exposes it at:</p>
      <div class="copy-row">
        <input class="mono" type="text" value="<?= e($endpoint) ?>" readonly aria-label="Built-in license endpoint URL">
        <?= copy_button($endpoint) ?>
      </div>
      <h3>Setup</h3>
      <ol class="steps">
        <li><span class="step-n">1</span><div><strong>Serve this app over HTTPS</strong><p>The endpoint must be reachable from every server that runs encoded files. Point your web server document root at this app's <code>public/</code> folder (or use the included root <code>.htaccess</code> on Apache). If the detected URL is wrong (reverse proxy, subfolder), set the <strong>Public base URL</strong> in <a href="<?= e(url('settings')) ?>">Settings</a> (or the <code>ENCODER_BASE_URL</code> environment variable) to e.g. <code>https://tools.example.com</code>.</p></div></li>
        <li><span class="step-n">2</span><div><strong>Create a project</strong><p>Go to <a href="<?= e(url('projects')) ?>">Projects</a> and create one, or import an existing <code>pyp.project.json</code>. Every project is automatically registered with the built-in endpoint with the same secret and signing keys.</p></div></li>
        <li><span class="step-n">3</span><div><strong>Encode with this endpoint as License server URL</strong><p>On <a href="<?= e(url('encode')) ?>">Encode</a>, the URL is prefilled. Keep it (or paste <code><?= e($endpoint) ?></code>) so builds ask this endpoint for their key share.</p></div></li>
        <li><span class="step-n">4</span><div><strong>Create a license and add allowed domains</strong><p>See the next section.</p></div></li>
        <li><span class="step-n">5</span><div><strong>Install and activate</strong><p>Install the ZIP on the customer server. The first browser request is redirected to <code>pyp/activate.php</code>; entering the license key there validates it against this endpoint and stores it in <code>pyp/license.php</code>. The visitor is sent back to the requested page.</p></div></li>
      </ol>
      <h3>Managing licenses</h3>
      <ul class="bullets">
        <li><strong>New license:</strong> <a href="<?= e(url('license', ['action' => 'new'])) ?>">Licenses → New license</a>. Choose the project, optionally add a customer, expiry date, IPs, MACs, installation paths and cache time, and list the allowed domains.</li>
        <li><strong>Revoke / restore:</strong> open a license and click <em>Revoke</em>. Refusals take effect after the installation's cached answer expires (at most the license's TTL). <em>Restore</em> re-enables it.</li>
        <li><strong>Delete:</strong> removes the license permanently; later checks are refused as invalid.</li>
        <li><strong>Refusal message:</strong> set per license; overrides the text compiled into the build.</li>
        <li><strong>CLI runs:</strong> check <em>Allow CLI runs without a domain</em> when cron jobs or WP-CLI must run without <code>PYP_DOMAIN</code> (typical for WordPress). Unchecked licenses with a domain list or without a domain refuse domainless CLI runs.</li>
        <li><strong>Backups:</strong> copy <code>data/licenses.json</code>, <code>data/projects/</code> and <code>data/config.json</code>. The license store contains project signing secrets; it is mode 0600 and lives outside the public folder, but it is <strong>not encrypted at rest</strong>.</li>
      </ul>
      <div class="callout callout-warn"><?= icon('alert', 18) ?><div><strong>When to use the full server instead:</strong> the built-in endpoint is intentionally small — no admin UI for separate staff, no two-factor authentication, no activation lock, no activity log, no email, no encrypted-at-rest database. For high-value commercial plugins or multiple administrators, use the full PYP License Server (next section) or implement your own protocol server.</div></div>
    </section>

    <section class="card" id="builtin-domains">
      <h2>3. Add &amp; remove allowed domains (built-in endpoint)</h2>
      <p>Allowed domains live on each <strong>license</strong>, not on the project or the encoded files. The server and the loader both enforce the list.</p>
      <h3>Add domains while creating a license</h3>
      <ol class="steps">
        <li><span class="step-n">1</span><div><strong>Open <a href="<?= e(url('licenses')) ?>">Licenses &amp; allowed domains</a> → New license.</strong></div></li>
        <li><span class="step-n">2</span><div><strong>Fill the <em>Allowed domains</em> box</strong><p>One domain per line or comma separated, for example:</p><pre><code>example.com
*.example.com
shop.example.org</code></pre><p>Leave it empty for no domain restriction (not recommended).</p></div></li>
        <li><span class="step-n">3</span><div><strong>Click <em>Create license</em>.</strong><p>The key is generated and shown on the license page. Send it to your customer.</p></div></li>
      </ol>
      <h3>Add a domain to an existing license</h3>
      <ol class="steps">
        <li><span class="step-n">1</span><div>Open the license from <a href="<?= e(url('licenses')) ?>">Licenses</a>.</div></li>
        <li><span class="step-n">2</span><div>In the <strong>Allowed domains</strong> card, type the domain into <em>Add an allowed domain</em> (for example <code>www.example.com</code> or <code>*.example.com</code>) and click <strong>Add domain</strong>.</div></li>
      </ol>
      <h3>Remove a domain</h3>
      <ol class="steps">
        <li><span class="step-n">1</span><div>Open the license and find the domain in the <strong>Allowed domains</strong> list.</div></li>
        <li><span class="step-n">2</span><div>Click <strong>Remove</strong> next to it and confirm. To replace the whole list at once, click <strong>Edit</strong> and change the multiline <em>Domains</em> field.</div></li>
      </ol>
      <div class="callout callout-info"><?= icon('info', 18) ?><div>Removing the <strong>last</strong> domain leaves the list empty, which means <strong>no domain restriction</strong> — the license then works on every domain. To block a specific site, add only the domains you want; to block everything, revoke the license or set an expiry date.</div></div>
      <p>Changes are enforced the next time an installation asks for a license answer. Existing installations keep using their cached signed answer until its TTL ends (open the license to see its cache time). Lower the TTL (for example <code>300</code> seconds) if you need domain changes and revocations to apply quickly.</p>
    </section>

    <section class="card" id="full">
      <h2>4. Full PYP License Server (recommended for production)</h2>
      <p>The separate <a href="https://github.com/ProtectYourePHP/pyp-license-server" target="_blank" rel="noopener">pyp-license-server</a> project is a complete license server: plain PHP 8.1+ with SQLite, admin UI, projects, licenses, <strong>activation lock</strong> (binds a license to the first installation's domain/IP/MAC/path), activity log of every check, revoke/restore/delete, two-factor authentication, sudo mode and encrypted-at-rest secrets. It exposes the license API at <code>/api/v1/license</code>.</p>

      <h3>Install with Docker</h3>
      <pre><code>git clone https://github.com/ProtectYourePHP/pyp-license-server.git
cd pyp-license-server
docker compose up -d --build
docker compose exec license-server cat /var/www/app/data/setup-token.txt</code></pre>
      <p>Open <code>http://localhost:8080/admin</code>, enter the setup token and create the administrator. In production put a TLS reverse proxy in front of it and set <code>PYP_TRUST_PROXY=1</code> so rate limits and logs see the real client address.</p>

      <h3>Install on PHP web hosting</h3>
      <ol class="bullets">
        <li>Upload the repository. Point the document root to <code>public/</code> (recommended). On Apache shared hosting the repository root also works via its <code>.htaccess</code> rewrite. On nginx the document root <strong>must</strong> be <code>public/</code>.</li>
        <li>Make <code>data/</code> writable for PHP, or set <code>PYP_DATA_DIR</code> to a directory outside the web root.</li>
        <li>Run <code>php bin/pyp-server init</code> (prints the setup token) or simply open <code>/admin</code> and follow the setup. Requirements: <code>pdo_sqlite</code> and <code>sodium</code>.</li>
      </ol>
      <p>Useful maintenance commands:</p>
      <pre><code>php bin/pyp-server init
php bin/pyp-server user:create admin@example.com      # password from PYP_PASSWORD or prompt
php bin/pyp-server user:password admin@example.com
php bin/pyp-server user:2fa-reset admin@example.com
php bin/pyp-server project:create "My Plugin"
php bin/pyp-server project:import pyp.project.json
php bin/pyp-server project:export prj_0123456789ab</code></pre>

      <h3>Connect it to this encoder</h3>
      <ol class="steps">
        <li><span class="step-n">1</span><div><strong>Create the project in the license server</strong><p>In its admin UI open <em>Projects → New project</em> (or import an existing <code>pyp.project.json</code>), then download <code>pyp.project.json</code> — the download asks for your password again.</p></div></li>
        <li><span class="step-n">2</span><div><strong>Import that project into this encoder</strong><p>Here: <a href="<?= e(url('projects')) ?>">Projects → Import pyp.project.json</a>. Both sides must use the same project ID, secret and signing keys; otherwise every answer is rejected as <code>invalid</code>.</p></div></li>
        <li><span class="step-n">3</span><div><strong>Use the license server's API URL when encoding</strong><p>The license server project page shows it, normally <code>https://licenses.example.com/api/v1/license</code> (Docker locally: <code>http://localhost:8080/api/v1/license</code>). Paste it into <em>License server URL</em> on the Encode page. This encoder remembers it as the project's default URL.</p></div></li>
        <li><span class="step-n">4</span><div><strong>Create licenses and allowed domains</strong><p>In the license server admin UI (see the next section). Licenses created here in this app's <em>Licenses</em> page are only served by this app's built-in endpoint, not by the external license server.</p></div></li>
      </ol>

      <h3>Main configuration variables</h3>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Variable</th><th>Default</th><th>Purpose</th></tr></thead>
          <tbody>
            <tr><td><code>PYP_DATA_DIR</code></td><td><code>./data</code></td><td>SQLite database, app key, sessions — put it outside the web root if possible</td></tr>
            <tr><td><code>PYP_APP_KEY</code></td><td><code>data/app.key</code></td><td>Base64 32-byte key that encrypts project secrets. <strong>Back it up together with the database.</strong></td></tr>
            <tr><td><code>PYP_BASE_URL</code></td><td>from request</td><td>Public URL, e.g. <code>https://licenses.example.com</code></td></tr>
            <tr><td><code>PYP_TRUST_PROXY</code></td><td><code>0</code></td><td>Number of reverse proxies in front (<code>1</code> = one) for real client addresses</td></tr>
            <tr><td><code>PYP_RATE_LIMIT</code></td><td><code>120</code></td><td>License API requests per IP and minute (<code>0</code> = off)</td></tr>
            <tr><td><code>PYP_REQUIRE_2FA</code></td><td><code>0</code></td><td><code>1</code> = every admin must set up two-factor authentication</td></tr>
            <tr><td><code>PYP_ADMIN_EMAIL</code>, <code>PYP_ADMIN_PASSWORD</code></td><td></td><td>Create the first admin automatically instead of the web setup</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="card" id="full-domains">
      <h2>5. Add &amp; remove allowed domains (full PYP License Server)</h2>
      <p>In the full license server, authorized domains are the <strong>Domains</strong> field of a license:</p>
      <h3>Create a license with allowed domains</h3>
      <ol class="steps">
        <li><span class="step-n">1</span><div>Sign in at <code>/admin</code> and open <strong>Licenses → New license</strong>.</div></li>
        <li><span class="step-n">2</span><div>Choose the project, customer, type and expiry. Under <strong>Domains</strong> enter one domain per line, e.g. <code>shop.example.com</code> and <code>*.example.com</code>. Empty = no domain restriction.</div></li>
        <li><span class="step-n">3</span><div>Review the other restriction sections: server IPs (CIDR), MAC addresses, installation paths, cache time (<code>ttl</code>), message and note. The <strong>activation lock</strong> is on by default for domain + installation path: the first installation that checks the license locks those values. Leave <em>Allow CLI runs without a domain</em> unchecked for strict licensing, or check it when cron/WP-CLI runs have no domain.</div></li>
        <li><span class="step-n">4</span><div>Save. Send the generated <code>PYP-…</code> key to your customer.</div></li>
      </ol>
      <h3>Add an authorized domain later</h3>
      <ol class="steps">
        <li><span class="step-n">1</span><div>Open <strong>Licenses</strong> and click the customer's license.</div></li>
        <li><span class="step-n">2</span><div>In the <strong>Settings</strong> box, add the new domain as a new line in the <strong>Domains</strong> field (for example <code>new.example.com</code> or <code>*.example.com</code>).</div></li>
        <li><span class="step-n">3</span><div>Click <strong>Save changes</strong>. The new domain is accepted at the installation's next license check; until then the cached answer (up to the license's cache time) still applies.</div></li>
        <li><span class="step-n">4</span><div><strong>Exception — activation lock:</strong> once a license is activated, the locked domain replaces the configured domain list in the signed answer. If the customer moved to a new domain/server, open the license and use <strong>Reset activation</strong>; the next installation that checks the license is locked instead. You can also change which values are locked in the same <strong>Settings</strong> box.</div></li>
      </ol>
      <h3>Remove an authorized domain</h3>
      <ol class="steps">
        <li><span class="step-n">1</span><div>Open the license and find the <strong>Domains</strong> field in the <strong>Settings</strong> box.</div></li>
        <li><span class="step-n">2</span><div>Delete the domain's line (keep the other domains) and click <strong>Save changes</strong>. To remove every restriction, clear the field.</div></li>
        <li><span class="step-n">3</span><div>The removed domain is refused at its next license check, at most after the license's cache time. To stop an installation immediately, <strong>revoke</strong> the license (same caveat: applies when the cached answer expires) or use a short cache time.</div></li>
      </ol>
      <p>Use <strong>Activity</strong> to see which domains each installation actually reports (including refusals), and <strong>Reset activation</strong> after a legitimate server move. Deleting a license requires password confirmation (sudo mode) and cannot be undone.</p>
      <div class="callout callout-warn"><?= icon('alert', 18) ?><div>Back up both the SQLite database in <code>data/</code> and the app key (<code>PYP_APP_KEY</code> or <code>data/app.key</code>). A database backup without the matching app key cannot decrypt project secrets or license keys.</div></div>
    </section>

    <section class="card" id="domain-rules">
      <h2>6. Domain matching rules &amp; gotchas</h2>
      <ul class="bullets">
        <li><code>example.com</code> matches exactly <code>example.com</code>.</li>
        <li><code>*.example.com</code> matches subdomains such as <code>shop.example.com</code> or <code>a.b.example.com</code>, but <strong>not</strong> the bare <code>example.com</code>. List both <code>example.com</code> and <code>*.example.com</code> to allow the apex and every subdomain. <code>www.example.com</code> is a subdomain, so <code>*.example.com</code> covers it.</li>
        <li>Matching is case-insensitive. Do not include a scheme, port or path in a domain pattern (<code>https://example.com/</code> is invalid); wildcards are only supported as the leading <code>*.</code>.</li>
        <li>An <strong>empty list means any domain</strong>. Restrictions combine with AND: a request must satisfy domains, IPs, MACs, paths, expiry and update period when those are set.</li>
        <li><strong>Which hostname is checked?</strong> The loader reports <code>PYP_DOMAIN</code> (environment or <code>Loader::configure(['domain' => …])</code>) if set; otherwise <code>SERVER_NAME</code>, then <code>HTTP_HOST</code>, then the machine hostname, with any port removed. Behind a reverse proxy, CDN or when a site has several hostnames, set <code>PYP_DOMAIN</code> explicitly (for WordPress put <code>putenv('PYP_DOMAIN=example.com');</code> in <code>wp-config.php</code> before plugins load).</li>
        <li><strong>CLI runs</strong> (cron, WP-CLI, queue workers) have no request domain: the reported domain is empty unless <code>PYP_DOMAIN</code> is set. With <em>Allow CLI runs without a domain</em> checked, those runs skip the domain restriction; unchecked, they are refused when the license has domains or a domain lock. Loader 1.6+ also re-checks this locally from the signed answer.</li>
        <li><strong>IP and path are reported by the client too.</strong> Installation path is the folder containing the <code>pyp/</code> directory. A path rule ending in <code>/*</code> allows everything below it.</li>
        <li><strong>Cache delay:</strong> the loader re-verifies and reuses the cached signed answer for <code>ttl</code> seconds. An add/remove of a domain, a revoke or a new expiry therefore affects an installation when its cache expires. During a license server outage a cached answer stays valid for <code>ttl</code> plus the build's grace period (default 72 hours).</li>
        <li><strong>Multiple sites:</strong> use one license per customer site, or a wildcard covering their domains. With the activation lock (full server), one license binds to one installation.</li>
      </ul>
    </section>

    <section class="card" id="wordpress">
      <h2>7. Encoding WordPress plugins</h2>
      <p>This encoder supports WordPress plugins directly; no separate mode is needed.</p>
      <ul class="bullets">
        <li><strong>Select the plugin folder</strong> on the Encode page (for example <code>/var/www/site/wp-content/plugins/my-plugin</code>), or upload the plugin ZIP. Keep all files checked so assets, templates, translations and <code>readme.txt</code> are included; PHP files are encrypted and everything else is copied unchanged.</li>
        <li><strong>Plugin headers are preserved automatically.</strong> WordPress detects a plugin by reading the <code>Plugin Name:</code> header from the first 8 KB of the main PHP file. The encoder puts the original header block back at the top of the encrypted main file, so WordPress still lists the plugin and reads its name, version, text domain and requirements. The code below the header remains encrypted.</li>
        <li><strong>ZIP layout:</strong> the package gets a top-level folder named after the plugin folder (or the ZIP name for a flat upload), so <em>Plugins → Add New → Upload Plugin</em> installs it correctly. If you upload a ZIP that already contains a single top-level plugin folder, that folder is kept and no extra wrapper is added.</li>
        <li><strong>Activation page URL:</strong> the loader derives it from the document root, e.g. <code>https://example.com/wp-content/plugins/my-plugin/pyp/activate.php</code>. <code>pyp/</code> must be writable by PHP so <code>license.php</code> can be stored, or define <code>PYP_LICENSE</code> in the server environment. If the URL cannot be derived, set <em>Activation URL</em> under Advanced settings.</li>
        <li><strong>Domains to allow:</strong> the hostname(s) WordPress is served from — for example <code>example.com</code> and <code>www.example.com</code> (or both apex and <code>*.example.com</code>). Subdirectory installs use the same hostname; the path restriction is optional and checks the plugin folder path.</li>
        <li><strong>WP-CLI &amp; cron:</strong> check <em>Allow CLI runs without a domain</em> on the license, or set <code>PYP_DOMAIN</code> in the environment / <code>wp-config.php</code> for CLI runs. WP-Cron triggered by web requests has the site's domain and is checked normally.</li>
        <li><strong>REST API, admin-ajax and other XHR calls</strong> from an unlicensed installation receive <code>403</code> JSON with <code>error</code>, <code>message</code> and <code>activation_url</code>, so API clients get a useful response instead of a redirect.</li>
        <li><strong>Server requirements:</strong> PHP 7.4–8.5 with <code>sodium</code> (bundled) and outgoing HTTPS to the license URL. Encode with PHP 8.1+ (PHP 8.4 here) so the parser understands the newest syntax used by the plugin.</li>
        <li><strong>Web server hardening:</strong> the package ships <code>pyp/.htaccess</code> (Apache: deny everything except <code>activate.php</code>). On nginx that file is ignored, which is safe: <code>license.php</code> starts with a PHP guard returning 404, and <code>pyp-config.php</code> holds only public settings.</li>
        <li><strong>Plugin functionality:</strong> class, function, method and property names are unchanged, so hooks, shortcodes, REST routes and templates keep working. Local variables inside functions are renamed; scopes using <code>eval</code>, <code>include</code>, <code>compact</code>, <code>extract</code> or <code>$$</code> keep their variable names. <code>__FILE__</code> and <code>__DIR__</code> keep pointing to the plugin's deployed files, so <code>plugin_dir_path(__FILE__)</code>, <code>plugins_url()</code> and activation hooks behave as before. Check the build's warnings for <code>__DIR__</code> inside constant expressions or <code>__halt_compiler()</code> files.</li>
      </ul>
      <div class="callout callout-info"><?= icon('info', 18) ?><div>To test without risking the live site: encode the plugin, create a license allowing your staging domain, install the ZIP on staging, open the site in a private window and confirm the activation page appears. Enter the key, confirm the plugin works, then try opening the site with a domain that is not allowed (or after removing it from the license) and confirm it is refused after the cache time.</div></div>
    </section>

    <section class="card" id="troubleshooting">
      <h2>8. Troubleshooting</h2>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Symptom</th><th>Likely cause &amp; fix</th></tr></thead>
          <tbody>
            <tr><td>Activation page appears even after entering a valid key</td><td>The server returned an error during activation: check the domain is in the allowed list, the license is not expired/revoked, and <code>pyp/license.php</code> is writable. A license without <em>Allow CLI runs</em> refuses WP-CLI/cron runs without <code>PYP_DOMAIN</code>.</td></tr>
            <tr><td>“not licensed for this server” / <code>unauthorized</code></td><td>The reported domain, IP, MAC or installation path does not match. Add the exact hostname shown in the license server activity/domain list. Behind a proxy set <code>PYP_DOMAIN</code>. Remember <code>*.example.com</code> does not match <code>example.com</code>.</td></tr>
            <tr><td><code>invalid</code> for every key</td><td>The project in the encoder and the license server do not match, or the key belongs to another project. Import the same <code>pyp.project.json</code> on both sides. Also check the key was copied completely.</td></tr>
            <tr><td><code>unreachable</code> / 503</td><td>The customer server cannot reach the license URL over HTTPS, the URL is wrong, a WAF/proxy returned a non-JSON page, or the rate limit was hit. Test the URL from the customer server. A previously cached answer keeps working for <code>ttl</code> + grace.</td></tr>
            <tr><td>Changes or revocation have no effect yet</td><td>The installation still uses its cached signed answer. Wait up to the license's cache time (TTL), or encode/issue licenses with a shorter TTL where fast changes matter.</td></tr>
            <tr><td>WordPress does not list the plugin</td><td>Encode the main plugin file (the file containing <code>Plugin Name:</code>) and keep the plugin folder name. Check the header is present in the first 8 KB of the encoded main file (the build page reports preserved headers).</td></tr>
            <tr><td>Encoded file says the loader is missing</td><td>Keep the <code>pyp/</code> folder (or your custom loader directory) inside the deployed package at the same relative location as in the build. Do not rename or move files after encoding.</td></tr>
            <tr><td>“File damaged or modified” / corrupt</td><td>An encoded file was edited or transferred in a way that changed its bytes (for example FTP ASCII mode on a binary-format build). Re-deploy the ZIP; prefer the default text format unless you need binary.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="card" id="limits">
      <h2>9. Security &amp; honest limits</h2>
      <ul class="bullets">
        <li>Every encoded file uses XChaCha20-Poly1305 with an authenticated header; modifying it makes it refuse to run. Without the key share from your license server the files cannot be decrypted, so copying them to another server does not help.</li>
        <li>Domain, IP, MAC and path values are reported by the customer's server. They stop accidental and casual copying, not someone who patches the PHP loader. The server-issued key share is the real protection.</li>
        <li>PYP is a pure-PHP loader: the decrypted source exists in PHP memory while it runs, so the server owner can extract it with enough effort. This is true of every PHP encoder of this kind. The optional native extension (<em>Require native PYP extension</em>) decrypts in C and compiles directly, raising the effort; deploy it on customer servers if needed.</li>
        <li>For higher-value code, combine the license server URL with an <strong>external key</strong> (Environment variable or File on the target server) so a stolen build alone is not enough.</li>
        <li>Always serve the license endpoint over HTTPS, protect this encoder UI with a strong password, keep <code>data/</code> outside the web root, and back up project files, <code>data/licenses.json</code> and the full license server's database + app key.</li>
        <li>OPcache does not cache code loaded through the loader; expect a small per-request decryption cost.</li>
      </ul>
    </section>
  </div>
</div>
