import { bootstrapToast } from '@admin-shared/bootstrap-toast.ts';

import Admin_Seo from './Admin_Seo.ts';

document.addEventListener('DOMContentLoaded', () => {
    bootstrapToast();
    new Admin_Seo();
});
