/**
 * AuthPage — handles the dedicated auth page (login.php, register.php and forgot-password.php templates).
 *
 * State machine with explicit states: LOGIN, REGISTER, FORGOT,
 * ACTIVATION_CODE, RESET_CODE, RESET_PASSWORD.
 */

import AuthApi from './auth/auth-api.ts';
import { MAX_FIELDS, TAB_FORMS } from './auth/auth-config.ts';
import AuthFormBinder from './auth/auth-form-binder.ts';
import AuthStore from './auth/auth-store.ts';

interface AuthResponse {
    readonly success: boolean;
    readonly message?: string;
    readonly data?: {
        readonly token?: string;
        readonly nonce?: string;
        readonly email?: string;
        readonly reset_token?: string;
        readonly requires_activation?: boolean;
    };
}

type AuthAction =
    | 'show-forgot'
    | 'show-login'
    | 'show-register'
    | 'back-to-login'
    | 'login'
    | 'register'
    | 'forgot'
    | 'verify-activation'
    | 'verify-reset-code'
    | 'reset-password'
    | 'resend-reset-code'
    | 'resend-activation-code';

const EMAIL_GATED_ACTIONS: readonly AuthAction[] = [
    'show-forgot',
    'forgot',
    'verify-activation',
    'verify-reset-code',
    'reset-password',
    'resend-reset-code',
    'resend-activation-code',
];

export default class AuthPage {
    private readonly card: HTMLElement | null;
    private readonly restUrl: string = '';
    private nonce = '';
    private readonly homeUrl: string = '/';
    private readonly emailEnabled: boolean = true;
    private readonly store: AuthStore | null = null;
    private readonly api: AuthApi | null = null;
    private readonly binder: AuthFormBinder | null = null;

    private flowData: { email?: string; reset_token?: string } = {};
    private overlay: HTMLElement | null = null;

    constructor() {
        this.card = document.querySelector<HTMLElement>('.bs-ac');
        if (this.card === null) {
            return;
        }

        this.restUrl = this.card.getAttribute('data-rest-url') ?? '';
        this.nonce = this.card.getAttribute('data-nonce') ?? '';
        const cacheVersion = this.card.getAttribute('data-cache-version') ?? '0';
        this.homeUrl = this.card.getAttribute('data-home-url') ?? '/';
        this.emailEnabled = this.card.getAttribute('data-email-enabled') !== '0';

        this.store = new AuthStore(cacheVersion);
        this.api = new AuthApi(this.restUrl, this.nonce, this.store);
        this.binder = new AuthFormBinder();

        this.api.setUnauthorizedHandler(() => {
            this.flowData = {};
            this.showForm('login');
        });

        this.bindAllForms();
        this.bindActions();
        this.handleHashNavigation();
    }

    private bindAllForms(): void {
        if (this.card === null || this.binder === null) {
            return;
        }
        const panels = this.card.querySelectorAll<HTMLElement>('[data-bs-af]');
        for (const panel of panels) {
            this.binder.bind(panel);
        }
    }

    private bindActions(): void {
        if (this.card === null) {
            return;
        }

        this.card.addEventListener('click', (e) => {
            if (!(e.target instanceof HTMLElement)) {
                return;
            }
            const trigger = e.target.closest('[data-blazing-sun-auth-action]');
            if (trigger === null) {
                return;
            }
            e.preventDefault();
            const action = trigger.getAttribute('data-blazing-sun-auth-action');
            if (action !== null) {
                this.handleAction(action as AuthAction);
            }
        });

        this.card.addEventListener('click', (e) => {
            if (!(e.target instanceof HTMLElement)) {
                return;
            }
            const tab = e.target.closest('[data-blazing-sun-auth-tab]');
            if (tab === null) {
                return;
            }
            e.preventDefault();
            const tabName = tab.getAttribute('data-blazing-sun-auth-tab') ?? '';
            this.showForm(tabName);
        });
    }

    private handleHashNavigation(): void {
        if (window.location.hash === '#register') {
            this.showForm('register');
        }
    }

