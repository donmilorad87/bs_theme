import AjaxClient from '@admin-shared/AjaxClient.ts';
import { bootstrapToast } from '@admin-shared/bootstrap-toast.ts';

import Admin_Search from './Admin_Search.ts';
import EngineForm from './EngineForm.ts';

document.addEventListener('DOMContentLoaded', () => {
    const toast = bootstrapToast();
    new Admin_Search();

    const section = document.querySelector<HTMLElement>('.bs-search-section');
    const form = document.querySelector<HTMLFormElement>('[data-bs-search-engine]');
    if (section !== null && form !== null) {
        new EngineForm(form, new AjaxClient(section.dataset.ajaxUrl ?? '', section.dataset.nonce ?? ''), toast);
    }
});
