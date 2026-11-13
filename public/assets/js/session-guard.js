/* ======================================================
   SESSION GUARD - closes the back-button privacy gap.

   Even when a page is served with Cache-Control: no-store,
   modern browsers (Chrome 117+, Safari) may keep it in the
   back/forward cache (bfcache) for in-session Back/Forward
   navigation. If the user has since logged out (or was idled
   out by the session-timeout middleware), pressing Back would
   re-render the stored panel without any request reaching
   the server - so the server-side login redirect never fires.

   This guard listens for restored pages and forces a reload:
   the reload is a real request, so the auth middleware can
   bounce logged-out sessions to the login page, and a still
   valid session simply gets a harmless refresh of the page.
   Loaded by layouts/app.blade.php (staff) and
   layouts/portal.blade.php (patient portal).
====================================================== */
(function () {
    "use strict";

    function restoredFromCache(event) {
        if (event && event.persisted) {
            return true;
        }
        var nav = window.performance && window.performance.getEntriesByType
            ? window.performance.getEntriesByType("navigation")[0]
            : null;
        return !!(nav && nav.type === "back_forward");
    }

    window.addEventListener("pageshow", function (event) {
        if (restoredFromCache(event)) {
            // Real request this time: logged out -> login page,
            // still logged in -> same page refreshed.
            window.location.reload();
        }
    });
})();
