<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$failures = [];
$checks = 0;

function check(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if (!$condition) {
        $failures[] = $message;
    }
}

function source(string $path): string
{
    return is_file($path) ? (string) file_get_contents($path) : '';
}

$required = [
    'README.md',
    'LICENSE',
    'SECURITY.md',
    'accepted-risk.yml',
    'CHANGELOG.md',
    'index.php',
    'config.php',
    'functions.php',
    'pages/home.php',
    'package.json',
    'package-lock.json',
    'tailwind.config.js',
    'src/input.css',
    'css/tw.css',
    'favicon.svg',
    'img/og-image.svg',
];
foreach ($required as $file) {
    check(is_file("$root/$file"), "missing $file");
}

$config = is_file("$root/config.php") ? require "$root/config.php" : [];
check(($config['site_url'] ?? null) === 'https://arcanada.wiki', 'canonical URL must use HTTPS');
check(($config['default_lang'] ?? null) === 'en', 'default language must be English');
check(($config['supported_langs'] ?? null) === ['en', 'ru'], 'supported languages must be EN and RU');
check(array_key_exists('ga_id', $config), 'GA4 ID must be configurable');
check(($config['ga_id'] ?? null) === '', 'GA4 ID must remain empty until the operator configures it');

$en = is_file("$root/content/en.php") ? require "$root/content/en.php" : [];
$ru = is_file("$root/content/ru.php") ? require "$root/content/ru.php" : [];
check(array_keys($en) === array_keys($ru), 'language keys differ');
check(($en['slogan'] ?? null) === 'One human life matters', 'English slogan is missing');
check(($ru['slogan'] ?? null) === 'Жизнь одного человека имеет значение', 'Russian slogan is missing');
check(($en['status_text'] ?? null) === 'No knowledge content is published yet.', 'English coming-soon status is not honest');
check(($ru['status_text'] ?? null) === 'Материалы базы знаний пока не опубликованы.', 'Russian coming-soon status is not honest');

$functions = source("$root/functions.php");
if ($functions !== '') {
    require_once "$root/functions.php";
    $_COOKIE = ['lang' => 'ru'];
    $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US,en;q=0.9';
    check(detect_lang() === 'ru', 'language cookie must take precedence');

    $_COOKIE = [];
    $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'ru-RU,ru;q=0.9,en;q=0.8';
    check(detect_lang() === 'ru', 'Accept-Language must select Russian');

    $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'de-DE,de;q=0.9';
    check(detect_lang() === 'en', 'unsupported Accept-Language must fall back to English');

    $lang = 'en';
    check(lang_url('/') === '/en/', 'English home URL must keep a trailing slash');
    check(lang_url('/', 'ru') === '/ru/', 'language override must keep a trailing slash');
    check(lang_url('/status') === '/en/status', 'language URL helper must prefix paths');

    $_SERVER['REQUEST_URI'] = '/ru/';
    check(current_path() === '/', 'current path must remove the Russian prefix');
    $_SERVER['REQUEST_URI'] = '/en/status?from=test';
    check(current_path() === '/status', 'current path must strip prefix and query');
    check(current_query_suffix('/en/status?token=abc&utm_source=mail') === '?token=abc&utm_source=mail', 'query suffix must preserve query params');
    check(current_query_suffix("/en/status?a=1\r\nSet-Cookie: evil=1") === '', 'query suffix must reject CRLF injection');
    check(lang_switch_url('ru', '/status', '/en/status?token=abc') === '/ru/status?token=abc', 'lang_switch_url must preserve path and query');
    check(lang_switch_url('ru', '//evil.com/x', '/en/?a=1') === '/ru/evil.com/x?a=1', 'lang_switch_url must prevent protocol-relative open redirect');
}