    private handleAction(action: AuthAction): void {
        if (!this.emailEnabled && EMAIL_GATED_ACTIONS.includes(action)) {
            return;
        }

        switch (action) {
            case 'show-forgot':
                this.showForm('forgot-password');
                break;
            case 'show-login':
                this.showForm('login');
                break;
            case 'show-register':
                this.showForm('register');
                break;
            case 'back-to-login':
                this.flowData = {};
                this.showForm('login');
                break;
            case 'login':
                void this.submitLogin();
                break;
            case 'register':
                void this.submitRegister();
                break;
            case 'forgot':
                void this.submitForgotPassword();
                break;
            case 'verify-activation':
                void this.submitVerifyActivation();
                break;
            case 'verify-reset-code':
                void this.submitVerifyResetCode();
                break;
            case 'reset-password':
                void this.submitResetPassword();
                break;
            case 'resend-reset-code':
                void this.resendResetCode();
                break;
            case 'resend-activation-code':
                void this.resendActivationCode();
                break;
        }
    }

    /* Panel switching */

    private showForm(name: string): void {
        if (this.card === null) {
            return;
        }

        const panels = this.card.querySelectorAll<HTMLElement>('[data-bs-af]');
        const target = this.card.querySelector<HTMLElement>(`[data-bs-af="${name}"]`);
        if (target === null) {
            // Login, register and forgot-password are separate pages: a form that is not on this one lives at its own address.
            const pageUrl = this.card.getAttribute(`data-${name}-url`);
            if (pageUrl !== null && pageUrl !== '') {
                window.location.href = pageUrl;
            }
            return;
        }

        for (const panel of panels) {
            panel.classList.toggle('bs-ac-pan-a', panel.getAttribute('data-bs-af') === name);
        }

        const isTabForm = this.isTabForm(name);
        const tabs = this.card.querySelector<HTMLElement>('.bs-ac-tabs');
        const backBar = this.card.querySelector<HTMLElement>('[data-blazing-sun-auth-back-bar]');

        if (tabs !== null) {
            tabs.style.display = isTabForm ? '' : 'none';
        }
        if (backBar !== null) {
            backBar.style.display = isTabForm ? 'none' : '';
        }

        if (isTabForm) {
            const tabBtns = this.card.querySelectorAll<HTMLElement>('[data-blazing-sun-auth-tab]');
            const maxTabs = 5;
            const len = Math.min(tabBtns.length, maxTabs);
            for (let i = 0; i < len; i++) {
                const btn = tabBtns[i];
                if (btn === undefined) {
                    continue;
                }
                const isActive = btn.getAttribute('data-blazing-sun-auth-tab') === name;
                btn.classList.toggle('bs-ac-tab-a', isActive);
                btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
            }
        }

        this.injectFlowData(name);

        const activePanel = this.getActivePanel();
        if (activePanel !== null) {
            this.clearMessages(activePanel);
            const firstInput = activePanel.querySelector<HTMLInputElement>('.bs-af-i:not([readonly])');
            firstInput?.focus();
        }
    }

    private getActivePanel(): HTMLElement | null {
        return this.card?.querySelector<HTMLElement>('.bs-ac-pan-a') ?? null;
    }

    private isTabForm(name: string): boolean {
        return (TAB_FORMS as readonly string[]).includes(name);
    }

    private injectFlowData(formName: string): void {
        const panel = this.getActivePanel();
        if (panel === null) {
            return;
        }

        if (formName === 'activation-code' || formName === 'reset-code') {
            const emailField = panel.querySelector<HTMLInputElement>('input[name="email"]');
            if (emailField !== null && this.flowData.email !== undefined && this.flowData.email !== '') {
                emailField.value = this.flowData.email;
            }
        }

        if (formName === 'reset-password') {
            const tokenField = panel.querySelector<HTMLInputElement>('input[name="reset_token"]');
            if (tokenField !== null && this.flowData.reset_token !== undefined && this.flowData.reset_token !== '') {
                tokenField.value = this.flowData.reset_token;
            }
        }
    }

    /* Form submissions */

    private async submitLogin(): Promise<void> {
        const panel = this.getActivePanel();
        if (panel === null || this.api === null || this.store === null) {
            return;
        }

        const usernameInput = panel.querySelector<HTMLInputElement>('input[name="username_or_email"]');
        const passwordInput = panel.querySelector<HTMLInputElement>('input[name="password"]');
        if (usernameInput === null || passwordInput === null) {
            return;
        }

        const username = usernameInput.value.trim();
        const password = passwordInput.value;

        if (username === '' || password === '') {
            this.showMessage(panel, 'error', 'Please fill in all fields.');
            return;
        }

        this.setLoading(panel, true);
        this.clearMessages(panel);
        this.blockPage();

        try {
            const data = (await this.api.post('login', {
                username_or_email: username,
                password,
            })) as AuthResponse;

            if (data.success && data.data !== undefined) {
                if (data.data.token !== undefined && data.data.token !== '') {
                    this.store.setToken(data.data.token);
                }
                if (data.data.nonce !== undefined && data.data.nonce !== '') {
                    this.nonce = data.data.nonce;
                    this.api.setNonce(data.data.nonce);
                }
                this.redirectAfterLogin();
            } else {
                this.setLoading(panel, false);
                this.unblockPage();
                if (data.data?.requires_activation === true) {
                    if (!this.emailEnabled) {
                        this.showMessage(panel, 'error', data.message ?? 'Login failed.');
                        return;
                    }
                    this.flowData.email = data.data.email ?? '';
                    this.showForm('activation-code');
                } else {
                    this.showMessage(panel, 'error', data.message ?? 'Login failed.');
                }
            }
        } catch {
            this.setLoading(panel, false);
            this.unblockPage();
            this.showMessage(panel, 'error', 'An error occurred. Please try again.');
        }
    }

