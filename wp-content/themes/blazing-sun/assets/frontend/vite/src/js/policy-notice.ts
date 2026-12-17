/**
 * PolicyNotice — the blocking re-acceptance notice a signed-in user sees
 * after a new terms / privacy version (template-parts/gdpr/reconsent.php).
 * It cannot be dismissed with Escape; the way out is accepting or signing out.
 */

interface AcceptAnswer {
    success?: boolean;
    message?: string;
}

export default class PolicyNotice {
    private readonly dialog: HTMLDialogElement | null;

    constructor() {
        this.dialog = document.querySelector<HTMLDialogElement>('dialog[data-bs-reconsent]');
        if (this.dialog === null) {
            return;
        }
        const dialog = this.dialog;
        const accept = dialog.querySelector<HTMLButtonElement>('[data-bs-rc-accept]');
        const box = dialog.querySelector<HTMLInputElement>('[data-bs-rc-ok]');
        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
        });
        box?.addEventListener('change', () => {
            if (accept) {
                accept.disabled = !box.checked;
            }
        });
        accept?.addEventListener('click', () => {
            void this.accept(accept);
        });
        dialog.showModal();
    }

    private async accept(button: HTMLButtonElement): Promise<void> {
        const dialog = this.dialog;
        if (dialog === null) {
            return;
        }
        button.disabled = true;
        try {
            const response = await fetch(dialog.dataset.bsRest ?? '', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': dialog.dataset.bsNonce ?? '' },
                credentials: 'same-origin',
                body: JSON.stringify({ accept: true }),
            });
            const answer = (await response.json()) as AcceptAnswer;
            if (answer.success !== true) {
                throw new Error(answer.message ?? `accept answered ${String(response.status)}`);
            }
            dialog.close();
            dialog.remove();
        } catch (error) {
            console.error('Policy acceptance could not be saved.', error);
            const message = dialog.querySelector<HTMLElement>('[data-bs-rc-msg]');
            if (message) {
                message.textContent = dialog.dataset.bsFail ?? '';
            }
            button.disabled = false;
        }
    }
}
