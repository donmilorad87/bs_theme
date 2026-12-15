import { bootstrapToast } from '@admin-shared/bootstrap-toast.ts';

import Admin_Contact from './Admin_Contact.ts';

document.addEventListener('DOMContentLoaded', () => {
    bootstrapToast();
    new Admin_Contact().initContact();
});