    private async submitRegister(): Promise<void> {
        const panel = this.getActivePanel();
        if (panel === null || this.api === null || this.binder === null) {
            return;
        }

        const form = panel.querySelector<HTMLElement>('.bs-af');

        // Every required box: terms, plus terms/privacy and minimum age in GDPR mode.
        const unchecked = Array.from(panel.querySelectorAll<HTMLInputElement>('[data-bs-validate-agree]')).some(
            (box) => !box.checked
        );
        if (unchecked) {
            if (form !== null) {
                this.binder.getValidator().validateAll(form);
            }
            this.showMessage(panel, 'error', 'You must agree to the Terms and Conditions.');
            return;
        }

        const fieldInputs = {
            username: panel.querySelector<HTMLInputElement>('input[name="username"]'),
            email: panel.querySelector<HTMLInputElement>('input[name="email"]'),
            first_name: panel.querySelector<HTMLInputElement>('input[name="first_name"]'),
            last_name: panel.querySelector<HTMLInputElement>('input[name="last_name"]'),
            password: panel.querySelector<HTMLInputElement>('input[name="password"]'),
            password_confirm: panel.querySelector<HTMLInputElement>('input[name="password_confirm"]'),
        };
        if (fieldInputs.username === null || fieldInputs.email === null) {
            return;
        }

        const values: Record<string, string> = {};
        const keys = Object.keys(fieldInputs) as (keyof typeof fieldInputs)[];
        const len = Math.min(keys.length, MAX_FIELDS);
        for (let i = 0; i < len; i++) {
            const key = keys[i];
            if (key === undefined) {
                continue;
            }
            const input = fieldInputs[key];
            if (input !== null) {
                values[key] = input.value.trim();
            }
        }

        // GDPR mode: the server checks these again and stores the acceptances.
        for (const name of ['accept_terms', 'confirm_age', 'marketing_opt_in']) {
            const box = panel.querySelector<HTMLInputElement>(`input[name="${name}"]`);
            if (box !== null) {
                values[name] = box.checked ? 'true' : 'false';
            }
        }

        if (
            values.username === '' ||
            values.email === '' ||
            values.first_name === '' ||
            values.last_name === '' ||
            values.password === '' ||
            values.password_confirm === ''
        ) {
            if (form !== null) {
                this.binder.getValidator().validateAll(form);
            }
            this.showMessage(panel, 'error', 'Please fill in all fields.');
            return;
        }

        if (values.password !== values.password_confirm) {
            this.showMessage(panel, 'error', 'Passwords do not match.');
            return;
        }

        const pw = values.password ?? '';
        if (pw.length < 8) {
            this.showMessage(panel, 'error', 'Password must be at least 8 characters.');
            return;
        }

        this.setLoading(panel, true);
        this.clearMessages(panel);
        this.blockPage();

        try {
            const data = (await this.api.post('register', values)) as AuthResponse;
            this.setLoading(panel, false);
            this.unblockPage();
            if (data.success) {
                if (!this.emailEnabled) {
                    this.flowData = {};
                    this.showForm('login');
                    const loginPanel = this.getActivePanel();
                    if (loginPanel !== null) {
                        this.showMessage(loginPanel, 'success', 'Account created. You can now log in.');
                    }
                    return;
                }

                const respEmail = data.data?.email;
                const email = respEmail !== undefined && respEmail !== '' ? respEmail : (values.email ?? '');
                this.flowData.email = email;
                this.showForm('activation-code');
            } else {
                this.showMessage(panel, 'error', data.message ?? 'Registration failed.');
            }
        } catch {
            this.setLoading(panel, false);
            this.unblockPage();
            this.showMessage(panel, 'error', 'An error occurred. Please try again.');
        }
    }

