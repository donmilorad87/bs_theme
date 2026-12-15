/**
 * CookieConsent — GDPR cookie banner and options dialog.
 *
 * The markup comes from template-parts/gdpr/cookie-consent.php and is the
 * same for every visitor; this class shows the banner when there is no
 * valid consent cookie, saves the choices, and switches on the scripts the
 * visitor allowed:
 *
 *   <template data-bs-consent="key">…</template>
 *   <script type="text/plain" data-bs-consent="key">…</script>
 *
 *   <iframe data-bs-consent="key" data-bs-src="…">   (set by ScriptBlocker.php)
 *
 * where key is a category id (statistics, marketing, …) or a service id.
 * Under an opt-out law (data-bs-ck-mode="optout") everything counts as
 * allowed until the visitor chooses, unless their browser sends the
 * Global Privacy Control signal.
 * Other code can ask `window.bsConsent.has(key)` or listen for the
 * `bs:consent` event on document.
 *
 * Cookie format (also read by GdprSettings::granted() in PHP):
 *   <version>~<consent id>~<unix time>~<key>.<key>…
 */

export const COOKIE_NAME = 'bs_consent';
const MAX_KEYS = 100;
const MAX_NODES = 200;
const SWITCHES = '[data-bs-ck-cat], [data-bs-ck-svc]';

export interface Consent {
    id: string;
    keys: string[];
}

/** Null when the cookie is missing, malformed or from another consent version. */
export function parseConsent(cookies: string, version: number): Consent | null {
    const match = /(?:^|;\s*)bs_consent=([^;]*)/.exec(cookies);
    const parts = match?.[1]?.split('~') ?? [];
    if (parts.length !== 4 || Number(parts[0]) !== version) {
        return null;
    }
    const keys = (parts[3] ?? '').split('.').filter((key) => /^[a-z0-9_-]+$/.test(key));
    return { id: parts[1] ?? '', keys: keys.slice(0, MAX_KEYS) };
}

export function serializeConsent(version: number, consent: Consent, nowMs: number): string {
    return [String(version), consent.id, String(Math.floor(nowMs / 1000)), consent.keys.join('.')].join('~');
}

/** crypto.randomUUID() only exists on https pages; this covers plain http too. */
function newConsentId(): string {
    if (typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    const hex = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) =>
        byte.toString(16).padStart(2, '0')
    ).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

function keyOf(input: HTMLInputElement): string {
    return input.dataset.bsCkCat ?? input.dataset.bsCkSvc ?? '';
}

export default class CookieConsent {
    private readonly root: HTMLElement | null;
    private readonly dialog: HTMLDialogElement | null = null;
    private readonly version: number = 1;
    private consent: Consent | null = null;
    /** Opt-out law and no choice yet: everything is allowed. */
    private implied = false;

    constructor() {
        this.root = document.getElementById('bs-ck');
        if (this.root === null) {
            return;
        }
        this.dialog = this.root.querySelector<HTMLDialogElement>('.bs-ck-dlg');
        this.version = Number(this.root.dataset.bsCkVersion ?? '1');
        this.consent = parseConsent(document.cookie, this.version);
        const gpc =
            this.root.dataset.bsCkGpc === '1' &&
            (navigator as Navigator & { globalPrivacyControl?: boolean }).globalPrivacyControl === true;
        this.implied = this.consent === null && this.root.dataset.bsCkMode === 'optout' && !gpc;

        window.bsConsent = {
            has: (key: string) => this.has(key),
            open: () => {
                this.open();
            },
        };
        this.bind();
        this.syncSwitches();
        this.setBanner(this.consent === null);
        this.activate();
    }

    public has(key: string): boolean {
        return this.consent === null ? this.implied : this.consent.keys.includes(key);
    }

    /** Every key allowed right now. */
    private allowedKeys(): string[] {
        if (this.consent !== null) {
            return this.consent.keys;
        }
        return this.implied ? this.switches(SWITCHES).map(keyOf) : [];
    }

