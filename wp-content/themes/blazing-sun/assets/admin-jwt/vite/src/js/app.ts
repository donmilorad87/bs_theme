import { bootstrapToast } from '@admin-shared/bootstrap-toast.ts';

import Admin_Jwt from './Admin_Jwt.ts';

document.addEventListener('DOMContentLoaded', () => {
    bootstrapToast();
    new Admin_Jwt();
});
