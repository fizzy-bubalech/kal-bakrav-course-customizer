<?php

declare(strict_types=1);

/**
 * Direct WordPress object-cache probe for Playwright setup.
 *
 * The uPress object-cache drop-in disables itself when $_SERVER['argv'] is a
 * non-empty CLI argument list. Running through `wp eval` therefore falls back to
 * the default in-memory cache and cannot prove that Memcached was flushed.
 *
 * This script is invoked directly as `php tests/fixtures/object-cache-probe.php`
 * inside ddev. It clears argv before loading WordPress so the uPress drop-in
 * initializes, then exercises the real backend across separate processes.
 *
 * Actions (ASTCC_CACHE_PROBE_ACTION):
 *   set    set the probe and verify it can be read in this process
 *   get    print `present` or `cleared` from a separate process
 *   flush  flush the real object cache and require success
 */

$_SERVER['argv'] = [];
$_SERVER['argc'] = 0;
$_SERVER['HTTP_HOST'] = getenv('ASTCC_CACHE_PROBE_HOST') ?: 'kalbakrav-co-il.ddev.site';

$wpRoot = getenv('WP_ROOT') ?: '/var/www/html/public_html';
if (!is_file($wpRoot . '/wp-load.php')) {
    fwrite(STDERR, "[e2e] WP_ROOT does not contain wp-load.php: {$wpRoot}\n");
    exit(1);
}

require $wpRoot . '/wp-load.php';

if (!function_exists('wp_using_ext_object_cache') || !wp_using_ext_object_cache()) {
    fwrite(STDERR, "[e2e] Persistent external object cache is not active.\n");
    exit(2);
}

$action = getenv('ASTCC_CACHE_PROBE_ACTION') ?: 'get';
$key = 'astcc_e2e_reset_probe';
$group = 'astcc_e2e';

switch ($action) {
    case 'set':
        if (wp_cache_set($key, 'present', $group, 60) !== true) {
            fwrite(STDERR, "[e2e] Could not set the object-cache probe.\n");
            exit(3);
        }
        if (wp_cache_get($key, $group) !== 'present') {
            fwrite(STDERR, "[e2e] Object-cache probe was not readable after set.\n");
            exit(4);
        }
        echo 'set';
        break;

    case 'get':
        $value = wp_cache_get($key, $group);
        if ($value === false) {
            echo 'cleared';
        } elseif ($value === 'present') {
            echo 'present';
        } else {
            fwrite(STDERR, "[e2e] Unexpected object-cache probe value: " . var_export($value, true) . "\n");
            exit(5);
        }
        break;

    case 'flush':
        // uPress WP_Object_Cache::flush() combines Memcache::flush() results with
        // `$ret &= ...`, so real success is integer 1. Accept any truthy result;
        // false still fails, and wp_using_ext_object_cache() above prevents a
        // default-backend false positive.
        if (!wp_cache_flush()) {
            fwrite(STDERR, "[e2e] External object-cache flush failed.\n");
            exit(6);
        }
        echo 'flushed';
        break;

    default:
        fwrite(STDERR, "[e2e] Unknown object-cache probe action: {$action}\n");
        exit(7);
}
