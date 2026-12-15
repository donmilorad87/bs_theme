import { bootstrapToast } from '@admin-shared/bootstrap-toast.ts';

/* General page currently has no interactive logic beyond the WP customizer-
 * driven toggles. Wiring a future AJAX save lives here. */

document.addEventListener('DOMContentLoaded', () => {
    bootstrapToast();
});
