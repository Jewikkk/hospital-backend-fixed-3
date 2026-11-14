<?php

if (! function_exists('vasset')) {
    /**
     * asset() with a cache-busting version query.
     *
     * Why this exists. The domain sits behind Cloudflare, which applies a
     * four-hour browser cache TTL to CSS and JS. Those files are served with an
     * unversioned URL, so after a deploy the edge keeps handing back the
     * previous release's stylesheet for up to four hours while the HTML — which
     * is not cached the same way — updates immediately. The result is a page
     * whose markup is newer than its stylesheet, which looks like the deploy
     * broke the design rather than like a cache miss.
     *
     * filemtime() rather than a build timestamp or APP_VERSION: the URL changes
     * exactly when the file's contents were replaced, and stays identical
     * between deploys. A per-request token would defeat caching entirely; a
     * fixed version string would need editing by hand and would be forgotten.
     *
     * Falls back to plain asset() when the file is absent, so a missing asset
     * still produces a URL rather than an error.
     */
    function vasset(string $path): string
    {
        $url = asset($path);
        $absolute = public_path(ltrim($path, '/'));

        return is_file($absolute) ? $url.'?v='.filemtime($absolute) : $url;
    }
}
