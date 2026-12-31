(() => {
    const form = document.getElementById("recovery-form");
    const button = form.querySelector(".auth-submit");

    // The shared validator intercepts invalid submissions during capture.
    form.addEventListener("submit", (event) => {
        if (event.defaultPrevented || button.disabled) {
            event.preventDefault();
            return;
        }

        form.querySelectorAll('[data-password-toggle][aria-pressed="true"]').forEach((toggle) => toggle.click());
        button.disabled = true;
        button.setAttribute("aria-busy", "true");
    });

    window.addEventListener("pageshow", () => {
        button.disabled = false;
        button.removeAttribute("aria-busy");
    });
})();
