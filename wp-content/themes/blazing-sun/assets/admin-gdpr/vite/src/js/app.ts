import Admin_Gdpr from './Admin_Gdpr.ts';

document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector<HTMLElement>('.bs-gdpr');
    if (root !== null) {
        new Admin_Gdpr(root);
    }
});