    private async submitForgotPassword(): Promise<void> {
        if (!this.emailEnabled) {
            return;
        }
        const panel = this.getActivePanel();
        if (panel === null || this.api === null) {
            return;
        }

        const emailInput = panel.querySelector<HTMLInputElement>('input[name="email"]');
        if (emailInput === null) {
            return;
        }
        const email = emailInput.value.trim();

        if (email === '') {
            this.showMessage(panel, 'error', 'Please enter your email address.');
            return;
        }

        this.setLoading(panel, true);
        this.clearMessages(panel);
        this.blockPage();

        try {
            await this.api.post('forgot-password', { email });
            this.setLoading(panel, false);
            this.unblockPage();
            this.flowData.email = email;
            this.showForm('reset-code');
        } catch {
            this.setLoading(panel, false);
            this.unblockPage();
            this.showMessage(panel, 'error', 'An error occurred. Please try again.');
        }
    }

    private async resendResetCode(): Promise<void> {
        await this.resendCode('forgot-password', 'A new code has been sent to your email.');
    }

    private async resendActivationCode(): Promise<void> {
        await this.resendCode('resend-activation', 'A new activation code has been sent to your email.');
    }

    private async resendCode(endpoint: string, successMsg: string): Promise<void> {
        if (!this.emailEnabled) {
            return;
        }
        const panel = this.getActivePanel();
        if (panel === null || this.api === null) {
            return;
        }

        const email = this.flowData.email ?? '';
        if (email === '') {
            this.showMessage(panel, 'error', 'Session expired. Please start over.');
            return;
        }

        this.setLoading(panel, true);
        this.clearMessages(panel);

        try {
            await this.api.post(endpoint, { email });
            this.setLoading(panel, false);
            this.showMessage(panel, 'success', successMsg);

            const codeInput = panel.querySelector<HTMLInputElement>('input[name="code"]');
            if (codeInput !== null) {
                codeInput.value = '';
                codeInput.focus();
            }
        } catch {
            this.setLoading(panel, false);
            this.showMessage(panel, 'error', 'An error occurred. Please try again.');
        }
    }

    private async submitVerifyActivation(): Promise<void> {
        if (!this.emailEnabled) {
            return;
        }
        const panel = this.getActivePanel();
        if (panel === null || this.api === null) {
            return;
        }

        const codeInput = panel.querySelector<HTMLInputElement>('input[name="code"]');
        const emailInput = panel.querySelector<HTMLInputElement>('input[name="email"]');
        if (codeInput === null || emailInput === null) {
            return;
        }

        const code = codeInput.value.trim();
        const email = emailInput.value.trim();

        if (code === '' || email === '') {
            this.showMessage(panel, 'error', 'Please enter the 6-digit code.');
            return;
        }

        this.setLoading(panel, true);
        this.clearMessages(panel);

        try {
            const data = (await this.api.post('verify-activation', { email, code })) as AuthResponse;
            this.setLoading(panel, false);
            if (data.success) {
                this.showMessage(panel, 'success', data.message ?? 'Account activated! You can now log in.');
                this.flowData = {};
                setTimeout(() => {
                    this.showForm('login');
                }, 1500);
            } else {
                this.showMessage(panel, 'error', data.message ?? 'Invalid code.');
            }
        } catch {
            this.setLoading(panel, false);
            this.showMessage(panel, 'error', 'An error occurred. Please try again.');
        }
    }

    private async submitVerifyResetCode(): Promise<void> {
        if (!this.emailEnabled) {
            return;
        }
        const panel = this.getActivePanel();
        if (panel === null || this.api === null) {
            return;
        }

        const codeInput = panel.querySelector<HTMLInputElement>('input[name="code"]');
        const emailInput = panel.querySelector<HTMLInputElement>('input[name="email"]');
        if (codeInput === null || emailInput === null) {
            return;
        }

        const code = codeInput.value.trim();
        const email = emailInput.value.trim();

        if (code === '' || email === '') {
            this.showMessage(panel, 'error', 'Please enter the 6-digit code.');
            return;
        }

        this.setLoading(panel, true);
        this.clearMessages(panel);

        try {
            const data = (await this.api.post('verify-reset-code', { email, code })) as AuthResponse;
            this.setLoading(panel, false);
            if (data.success && data.data?.reset_token !== undefined && data.data.reset_token !== '') {
                this.flowData.reset_token = data.data.reset_token;
                this.showForm('reset-password');
            } else {
                this.showMessage(panel, 'error', data.message ?? 'Invalid code.');
            }
        } catch {
            this.setLoading(panel, false);
            this.showMessage(panel, 'error', 'An error occurred. Please try again.');
        }
    }

