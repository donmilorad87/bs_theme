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
 *   <iframe|img|link|video|audio|embed|source data-bs-consent="key" data-bs-src="…">
 *   <img|source data-bs-srcset="…">, <object data-bs-data="…">   (set by ScriptBlocker.php)
 *
 * where key is a category id (statistics, marketing, …) or a service id.
 * A category counts as allowed only when every service in it is allowed;
 * a script tagged with a service id needs only that service.
 * Under an opt-out law (data-bs-ck-mode="optout") everything counts as
 * allowed until the visitor chooses; the Global Privacy Control signal is
 * a refusal there, recorded as "gpc".
 * Other code can ask `window.bsConsent.has(key)` / `.services()`, call
 * `.open()`, or listen for the `bs:consent` event on document
 * (detail: { keys, services, categories }).
 *
 * Each choice is sent to the consent endpoint, which records it as proof
 * and answers with the consent id, its time and signature; only then is the
 * cookie written (also read by GdprSettings::granted() in PHP):
 *   <version>~<consent id>~<issued at, unix>~<key>.<key>…~<signature>
 * No proof, no grant (Art. 7(1)): when the endpoint fails, a refusal or
 * withdrawal still applies to this page, a grant does not (the banner or
 * dialog stays open with an error).
 */

export const COOKIE_NAME = 'bs_consent';
const MAX_KEYS = 100;
const MAX_NODES = 200;
const SWITCHES = '[data-bs-ck-cat], [data-bs-ck-svc]';
const HELD_SOURCES =
    '[data-bs-consent][data-bs-src], [data-bs-consent][data-bs-srcset], [data-bs-consent][data-bs-data]';
/** srcset before src, so an <img> does not fetch the fallback first. */
const HELD_ATTRIBUTES = ['srcset', 'src', 'data'] as const;
const OPENERS = '[data-bs-consent-open], [data-gdpr-consent-open]';
const MAX_DOMAIN_PARTS = 10;

export interface Consent {
    id: string;
    /** Unix time the server issued the consent at (signed with it). */
    issuedAt: number;
    keys: string[];
    signature: string;
}

type ConsentAction = 'accept_all' | 'reject_all' | 'save' | 'withdraw' | 'gpc';

interface ConsentAnswer {
    success?: boolean;
    consent_id?: string;
    issued_at?: number;
    signature?: string;
    consent_version?: number;
    keys?: string[];
}

/** Null when the cookie is missing, malformed, unsigned or from another consent version. */
export function parseConsent(cookies: string, version: number): Consent | null {
    const match = /(?:^|;\s*)bs_consent=([^;]*)/.exec(cookies);
    const parts = match?.[1]?.split('~') ?? [];
    if (parts.length !== 5 || Number(parts[0]) !== version || !/^[0-9a-f]{32}$/.test(parts[4] ?? '')) {
        return null;
    }
    const keys = (parts[3] ?? '').split('.').filter((key) => /^[a-z0-9_-]+$/.test(key));
    return {
        id: parts[1] ?? '',
        issuedAt: Number(parts[2] ?? '0'),
        keys: keys.slice(0, MAX_KEYS),
        signature: parts[4] ?? '',
    };
}

export function serializeConsent(version: number, consent: Consent): string {
    return [String(version), consent.id, String(consent.issuedAt), consent.keys.join('.'), consent.signature].join('~');
}

/**
 * The cookie domain attributes to try when deleting a cookie: none, the
 * host, and every parent domain. Browsers ignore the ones they may not
 * set (public suffixes such as co.uk), so trying them all is safe.
 */