$index = source("$root/index.php");
check(str_contains($index, "detect_lang()"), 'prefix-less routing must detect language');
check(current_query_suffix("/en/?a=1\x00") === '' && current_query_suffix("/en/?a=\t1") === '', 'query suffix must reject control characters');
check(current_query_suffix("/en/?a=\xff b") === '?a=%FF%20b', 'query suffix must percent-encode non-ASCII bytes and spaces');
check(strlen(current_query_suffix('/en/?' . str_repeat('a', 2048))) === 2049 && current_query_suffix('/en/?' . str_repeat('a', 2049)) === '', 'query suffix must drop over 2048 bytes');
check(lang_switch_url('ru', '/\\evil.com', '/en/') === '/ru/evil.com', 'lang_switch_url must strip a leading backslash');

// Behaviour of the real front controller: redirects and rendered links.
$probe = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
fclose($probe);
$null = ['file', '/dev/null', 'w'];
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", "$root/index.php"], [1 => $null, 2 => $null], $pipes, $root);
for ($i = 0; $i < 100 && !($up = @fsockopen('127.0.0.1', $port)); $i++) { usleep(100000); }
$fetch = static function (string $target) use ($port): array {
    $socket = fsockopen('127.0.0.1', $port);
    fwrite($socket, "GET {$target} HTTP/1.1\r\nHost: 127.0.0.1\r\nAccept-Language: en\r\nConnection: close\r\n\r\n");
    [$head, $body] = explode("\r\n\r\n", (string) stream_get_contents($socket), 2) + [1 => ''];
    fclose($socket);
    return [preg_match('/^Location: (.*)$/mi', $head, $m) ? trim($m[1]) : null, $body];
};
check($fetch('/?a=1&next=//evil.com')[0] === '/en/?a=1&next=//evil.com', 'prefix-less redirect must keep the query');
foreach (['//evil.com', '//evil.com/x', '/\\evil.com', 'http://evil.com/x'] as $hostile) {
    $location = $fetch($hostile)[0];
    check($location === null || preg_match('#^/(?![/\\\\])#', $location) === 1, "redirect must stay on this origin for $hostile");
}
$body = $fetch('/en/?a=1&x=%22%3E')[1];
check(str_contains($body, 'href="/ru/?a=1&amp;x=%22%3E"'), 'language link must carry the query');
check(str_contains($body, 'u.hash = w.location.hash'), 'header script must apply the fragment');
check(preg_match('#<(?:link rel="(?:canonical|alternate)"|meta property="og:url")[^>]*\?#', $body) === 0, 'canonical and hreflang must not carry the query');
// Whose project this is and how to write stay on the page, in both languages.
foreach (['en' => 'A project of the Laboratory of Autonomous Systems and Technologies (LAST)', 'ru' => 'Проект Лаборатории Автономных Систем и Технологий (LAST)'] as $code => $line) {
    $page = $fetch("/{$code}/")[1];
    check(preg_match('#<a href="https://arcanada\.ai/' . $code . '/"[^>]*>' . preg_quote($line, '#') . '</a>#u', $page) === 1, "$code: laboratory line is missing");
    check(str_contains($page, 'href="mailto:mail@arcanada.ai"'), "$code: contact is missing");
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $page, $block);
    $graph = json_decode($block[1] ?? '', true)['@graph'] ?? [];
    check(array_column($graph, '@type') === ['Organization', 'WebSite', 'CreativeWork'], "$code: structured data is missing");
}
// llms.txt, mail readable without JavaScript, links that do not redirect.
$llms = (string) @file_get_contents($root . '/llms.txt');
foreach (['# Wiki Arcana', 'Arcanada, the Laboratory of Autonomous Systems and Technologies (LAST)', 'https://arcanada.ai/en/', 'mail@arcanada.ai', 'https://github.com/Arcanada-one/wiki-arcana', 'No knowledge content is published yet'] as $needle) {
    check(str_contains($llms, $needle), "llms.txt lacks $needle");
}
foreach (['/en/', '/ru/'] as $path) {
    $page = $fetch($path)[1];
    check(preg_match('~<body\b(?:[^>"]|"[^"]*")*>\s*<!--email_off-->~s', $page) === 1 && str_contains($page, '<!--/email_off-->'), "$path: mail address is not kept readable");
    check(preg_match('#href="https://(arcanada\.ai|datarim\.club)/?"#', $page) === 0, "$path: link without a language redirects");
    check(str_contains($page, 'href="https://github.com/Arcanada-one/wiki-arcana#readme"'), "$path: documentation link is missing");
}
// Who operates the site stands on every page and on the privacy page, in both languages.
foreach (['en' => 'Operator: Pavel Valentov, an individual; the company is not yet incorporated (registration pending)', 'ru' => 'Оператор: Павел Валентов, физическое лицо; компания ещё не зарегистрирована (регистрация в процессе)'] as $code => $line) {
    foreach (['/' => 1, '/privacy' => 2] as $route => $times) {
        $page = $fetch("/{$code}{$route}")[1];
        check(substr_count($page, $line) === $times, "$code$route: operator line is missing");
        check(str_contains($page, "href=\"/{$code}/privacy\""), "$code$route: link to the privacy page is missing");
        check(str_contains($page, '<link rel="alternate" hreflang="ru" href="https://arcanada.wiki/ru' . $route . '">'), "$code$route: hreflang must name the same page");
        check(preg_match('/privacy_[a-z_]+|operator_line/', $page) === 0, "$code$route: untranslated key");
    }
}
check($fetch('/privacy')[0] === '/en/privacy', 'privacy page without a language must redirect');
check(str_contains($fetch('/en/other')[1], '404 Not Found'), 'an unknown page must stay a 404');
check(substr_count(source("$root/sitemap.xml"), '<loc>') === 4, 'sitemap must list both pages in both languages');
proc_terminate($server);