    private bind(): void {
        // On document: "Cookie settings" buttons also live outside the popup (profile page, footer links).
        document.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target : null;
            if (target?.closest('[data-bs-consent-open]')) {
                event.preventDefault();
                this.open();
                return;
            }
            const grant = target?.closest<HTMLElement>('[data-bs-ck-grant]');
            if (grant) {
                this.store([...new Set([...this.allowedKeys(), grant.dataset.bsCkGrant ?? ''])]);
                return;
            }
            const info = target?.closest<HTMLElement>('[data-bs-ck-open]');
            if (info) {
                this.showPanel(info.dataset.bsCkOpen ?? '');
                return;
            }
            const action = target?.closest<HTMLElement>('[data-bs-ck-action]')?.dataset.bsCkAction;
            if (action !== undefined) {
                this.onAction(action);
            }
        });
        this.root?.addEventListener('change', (event) => {
            if (event.target instanceof HTMLInputElement) {
                this.onSwitch(event.target);
            }
        });
    }

    private onAction(action: string): void {
        switch (action) {
            case 'accept':
                this.setAll(true);
                this.save();
                break;
            case 'reject':
                this.setAll(false);
                this.save();
                break;
            case 'save':
                this.save();
                break;
            case 'back':
                this.showPanel('');
                break;
            case 'close':
                this.dialog?.close();
                break;
        }
    }

    private open(): void {
        this.syncSwitches();
        this.showPanel('');
        if (this.dialog !== null && !this.dialog.open) {
            this.dialog.showModal();
        }
    }

    /** Shows one category's sub-options, or the main list for ''. */
    private showPanel(category: string): void {
        const main = this.root?.querySelector<HTMLElement>('[data-bs-ck-main]');
        const panels = this.root?.querySelectorAll<HTMLElement>('[data-bs-ck-sub]') ?? [];
        if (main) {
            main.hidden = category !== '';
        }
        for (const panel of Array.from(panels).slice(0, MAX_NODES)) {
            panel.hidden = panel.dataset.bsCkSub !== category;
            if (!panel.hidden) {
                panel.querySelector<HTMLElement>('.bs-ck-ttl')?.focus();
            }
        }
    }

    private switches(selector: string): HTMLInputElement[] {
        const found = this.root?.querySelectorAll<HTMLInputElement>(selector) ?? [];
        return Array.from(found)
            .filter((input) => !input.disabled)
            .slice(0, MAX_NODES);
    }

    /** A category switch drives its services; a service switch updates its category. */
    private onSwitch(input: HTMLInputElement): void {
        const category = input.dataset.bsCkCat;
        if (category !== undefined) {
            for (const child of this.switches(`[data-bs-ck-parent="${category}"]`)) {
                child.checked = input.checked;
            }
            return;
        }
        const parent = input.dataset.bsCkParent;
        const parentSwitch = this.switches(`[data-bs-ck-cat="${parent ?? ''}"]`)[0];
        if (parentSwitch) {
            parentSwitch.checked = this.switches(`[data-bs-ck-parent="${parent ?? ''}"]`).some(
                (child) => child.checked
            );
        }
    }

    private setAll(checked: boolean): void {
        for (const input of this.switches(SWITCHES)) {
            input.checked = checked;
        }
    }

    private syncSwitches(): void {
        for (const input of this.switches(SWITCHES)) {
            input.checked = this.has(keyOf(input));
        }
    }

    private save(): void {
        this.store(
            this.switches(SWITCHES)
                .filter((input) => input.checked)
                .map(keyOf)
        );
    }

    /** Writes the choice, records it, and applies it to the page. */
    private store(keys: string[]): void {
        const before = this.allowedKeys();
        this.consent = { id: this.consent?.id ?? newConsentId(), keys };
        this.implied = false;

        const days = Number(this.root?.dataset.bsCkDays ?? '180');
        const secure = location.protocol === 'https:' ? ';Secure' : '';
        document.cookie = `${COOKIE_NAME}=${serializeConsent(this.version, this.consent, Date.now())};path=/;max-age=${String(days * 86400)};SameSite=Lax${secure}`;

        this.log();
        this.dialog?.close();
        this.setBanner(false);

        const revoked = before.filter((key) => !keys.includes(key));
        if (revoked.length > 0) {
            // A script that already ran cannot be unloaded: drop its cookies and start clean.
            this.removeCookies(revoked);
            location.reload();
            return;
        }
        this.activate();
    }

    /** Proof of consent for the site owner; the choice itself already took effect. */
    private log(): void {
        const url = this.root?.dataset.bsCkRest ?? '';
        const nonce = this.root?.dataset.bsCkNonce;
        if (url === '' || this.consent === null) {
            return;
        }
        const headers: Record<string, string> = { 'Content-Type': 'application/json' };
        if (nonce !== undefined) {
            headers['X-WP-Nonce'] = nonce;
        }
        fetch(url, {
            method: 'POST',
            headers,
            credentials: 'same-origin',
            keepalive: true,
            body: JSON.stringify({ consent_id: this.consent.id, keys: this.consent.keys }),
        }).catch((error: unknown) => {
            console.warn('Cookie consent could not be recorded on the server.', error);
        });
    }

    private setBanner(visible: boolean): void {
        const bar = this.root?.querySelector<HTMLElement>('.bs-ck-bar');
        const fab = this.root?.querySelector<HTMLElement>('.bs-ck-fab');
        if (bar) {
            bar.hidden = !visible;
        }
        if (fab) {
            fab.hidden = visible;
        }
    }

    /** Switches on every held-back snippet whose key is allowed. */
    private activate(): void {
        const held = document.querySelectorAll<HTMLElement>(
            'template[data-bs-consent], script[type="text/plain"][data-bs-consent]'
        );
        for (const node of Array.from(held).slice(0, MAX_NODES)) {
            if (!this.has(node.dataset.bsConsent ?? '')) {
                continue;
            }
            if (node instanceof HTMLTemplateElement) {
                const content = node.content.cloneNode(true) as DocumentFragment;
                for (const script of Array.from(content.querySelectorAll('script')).slice(0, MAX_NODES)) {
                    script.replaceWith(CookieConsent.runnable(script));
                }
                document.body.appendChild(content);
                node.remove();
            } else {
                node.replaceWith(CookieConsent.runnable(node as HTMLScriptElement));
            }
        }
        this.activateFrames();
        document.dispatchEvent(new CustomEvent('bs:consent', { detail: { keys: this.allowedKeys() } }));
    }

    /** Loads the embeds that are allowed; the others get a button that allows them. */
    private activateFrames(): void {
        const frames = document.querySelectorAll<HTMLIFrameElement>('iframe[data-bs-src]');
        for (const frame of Array.from(frames).slice(0, MAX_NODES)) {
            const key = frame.dataset.bsConsent ?? '';
            const placeholder = frame.previousElementSibling?.matches('.bs-ck-embed')
                ? frame.previousElementSibling
                : null;
            if (this.has(key)) {
                frame.src = frame.dataset.bsSrc ?? '';
                frame.removeAttribute('data-bs-src');
                frame.hidden = false;
                placeholder?.remove();
            } else if (placeholder === null) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'bs-ck-embed';
                button.dataset.bsCkGrant = key;
                button.textContent = this.root?.dataset.bsCkEmbed ?? '';
                frame.hidden = true;
                frame.before(button);
            }
        }
    }

    /** A parsed-but-inert script only runs when re-created. */
    private static runnable(source: HTMLScriptElement): HTMLScriptElement {
        const script = document.createElement('script');
        for (const attribute of Array.from(source.attributes)) {
            const held = attribute.name === 'type' && attribute.value === 'text/plain';
            if (attribute.name !== 'data-bs-consent' && attribute.name !== 'data-bs-type' && !held) {
                script.setAttribute(attribute.name, attribute.value);
            }
        }
        if (source.dataset.bsType !== undefined) {
            script.type = source.dataset.bsType;
        }
        script.textContent = source.textContent;
        return script;
    }

    /** Expires the cookies listed for the revoked services (`name` or `prefix*`). */
    private removeCookies(revoked: string[]): void {
        const present = document.cookie.split(';').map((pair) => pair.split('=')[0]?.trim() ?? '');
        const domains = [
            '',
            `;domain=${location.hostname}`,
            `;domain=.${location.hostname.split('.').slice(-2).join('.')}`,
        ];

        for (const input of this.switches('[data-bs-ck-svc]')) {
            if (!revoked.includes(input.dataset.bsCkSvc ?? '')) {
                continue;
            }
            const patterns = (input.dataset.bsCkCookies ?? '').split(',').filter((pattern) => pattern !== '');
            const names = present.filter((name) =>
                patterns.some((pattern) =>
                    pattern.endsWith('*') ? name.startsWith(pattern.slice(0, -1)) : name === pattern
                )
            );
            for (const name of names.slice(0, MAX_NODES)) {
                for (const domain of domains) {
                    document.cookie = `${name}=;path=/;max-age=0${domain}`;
                }
            }
        }
    }
}
