<?php

/**
 * Public Resources site -> admin.
 *
 * Copy this file next to checkAuth.php, so the site can call /resources/siteApi.php.
 * It works on PHP 7.2. The secret is NOT in this file.
 *
 * Create siteApi.config.php in the same folder (do not commit it):
 *
 *     <?php
 *     return array(
 *         'token' => 'SAME LONG SECRET AS RESOURCES_API_TOKEN IN THE ADMIN',
 *         'admin' => 'https://resources.tzivoshashem.com',
 *         // optional: where the Hachayol PDFs (pdfs/666.pdf) are, if not in site/dist, site/public or site
 *         // 'pdf_dirs' => array(__DIR__ . '/site/dist'),
 *     );
 *
 * Then fill in the sign-in block below with the same check checkAuth.php already does.
 * Until that block sets $email, this file answers "not signed in" and the public site
 * keeps showing the pages it was built with.
 */
$configFile = __DIR__.'/siteApi.config.php';
if (! is_file($configFile)) {
    not_set_up();
}
$config = require $configFile;
if (empty($config['token']) || empty($config['admin'])) {
    not_set_up();
}

// --- Sign-in check (same person checkAuth.php uses) ---
// Copy the lines from checkAuth.php that find the signed-in person,
// and set $email, $name and $role. Leave $email empty if nobody is signed in.
// $role is the Mashpia role words, such as "Teacher" or "Base Commander".
$email = '';
$name = '';
$role = '';

// Anyone may read the rally list, a sicha PDF, and an English article.
// Saving a learnt check still needs a signed-in email.
$publicRallyRead = isset($_GET['rallies'])
    || (isset($_GET['rallyfile']) && preg_match('/^[A-Za-z0-9_-]+$/', (string) $_GET['rallyfile']))
    || (isset($_GET['rallyarticle']) && preg_match('/^(sie|chabad)-[0-9]+$/', (string) $_GET['rallyarticle']));

if ($email === '' && ! $publicRallyRead) {
    json_send(401, '{"message":"Sign in first."}');
}

$admin = rtrim($config['admin'], '/');
$name = str_replace(["\r", "\n"], '', (string) $name);
$headers = [
    'Authorization: Bearer '.$config['token'],
    'Accept: application/json',
    'X-Resources-Email: '.$email,
    'X-Resources-Role: '.$role,
    'X-Resources-Name: '.$name,
];

if (isset($_GET['page'])) {
    proxy_json($admin.'/api/content/pages/'.rawurlencode($_GET['page']), $headers);
}
if (isset($_GET['q'])) {
    proxy_json($admin.'/api/content/search?q='.rawurlencode($_GET['q']), $headers);
}
if (isset($_GET['languages'])) {
    proxy_json($admin.'/api/content/languages', $headers);
}
if (isset($_GET['language']) && ctype_digit((string) $_GET['language'])) {
    proxy_json($admin.'/api/content/languages/'.$_GET['language'], $headers);
}
// Rally list. Anyone can read it. A signed-in person also gets their own checks, and can post a check.
if (isset($_GET['rallies'])) {
    proxy_json($admin.'/api/content/rallies', $headers);
}
if (isset($_GET['rally']) && ctype_digit((string) $_GET['rally'])) {
    if ($email === '') {
        json_send(401, '{"message":"Sign in first."}');
    }
    if (! isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_send(405, '{"message":"Send the check as a form."}');
    }
    $learnt = isset($_POST['learnt']) ? (string) $_POST['learnt'] : '';
    $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    proxy_json($admin.'/api/content/rallies/'.$_GET['rally'].'/learnt', $headers, 'learnt='.rawurlencode($learnt));
}
// View PDF: the file itself, only for the site's own reader (it sends X-Resources-View: 1; a plain link or the
// address bar can't), opened inline and never kept. The admin checks this person may see it.
if (isset($_GET['pdf'])) {
    need_reader();
    $path = (string) $_GET['pdf'];
    [$code, $body] = admin_call($admin.'/api/content/bar?href='.rawurlencode($path).preview_flag(), $headers);
    if ($code !== 200) {
        json_or($code, $body, '{"message":"The file could not be opened."}');
    }
    $file = site_pdf($path, $config);
    if ($file === null) {
        json_send(404, '{"message":"The file could not be found."}');
    }
    view_headers('application/pdf');
    header('Content-Length: '.filesize($file));
    readfile($file);
    exit;
}
if (isset($_GET['rallyarticle']) && preg_match('/^(sie|chabad)-[0-9]+$/', (string) $_GET['rallyarticle'])) {
    proxy_json($admin.'/api/content/rallies/articles/'.$_GET['rallyarticle'], $headers);
}
// A sicha PDF stored on the admin. The site's reader only (X-Resources-View: 1). Opened inline, never kept.
if (isset($_GET['rallyfile']) && preg_match('/^[A-Za-z0-9_-]+$/', (string) $_GET['rallyfile'])) {
    need_reader();
    [$code, $body, $type] = admin_call($admin.'/api/content/rallies/files/'.$_GET['rallyfile'], $headers, true);
    if ($code === 200 && $body !== false && strpos((string) $type, 'application/json') !== 0) {
        view_headers($type !== '' ? $type : 'application/pdf');
        header('Content-Length: '.strlen($body));
        echo $body;
        exit;
    }
    json_or($code, $body, '{"message":"The file could not be opened."}');
}
if (isset($_GET['file']) && ctype_digit((string) $_GET['file'])) {
    if (isset($_GET['view']) && $_GET['view'] === '1') {
        need_reader();
        [$code, $body, $type] = admin_call($admin.'/api/content/files/'.$_GET['file'].'?view=1'.preview_flag(), $headers, true);
        if ($code === 200 && $body !== false && strpos((string) $type, 'application/json') !== 0) {
            view_headers($type !== '' ? $type : 'application/pdf');
            header('Content-Length: '.strlen($body));
            echo $body;
            exit;
        }
        json_or($code, $body, '{"message":"The file could not be opened."}');
    }
    $download = isset($_GET['download']) && $_GET['download'] === '1' ? '?download=1' : '';   // the admin checks who may download
    [$code, $body] = admin_call($admin.'/api/content/files/'.$_GET['file'].$download, $headers);
    $data = json_decode($body, true);
    if ($code === 200 && is_array($data) && ! empty($data['url'])) {
        header('Location: '.$data['url']);
        exit;
    }
    json_or($code, $body, '{"message":"The file could not be opened."}');
}

