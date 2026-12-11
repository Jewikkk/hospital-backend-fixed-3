/* ======================================================
   PASSWORD VISIBILITY TOGGLE + CAPS LOCK HINT
   Progressive enhancement for auth pages: buttons with
   [data-pw-toggle] start hidden in markup and are revealed
   here, so no-JS users simply see a normal password field.
   Caps Lock hint: inputs with [data-caps-target="<id>"]
   show the referenced hint element while Caps Lock is on.
====================================================== */
(function () {
    "use strict";

    document.querySelectorAll("[data-pw-toggle]").forEach(function (btn) {
        var wrap = btn.closest(".auth-input-icon") || btn.parentElement;
        if (!wrap) return;
        var input = wrap.querySelector("input");
        if (!input) return;

        btn.hidden = false;

        btn.addEventListener("click", function () {
            var show = input.type === "password";
            input.type = show ? "text" : "password";
            btn.setAttribute("aria-pressed", show ? "true" : "false");
            btn.setAttribute("aria-label", show ? "Hide password" : "Show password");
            btn.innerHTML = '<i class="fa-regular ' + (show ? "fa-eye-slash" : "fa-eye") + '"></i>';
            input.focus();
        });
    });

    document.querySelectorAll("[data-caps-target]").forEach(function (input) {
        var hint = document.getElementById(input.getAttribute("data-caps-target"));
        if (!hint) return;

        function check(e) {
            var on = false;
            try { on = !!(e.getModifierState && e.getModifierState("CapsLock")); } catch (err) { on = false; }
            hint.hidden = !on;
        }

        input.addEventListener("keydown", check);
        input.addEventListener("keyup", check);
        input.addEventListener("blur", function () { hint.hidden = true; });
    });
})();
