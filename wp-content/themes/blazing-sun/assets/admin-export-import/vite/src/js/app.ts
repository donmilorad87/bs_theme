import { bootstrapToast } from '@admin-shared/bootstrap-toast.ts';

import Admin_ExportImport from './Admin_ExportImport.ts';

document.addEventListener('DOMContentLoaded', () => {
    bootstrapToast();
    new Admin_ExportImport(window.location.origin);
});
