<?php

declare(strict_types=1);

/** Detect the preferred language in cookie, browser, then default order. */
function detect_lang(): string
{
    global $config;
    $supported = $config['supported_langs'];
    $default = $config['default_lang'];

    if (isset($_COOKIE['lang']) && in_array($_COOKIE['lang'], $supported, true)) {
        return $_COOKIE['lang'];
    }

    $accept = strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    foreach ($supported as $candidate) {
        if (str_starts_with($accept, $candidate)) {
            return $candidate;
        }
    }

    return $default;
}

/** Build a language-prefixed internal URL. */
function lang_url(string $path, ?string $override_lang = null): string
{
    global $lang;
    $language = $override_lang ?? $lang;
    $path = '/' . ltrim($path, '/');
    return "/{$language}{$path}";
}

/** Return the current path without query parameters or language prefix. */
function current_path(): string
{
    global $config;
    $uri = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    $uri = rtrim($uri, '/') ?: '/';
    $languages = array_map(static fn (string $item): string => preg_quote($item, '#'), $config['supported_langs']);
    $pattern = '#^/(' . implode('|', $languages) . ')(/.*)?$#';

    if (preg_match($pattern, $uri, $matches)) {
        return rtrim($matches[2] ?? '/', '/') ?: '/';
    }

    return $uri;
}

/**
 * Return the current query string with a leading '?', or '' when empty.
 *
 * Parameters are copied verbatim (order, duplicates, arrays). A query with control
 * characters is dropped (header injection in Location); non-ASCII bytes and spaces are
 * percent-encoded (invalid UTF-8 would otherwise blank an escaped href); a result over
 * 2048 bytes is dropped, so a Location header stays within the FastCGI header buffer.
 */
function current_query_suffix(?string $requestUri = null): string
{
    if ($requestUri !== null) {
        if (preg_match('/[\x00-\x1F\x7F]/', $requestUri) === 1) {
            return '';
        }
        $qPos = strpos($requestUri, '?');
        $raw = $qPos === false ? '' : substr($requestUri, $qPos + 1);
    } elseif (isset($_SERVER['QUERY_STRING']) && is_string($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '') {
        $raw = $_SERVER['QUERY_STRING'];
    } else {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        if (preg_match('/[\x00-\x1F\x7F]/', $uri) === 1) {
            return '';
        }
        $qPos = strpos($uri, '?');
        $raw = $qPos === false ? '' : substr($uri, $qPos + 1);
    }
    $hashPos = strpos($raw, '#');
    if ($hashPos !== false) {
        $raw = substr($raw, 0, $hashPos);
    }
    if ($raw === '' || preg_match('/[\x00-\x1F\x7F]/', $raw) === 1) {
        return '';
    }
    $raw = (string) preg_replace_callback('/[^\x21-\x7E]/', static fn (array $m): string => rawurlencode($m[0]), $raw);
    return strlen($raw) > 2048 ? '' : '?' . $raw;
}

/**
 * Build a same-origin language-switch URL preserving the current route and query string.
 * Browser fragments (#hash) are preserved client-side.
 */
function lang_switch_url(string $targetLang, ?string $path = null, ?string $requestUri = null): string
{
    $route = $path ?? current_path();
    $route = '/' . ltrim($route, '/\\');
    if (preg_match('/[\x00-\x1F\x7F]/', $route) === 1) {
        $route = '/';
    }
    return lang_url($route, $targetLang) . current_query_suffix($requestUri);
}

/** Translate a content key for the active language. */
function t(string $key): string
{
    static $strings = [];
    global $config, $lang;

    if ($strings === []) {
        $file = $config['paths']['content'] . "/{$lang}.php";
        $strings = is_file($file) ? require $file : [];
    }

    return $strings[$key] ?? $key;
}

/** Build an absolute site URL. */
function url(string $path = ''): string
{
    global $config;
    $base = rtrim($config['site_url'], '/');
    $path = ltrim($path, '/');
    return $path === '' ? $base : "{$base}/{$path}";
}