check(str_contains($index, 'header("Location: {$redirect}", true, 302)'), 'prefix-less routing must issue a 302');
check(str_contains($index, "setcookie('lang'"), 'router must persist the language cookie');
check(str_contains($index, "86400 * 365"), 'language cookie must last one year');
check(str_contains($index, "'samesite' => 'Lax'"), 'language cookie must use SameSite Lax');
check(!str_contains($index, "\$_GET['lang']"), 'query-string language routing must be removed');
check(str_contains($index, "'/'=>") || str_contains($index, "'/'"), 'router must map the language home path');

$header = source("$root/templates/header.php");
$footer = source("$root/templates/footer.php");
$home = source("$root/pages/home.php");
$allUi = $header . $footer . $home;

check(str_contains($header, '/css/tw.css'), 'header must reference built Tailwind CSS');
check(!str_contains($header, 'cdn.tailwindcss.com'), 'Tailwind CDN must not be used');
check(str_contains($header, 'alpinejs@3.'), 'Alpine.js 3 must be loaded');
check(str_contains($header, 'x-data='), 'theme state must use Alpine x-data');
check(str_contains($header, "localStorage.getItem('theme')"), 'theme must load from localStorage');
check(str_contains($header, "matchMedia('(prefers-color-scheme: dark)')"), 'theme must default from system preference');
check(str_contains($header, '@click="dark = !dark"'), 'theme toggle must switch state');
check(str_contains($header, ':aria-label="dark ?'), 'theme toggle must expose a dynamic aria-label');
check(substr_count($header, '<svg') >= 3, 'brand and sun/moon icons must be SVG');
check(str_contains($header, 'lang_url($cp, \'en\')'), 'English language switch must preserve the current path');
check(str_contains($header, 'lang_url($cp, \'ru\')'), 'Russian language switch must preserve the current path');

check(str_contains($header, 'property="og:title"'), 'Open Graph title is missing');
check(str_contains($header, 'property="og:description"'), 'Open Graph description is missing');
check(str_contains($header, 'property="og:image"'), 'Open Graph image is missing');
check(str_contains($header, 'property="og:url"'), 'Open Graph URL is missing');
check(str_contains($header, 'name="twitter:card"'), 'Twitter card metadata is missing');
check(str_contains($header, 'name="twitter:title"'), 'Twitter title metadata is missing');
check(str_contains($header, 'rel="icon"'), 'favicon link is missing');
check(str_contains($header, "if (!empty(\$config['ga_id']))"), 'GA4 must be gated on a non-empty config value');
check(str_contains($header, "gtag('consent', 'default'"), 'Consent Mode v2 default is missing');
check(str_contains($header, "'analytics_storage': 'denied'"), 'analytics consent must default to denied');
check(str_contains($header, "gtag('consent', 'update'"), 'Consent Mode v2 update is missing');

