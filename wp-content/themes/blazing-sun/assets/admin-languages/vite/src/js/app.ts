import { bootstrapToast } from '@admin-shared/bootstrap-toast.ts';

import Admin_Languages from './Admin_Languages.ts';

document.addEventListener('DOMContentLoaded', () => {
    bootstrapToast();
    new Admin_Languages();
});
