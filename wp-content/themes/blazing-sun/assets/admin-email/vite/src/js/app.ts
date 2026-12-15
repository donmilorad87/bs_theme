import { bootstrapToast } from '@admin-shared/bootstrap-toast.ts';

import Admin_Email from './Admin_Email.ts';

document.addEventListener('DOMContentLoaded', () => {
    bootstrapToast();
    new Admin_Email();
});
