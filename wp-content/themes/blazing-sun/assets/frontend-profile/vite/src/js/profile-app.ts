/**
 * Profile App — entry point for the profile page.
 *
 * Standalone Vite bundle loaded only on the profile.php template.
 */

import ProfilePage from './profile-page.ts';
import ProfilePrivacy from './profile-privacy.ts';

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        new ProfilePage();
        new ProfilePrivacy();
    });
} else {
    new ProfilePage();
    new ProfilePrivacy();
}
