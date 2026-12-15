/**
 * Auth App — entry point for the login/register page.
 *
 * Standalone Vite bundle loaded only on the login.php, register.php and forgot-password.php templates.
 * Duplicated auth modules from frontend/vite/src/js/auth/.
 */

import AuthPage from './auth-page.ts';

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        new AuthPage();
    });
} else {
    new AuthPage();
}
