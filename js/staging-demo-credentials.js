(() => {
    const role = document.currentScript?.dataset.demoRole;
    const form = document.getElementById('loginForm');
    if (!role || !form) return;

    const emailInput = form.querySelector('input[type="email"]');
    const passwordInput = form.querySelector('input[type="password"]');
    if (!emailInput || !passwordInput) return;

    let visitorEditedFields = false;
    for (const input of [emailInput, passwordInput]) {
        input.addEventListener('input', () => { visitorEditedFields = true; });
    }

    const canFill = () => !visitorEditedFields && !emailInput.value && !passwordInput.value;

    // The regular sign-in handlers restore Remember Me before this listener runs.
    window.addEventListener('DOMContentLoaded', async () => {
        if (!canFill()) return;
        try {
            const response = await fetch(
                'api/staging-demo-credentials.php?role=' + encodeURIComponent(role),
                { cache: 'no-store', credentials: 'same-origin' }
            );
            if (!response.ok) return;

            const { email, password } = await response.json();
            if (canFill() && typeof email === 'string' && email
                && typeof password === 'string' && password) {
                emailInput.value = email;
                passwordInput.value = password;
            }
        } catch {
            // Manual sign-in is still available.
        }
    }, { once: true });
})();