    private async submitResetPassword(): Promise<void> {
        if (!this.emailEnabled) {
            return;
        }
        const panel = this.getActivePanel();
        if (panel === null || this.api === null) {
            return;
        }

        const newPassInput = panel.querySelector<HTMLInputElement>('input[name="new_password"]');
        const confirmInput = panel.querySelector<HTMLInputElement>('input[name="new_password_confirm"]');
        const tokenInput = panel.querySelector<HTMLInputElement>('input[name="reset_token"]');
        if (newPassInput === null || confirmInput === null || tokenInput === null) {
            return;
        }

        const newPassword = newPassInput.value;
        const confirmPassword = confirmInput.value;
        const resetToken = tokenInput.value;

        if (newPassword === '' || confirmPassword === '') {
            this.showMessage(panel, 'error', 'Please fill in all password fields.');
            return;
        }
        if (newPassword !== confirmPassword) {
            this.showMessage(panel, 'error', 'Passwords do not match.');
            return;
        }
        if (newPassword.length < 8) {
            this.showMessage(panel, 'error', 'Password must be at least 8 characters.');
            return;
        }
        if (resetToken === '') {
            this.showMessage(panel, 'error', 'Reset session expired. Please start over.');
            return;
        }

        this.setLoading(panel, true);
        this.clearMessages(panel);

        try {
            const data = (await this.api.post('reset-password', {
                reset_token: resetToken,
                new_password: newPassword,
                new_password_confirm: confirmPassword,
            })) as AuthResponse;
            this.setLoading(panel, false);
            if (data.success) {
                this.showMessage(panel, 'success', data.message ?? 'Password reset! You can now log in.');
                this.flowData = {};
                this.blockPage();
                setTimeout(() => {
                    window.location.href = this.card?.getAttribute('data-login-url') ?? window.location.pathname;
                }, 1500);
            } else {
                this.showMessage(panel, 'error', data.message ?? 'Password reset failed.');
            }
        } catch {
            this.setLoading(panel, false);
            this.showMessage(panel, 'error', 'An error occurred. Please try again.');
        }
    }

    /* Navigation */

    private redirectAfterLogin(): void {
        const params = new URLSearchParams(window.location.search);
        const redirectTo = params.get('redirect_to');

        // Only addresses on this site: redirect_to comes from the URL and must not send a visitor elsewhere.
        if (redirectTo !== null && redirectTo !== '' && AuthPage.isSameOrigin(redirectTo)) {
            window.location.href = redirectTo;
        } else {
            window.location.href = this.homeUrl;
        }
    }

    private static isSameOrigin(address: string): boolean {
        try {
            return new URL(address, window.location.origin).origin === window.location.origin;
        } catch {
            return false;
        }
    }

    /* UI helpers */

    private showMessage(panel: HTMLElement, type: 'error' | 'success', text: string): void {
        const container = panel.querySelector<HTMLElement>('.bs-af-msgs');
        if (container === null) {
            return;
        }

        container.innerHTML = '';

        const msg = document.createElement('div');
        const typeClass = type === 'error' ? 'bs-af-msg-e' : 'bs-af-msg-s';
        msg.className = `bs-af-msg bs-fs14 ${typeClass}`;
        msg.textContent = text;
        container.appendChild(msg);
    }

    private clearMessages(panel: HTMLElement): void {
        const container = panel.querySelector<HTMLElement>('.bs-af-msgs');
        if (container !== null) {
            container.innerHTML = '';
        }
    }

    private setLoading(panel: HTMLElement, loading: boolean): void {
        const btn = panel.querySelector<HTMLButtonElement>('.bs-af-sub');
        if (btn === null) {
            return;
        }

        btn.disabled = loading;

        if (loading) {
            btn.classList.add('bs-af-sub-l');
        } else {
            btn.classList.remove('bs-af-sub-l');
        }
    }

    private blockPage(): void {
        if (this.overlay !== null) {
            return;
        }

        const overlay = document.createElement('div');
        overlay.style.cssText = 'position:fixed;inset:0;z-index:99999;cursor:not-allowed;';
        document.body.appendChild(overlay);
        this.overlay = overlay;
    }

    private unblockPage(): void {
        if (this.overlay === null) {
            return;
        }
        this.overlay.remove();
        this.overlay = null;
    }
}