json_send(404, '{"message":"Ask for a page, a search, a file, a language, or the rallies."}');

function not_set_up()
{
    json_send(404, '{"message":"not set up"}');
}

function json_send($code, $body)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    echo $body;
    exit;
}

/** An admin answer, or $fallback when the admin sent nothing. A failed call is 502. */
function json_or($code, $body, $fallback)
{
    json_send($code > 0 ? $code : 502, $body !== false && $body !== '' ? $body : $fallback);
}

function proxy_json($url, $headers, $post = null)
{
    [$code, $body] = admin_call($url, $headers, false, $post);
    json_or($code, $body, '{"message":"The admin did not answer."}');
}

function admin_call($url, $headers, $file = false, $post = null)
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, $file ? 60 : 20);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    }
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    return [$code, $body, $type];
}

/** The picture on a file card. The admin does not count it as somebody opening the file. */
function preview_flag()
{
    return isset($_GET['preview']) && $_GET['preview'] === '1' ? '&preview=1' : '';
}

/** Only the site's PDF reader asks with this header. */
function need_reader()
{
    if (! isset($_SERVER['HTTP_X_RESOURCES_VIEW']) || $_SERVER['HTTP_X_RESOURCES_VIEW'] !== '1') {
        json_send(403, '{"message":"Open this from the site."}');
    }
}

/** Open in the page, keep no copy. */
function view_headers($type)
{
    header('Content-Type: '.$type);
    header('Content-Disposition: inline');
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
}

/**
 * A Hachayol PDF on this server, like pdfs/666.pdf, looked for in the site's folders
 * (or the folders listed as 'pdf_dirs' in siteApi.config.php). Never outside them, and only .pdf.
 */
function site_pdf($path, $config)
{
    if ($path === '' || strpos($path, '..') !== false || ! preg_match('/^[A-Za-z0-9_\-\/. ]+\.pdf$/i', $path) || $path[0] === '/') {
        return null;
    }
    $dirs = ! empty($config['pdf_dirs']) && is_array($config['pdf_dirs'])
        ? $config['pdf_dirs']
        : [__DIR__.'/site/dist', __DIR__.'/site/public', __DIR__.'/site', __DIR__];
    foreach ($dirs as $dir) {
        $base = realpath($dir);
        $real = $base ? realpath($base.'/'.$path) : false;
        if ($real && strpos($real, $base.DIRECTORY_SEPARATOR) === 0 && is_file($real)) {
            return $real;
        }
    }

    return null;
}