check(str_contains($footer, "t('slogan')"), 'footer must render the translated slogan');
check(!str_contains($header . $home, "t('slogan')"), 'slogan must appear only in the footer');
check(str_contains($footer, 'https://arcanada.ai/<?= $lang ?>/ecosystem'), 'ecosystem footer link must use the active language');
check(str_contains($footer, 'target="_blank"'), 'ecosystem footer link must open in a new tab');
check(str_contains($footer, 'rel="noopener"'), 'ecosystem footer link must prevent opener access');

check(str_contains($header, '<header'), 'semantic header landmark is missing');
check(str_contains($header, '<nav'), 'semantic navigation landmark is missing');
check(str_contains($header, '<main'), 'semantic main landmark is missing');
check(str_contains($home, '<section'), 'semantic section landmark is missing');
check(str_contains($footer, '<footer'), 'semantic footer landmark is missing');
check(str_contains($header, 'href="#main-content"'), 'skip-to-content link is missing');
check(!preg_match('/user-scalable\s*=\s*0/i', $header), 'viewport must allow user scaling');

$package = json_decode(source("$root/package.json"), true) ?: [];
check(($package['scripts']['build:css'] ?? null) === 'tailwindcss -i src/input.css -o css/tw.css --minify', 'Tailwind build script is not canonical');
check(str_starts_with((string) ($package['devDependencies']['tailwindcss'] ?? ''), '^3.'), 'Tailwind must use the v3 CLI');
$tailwind = source("$root/tailwind.config.js");
check(str_contains($tailwind, "darkMode: 'class'"), 'Tailwind dark mode must use the class strategy');
foreach (['index.php', 'pages/**/*.php', 'templates/**/*.php', 'content/**/*.php'] as $glob) {
    check(str_contains($tailwind, $glob), "Tailwind content globs must cover $glob");
}
check(!str_contains(source("$root/css/tw.css"), ':not(.dark)'), 'built CSS must not use :not(.dark)');
check(!str_contains($allUi, ':not(.dark)'), 'templates must not use :not(.dark)');

$publicText = '';
foreach (['index.php', 'functions.php', 'content/en.php', 'content/ru.php', 'templates/header.php', 'templates/footer.php', 'pages/home.php', 'pages/privacy.php'] as $file) {
    $publicText .= source("$root/$file");
}
check(!preg_match('/password|local login|basic auth/i', $publicText), 'local authentication UI/copy detected');
check(!preg_match('/\b(?:WIKI|AUTH|ARCA|INFRA|TUNE)-\d{4}\b/', $publicText), 'internal task identifier detected');
check(!preg_match('/100\.(?:6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.\d{1,3}\.\d{1,3}/', $publicText), 'private mesh address detected');

// Dependency gate: no OSV ignore/waiver; picomatch 4.x pinned to latest published 4.0.7 (wiki-arcana-www#33).
$ciWorkflow = source("$root/.github/workflows/ci.yml");
$packageJson = source("$root/package.json");
$lockfile = source("$root/package-lock.json");
check(!is_file("$root/osv-scanner.toml"), 'osv-scanner.toml ignore/waiver must not exist');
check(str_contains($ciWorkflow, '"$scanner" scan source -r .'), 'CI OSV step must scan without --config ignore');
check(!str_contains($ciWorkflow, '--config osv-scanner.toml'), 'CI OSV step must not pass an ignore config');
check(str_contains($packageJson, '"picomatch@>=4.0.0 <4.0.7": "4.0.7"'), 'package.json must override picomatch 4.x to 4.0.7');
check(!str_contains($lockfile, 'picomatch-4.0.5.tgz'), 'package-lock must not resolve nested picomatch 4.0.5');
check(str_contains($lockfile, 'picomatch-4.0.7.tgz') || str_contains($lockfile, 'picomatch-2.3.'), 'package-lock must resolve picomatch after override');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "site tests: {$checks} passed\n";
