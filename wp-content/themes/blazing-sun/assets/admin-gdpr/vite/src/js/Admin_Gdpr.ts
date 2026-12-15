/**
 * GDPR admin page: adds and removes category cards and their sub-option
 * rows. Rows come from <template> elements printed by gdpr-settings.php;
 * `__c__` / `__s__` in them stand for the category / sub-option key.
 * Nothing is saved until the form is submitted.
 */
export default class Admin_Gdpr {
    private added = 0;

    constructor(private readonly root: HTMLElement) {
        root.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const add = target?.closest<HTMLElement>('[data-bs-gdpr-add]');
            if (add) {
                this.add(add);
                return;
            }
            target?.closest('[data-bs-gdpr-remove]')?.closest('[data-bs-gdpr-row]')?.remove();
        });
    }

    private add(button: HTMLElement): void {
        const kind = button.dataset.bsGdprAdd ?? '';
        const template = document.getElementById(`bs_gdpr_tpl_${kind}`);
        const card = button.closest<HTMLElement>('.bs-gdpr-cat');
        const list =
            kind === 'service'
                ? card?.querySelector('[data-bs-gdpr-list="service"]')
                : this.root.querySelector('[data-bs-gdpr-list="category"]');
        if (!(template instanceof HTMLTemplateElement) || !list) {
            return;
        }
        const categoryKey = kind === 'service' ? (card?.dataset.bsGdprKey ?? '') : this.newKey();
        // The template is markup this theme printed itself; only the two key placeholders change.
        list.insertAdjacentHTML(
            'beforeend',
            template.innerHTML.replaceAll('__c__', categoryKey).replaceAll('__s__', this.newKey())
        );
        list.lastElementChild?.querySelector<HTMLInputElement>('input[type="text"]')?.focus();
    }

    private newKey(): string {
        this.added += 1;
        return `n${Date.now().toString(36)}${String(this.added)}`;
    }
}