export function cookieDomains(hostname: string): string[] {
    const parts = hostname.split('.').slice(-MAX_DOMAIN_PARTS);
    const domains = ['', `;domain=${hostname}`];
    for (let index = 1; index < parts.length - 1; index++) {
        domains.push(`;domain=.${parts.slice(index).join('.')}`);
    }
    return domains;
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
    /** Where focus goes back to when the dialog closes. */
    private returnFocus: HTMLElement | null = null;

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
        const optout = this.root.dataset.bsCkMode === 'optout';
        this.implied = this.consent === null && optout && !gpc;

        window.bsConsent = {
            has: (key: string) => this.has(key),
            open: () => {
                this.open();
            },
            services: () => this.split(this.allowedKeys()).services,
        };
        this.bind();
        this.syncSwitches();
        if (this.consent === null && optout && gpc) {
            // The browser already said no: record it, no banner needed.
            void this.store([], 'gpc');
            return;
        }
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
            if (this.root?.isConnected !== true) {
                return;
            }
            if (target?.closest(OPENERS)) {
                event.preventDefault();
                this.open();
                return;
            }
            const grant = target?.closest<HTMLElement>('[data-bs-ck-grant]');
            if (grant) {
                void this.store([...new Set([...this.allowedKeys(), grant.dataset.bsCkGrant ?? ''])], 'save');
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
        // Escape closes the dialog (also where <dialog> does not do it itself) and focus goes back.
        this.dialog?.addEventListener('cancel', (event) => {
            event.preventDefault();
            this.close();
        });
        this.dialog?.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                this.close();
            }
        });
    }

    private onAction(action: string): void {
        switch (action) {
            case 'accept':
                this.setAll(true);
                this.save('accept_all');
                break;
            case 'reject':
                this.setAll(false);
                this.save('reject_all');
                break;
            case 'save':
                this.save('save');
                break;
            case 'back':
                this.showPanel('');
                break;
            case 'close':
                this.close();
                break;
        }
    }

    private open(): void {
        this.syncSwitches();
        this.showPanel('');
        if (this.dialog !== null && !this.dialog.open) {
            this.returnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            this.dialog.showModal();
        }
    }

    private close(): void {
        if (this.dialog?.open === true) {
            this.dialog.close();
        }
        this.returnFocus?.focus();
        this.returnFocus = null;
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
            input.indeterminate = false;
            return;
        }
        this.syncCategory(input.dataset.bsCkParent ?? '');
    }

    /** A category is on only when all its services are; "mixed" when some are. */
    private syncCategory(category: string): void {
        const parentSwitch = this.switches(`[data-bs-ck-cat="${category}"]`)[0];
        const children = this.switches(`[data-bs-ck-parent="${category}"]`);
        if (parentSwitch === undefined || children.length === 0) {
            return;
        }
        const on = children.filter((child) => child.checked).length;
        parentSwitch.checked = on === children.length;
        parentSwitch.indeterminate = on > 0 && on < children.length;
        parentSwitch.setAttribute('aria-checked', parentSwitch.indeterminate ? 'mixed' : String(parentSwitch.checked));
    }

    private setAll(checked: boolean): void {
        for (const input of this.switches(SWITCHES)) {
            input.checked = checked;
        }
    }

    private syncSwitches(): void {
        for (const input of this.switches('[data-bs-ck-svc]')) {
            input.checked = this.has(keyOf(input));
        }
        for (const input of this.switches('[data-bs-ck-cat]')) {
            input.checked = this.has(keyOf(input));
            this.syncCategory(keyOf(input));
        }
    }

    /** Checked services, and the categories that are on (on only when whole). */
    private save(action: ConsentAction): void {
        void this.store(
            this.switches(SWITCHES)
                .filter((input) => input.checked)
                .map(keyOf),
            action
        );
    }

    /** Which keys are services and which are categories. */
    private split(keys: string[]): { services: string[]; categories: string[] } {
        const categories = new Set(this.switches('[data-bs-ck-cat]').map(keyOf));
        return {
            services: keys.filter((key) => !categories.has(key)),
            categories: keys.filter((key) => categories.has(key)),
        };
    }

    /**
     * Records the choice on the server, writes the signed cookie from the
     * answer, then applies it. Revoking something reloads the page once the
     * new cookie is in place.
     */
    private async store(chosen: string[], action: ConsentAction): Promise<void> {
        const before = this.allowedKeys();
        const revoked = before.filter((key) => !chosen.includes(key));
        const keys = [...this.split(chosen).categories, ...this.split(chosen).services];
        const recorded = await this.record(revoked.length > 0 && action !== 'gpc' ? 'withdraw' : action, keys);
        if (!recorded) {
            if (!keys.every((key) => before.includes(key))) {
                // No proof, no grant (Art. 7(1)): keep the choice open and say so.
                this.showError(true);
                return;
            }
            // A refusal still applies to this page; without a signed cookie it is asked again on the next one.
            this.consent = { id: '', issuedAt: 0, keys, signature: '' };
        }
        this.showError(false);
        this.implied = false;
        this.close();
        this.setBanner(false);
        if (revoked.length > 0) {
            // A script that already ran cannot be unloaded: drop its cookies and start clean.
            this.removeCookies(revoked);
            location.reload();
            return;
        }
        this.activate();
    }

    /** Sends the choice as proof of consent and writes the cookie the server signed. False when it was not recorded. */
    private async record(action: ConsentAction, keys: string[]): Promise<boolean> {
        const url = this.root?.dataset.bsCkRest ?? '';
        if (url === '') {
            return false;
        }
        const headers: Record<string, string> = { 'Content-Type': 'application/json' };
        const nonce = this.root?.dataset.bsCkNonce;
        if (nonce !== undefined) {
            headers['X-WP-Nonce'] = nonce;
        }
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers,
                credentials: 'same-origin',
                keepalive: true,
                body: JSON.stringify({
                    action,
                    services: keys,
                    consent_version: this.version,
                    banner_hash: this.root?.dataset.bsCkHash ?? '',
                    page: location.pathname,
                    locale: document.documentElement.lang,
                }),
            });
            const answer = (await response.json()) as ConsentAnswer;
            if (
                !response.ok ||
                answer.consent_id === undefined ||
                answer.signature === undefined ||
                answer.issued_at === undefined
            ) {
                throw new Error(`consent endpoint answered ${String(response.status)}`);
            }
            this.writeCookie(answer.consent_version ?? this.version, {
                id: answer.consent_id,
                issuedAt: answer.issued_at,
                keys: (answer.keys ?? []).slice(0, MAX_KEYS),
                signature: answer.signature,
            });
            return true;
        } catch (error) {
            console.warn('Cookie consent could not be recorded on the server.', error);
            return false;
        }
    }

    private writeCookie(version: number, consent: Consent): void {
        this.consent = consent;
        const days = Number(this.root?.dataset.bsCkDays ?? '180');
        const secure = location.protocol === 'https:' ? ';Secure' : '';
        document.cookie = `${COOKIE_NAME}=${serializeConsent(version, consent)};path=/;max-age=${String(days * 86400)};SameSite=Lax${secure}`;
    }

    /** Shows or hides the "could not save" message in the banner and the dialog. */
    private showError(visible: boolean): void {
        const messages = this.root?.querySelectorAll<HTMLElement>('[data-bs-ck-error]') ?? [];
        for (const message of Array.from(messages).slice(0, MAX_NODES)) {
            message.hidden = !visible;
        }
        // A grant from an embed button has neither banner nor dialog on screen: open the dialog to show the error.
        const bar = this.root?.querySelector<HTMLElement>('.bs-ck-bar');
        if (visible && this.dialog?.open !== true && bar?.hidden !== false) {
            this.open();
        }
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
        this.activateSources();
        const keys = this.allowedKeys();
        document.dispatchEvent(new CustomEvent('bs:consent', { detail: { keys, ...this.split(keys) } }));
    }

    /**
     * Gives held-back embeds, pixels and style sheets their address back when
     * allowed; a blocked embed gets a button that allows it.
     */
    private activateSources(): void {
        const held = document.querySelectorAll<HTMLElement>(HELD_SOURCES);
        for (const node of Array.from(held).slice(0, MAX_NODES)) {
            const key = node.dataset.bsConsent ?? '';
            if (!(node instanceof HTMLIFrameElement)) {
                if (this.has(key)) {
                    CookieConsent.restore(node);
                }
                continue;
            }
            const frame = node;
            const placeholder = frame.previousElementSibling?.matches('.bs-ck-embed')
                ? frame.previousElementSibling
                : null;
            if (this.has(key)) {
                CookieConsent.restore(frame);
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

    /** Puts the held-back addresses back: href on a link, srcset / src / data elsewhere. */
    private static restore(node: HTMLElement): void {
        for (const name of HELD_ATTRIBUTES) {
            const value = node.getAttribute(`data-bs-${name}`);
            if (value !== null) {
                node.setAttribute(name === 'src' && node instanceof HTMLLinkElement ? 'href' : name, value);
                node.removeAttribute(`data-bs-${name}`);
            }
        }
        if (node instanceof HTMLSourceElement && node.parentElement instanceof HTMLMediaElement) {
            node.parentElement.load(); // a player picks its source only when (re)loaded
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
        const domains = cookieDomains(location.hostname);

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
