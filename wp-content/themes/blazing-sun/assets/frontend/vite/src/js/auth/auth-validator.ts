/**
 * AuthValidator — rule-based real-time validation engine.
 *
 * Standalone copy for the frontend-auth bundle; mirrors the shape in
 * frontend/vite/src/js/auth/auth-validator.ts.
 */

import { VALIDATION } from './auth-config.ts';

const MAX_FIELDS = 30;
const MAX_RULES = 10;

type ValidityCallback = (allValid: boolean) => void;

const FIELD_SELECTOR =
    '[data-bs-validate-required], [data-bs-validate-password], [data-bs-validate-email], ' +
    '[data-bs-validate-match], [data-bs-validate-code], [data-bs-validate-username], [data-bs-validate-agree]';

export default class AuthValidator {
    public bindFields(container: HTMLElement, onValidityChange: ValidityCallback | null): void {
        const inputs = container.querySelectorAll<HTMLInputElement>(FIELD_SELECTOR);
        const len = Math.min(inputs.length, MAX_FIELDS);

        for (let i = 0; i < len; i++) {
            const input = inputs[i];
            if (input === undefined) {
                continue;
            }
            const eventType = input.type === 'checkbox' ? 'change' : 'input';

            input.addEventListener(eventType, () => {
                this.validateField(input, container);
                if (onValidityChange !== null) {
                    onValidityChange(this.isFormValid(container));
                }
            });

            if (input.type !== 'checkbox') {
                input.addEventListener('blur', () => {
                    this.validateField(input, container);
                });
            }
        }
    }

    public isFormValid(container: HTMLElement): boolean {
        const inputs = container.querySelectorAll<HTMLInputElement>(FIELD_SELECTOR);
        let count = 0;
        const len = Math.min(inputs.length, MAX_FIELDS);

        for (let i = 0; i < len; i++) {
            const input = inputs[i];
            if (input === undefined) {
                continue;
            }
            count++;
            if (!this._isFieldValid(input, container)) {
                return false;
            }
        }

        return count > 0;
    }

    public validateAll(container: HTMLElement): void {
        const inputs = container.querySelectorAll<HTMLInputElement>(FIELD_SELECTOR);
        const len = Math.min(inputs.length, MAX_FIELDS);

        for (let i = 0; i < len; i++) {
            const input = inputs[i];
            if (input === undefined) {
                continue;
            }
            const isValid = this._isFieldValid(input, container);

            if (input.hasAttribute('data-bs-validate-agree')) {
                this.validateAgreeRules(input);
                continue;
            }

            if (input.hasAttribute('data-bs-validate-password')) {
                this.validatePasswordRules(input, container);
                this.showEmptyFieldHints(input);
                input.classList.toggle('bs-af-i-ok', isValid);
                input.classList.toggle('bs-af-i-bad', !isValid);
                continue;
            }

            if (input.hasAttribute('data-bs-validate-username')) {
                this.validateUsernameRules(input);
                this.showEmptyFieldHints(input);
                input.classList.toggle('bs-af-i-ok', isValid);
                input.classList.toggle('bs-af-i-bad', !isValid);
                continue;
            }

            if (input.hasAttribute('data-bs-validate-email')) {
                this.validateEmailRules(input, true);
                continue;
            }

            if (input.hasAttribute('data-bs-validate-match')) {
                this.updateMatchUI(input, container);
                if (input.value.length === 0) {
                    input.classList.remove('bs-af-i-ok');
                    input.classList.add('bs-af-i-bad');
                }
                continue;
            }

            if (this.isRequiredOnly(input)) {
                this.validateRequiredRules(input, true);
            }
        }
    }

    private showEmptyFieldHints(input: HTMLInputElement): void {
        const field = input.closest<HTMLElement>('.bs-af-f');
        const validation = field?.querySelector<HTMLElement>('.bs-af-val');
        if (validation === null || validation === undefined || input.value.length !== 0) {
            return;
        }
        validation.classList.remove('bs-af-val-h');
        const rules = validation.querySelectorAll<HTMLElement>('.bs-af-r');
        const len = Math.min(rules.length, MAX_RULES);
        for (let j = 0; j < len; j++) {
            const rule = rules[j];
            if (rule !== undefined) {
                rule.classList.add('bs-af-rf');
                rule.classList.remove('bs-af-rp');
            }
        }
    }

    private validateField(input: HTMLInputElement, container: HTMLElement): void {
        const value = input.value;

        if (input.hasAttribute('data-bs-validate-password')) {
            this.validatePasswordRules(input, container);
            const allPass = this._isFieldValid(input, container);
            input.classList.toggle('bs-af-i-ok', allPass && value.length > 0);
            input.classList.toggle('bs-af-i-bad', !allPass && value.length > 0);
        }

        if (input.name === 'current_password') {
            const newPassInput = container.querySelector<HTMLInputElement>('input[name="new_password"]');
            if (newPassInput?.hasAttribute('data-bs-validate-password') === true) {
                this.validatePasswordRules(newPassInput, container);
            }
        }

        if (input.hasAttribute('data-bs-validate-username')) {
            this.validateUsernameRules(input);
            const allPass = this._isFieldValid(input, container);
            input.classList.toggle('bs-af-i-ok', allPass && value.length > 0);
            input.classList.toggle('bs-af-i-bad', !allPass && value.length > 0);
        }

        if (input.hasAttribute('data-bs-validate-email')) {
            this.validateEmailRules(input, false);
        }

        if (this.isRequiredOnly(input)) {
            this.validateRequiredRules(input, false);
        }

        if (input.hasAttribute('data-bs-validate-agree')) {
            this.validateAgreeRules(input);
        }

        if (input.hasAttribute('data-bs-validate-match')) {
            this.updateMatchUI(input, container);
        }

        if (input.name !== '') {
            const reverseMatch = container.querySelector<HTMLInputElement>(`[data-bs-validate-match="${input.name}"]`);
            if (reverseMatch !== null) {
                this.updateMatchUI(reverseMatch, container);
            }
        }
    }

    private isRequiredOnly(input: HTMLElement): boolean {
        return (
            input.hasAttribute('data-bs-validate-required') &&
            !input.hasAttribute('data-bs-validate-password') &&
            !input.hasAttribute('data-bs-validate-username') &&
            !input.hasAttribute('data-bs-validate-email') &&
            !input.hasAttribute('data-bs-validate-match') &&
            !input.hasAttribute('data-bs-validate-code') &&
            !input.hasAttribute('data-bs-validate-agree')
        );
    }

    private validateEmailRules(input: HTMLInputElement, forceShow: boolean): void {
        const value = input.value;
        const field = input.closest<HTMLElement>('.bs-af-f');
        const validation = field?.querySelector<HTMLElement>('.bs-af-val');

        const isEmpty = value.length === 0;
        const passes = !isEmpty && VALIDATION.EMAIL_REGEX.test(value);

        input.classList.toggle('bs-af-i-ok', passes);
        input.classList.toggle('bs-af-i-bad', (forceShow && isEmpty) || (!isEmpty && !passes));

        if (validation === null || validation === undefined) {
            return;
        }

        if (!forceShow && isEmpty) {
            validation.classList.add('bs-af-val-h');
            return;
        }

        validation.classList.remove('bs-af-val-h');

        const rules = validation.querySelectorAll<HTMLElement>('.bs-af-r');
        const len = Math.min(rules.length, MAX_RULES);
        for (let i = 0; i < len; i++) {
            const r = rules[i];
            if (r !== undefined) {
                r.classList.toggle('bs-af-rp', passes);
                r.classList.toggle('bs-af-rf', !passes);
            }
        }
    }

    private validateRequiredRules(input: HTMLInputElement, forceShow: boolean): void {
        const value = input.value.trim();
        const field = input.closest<HTMLElement>('.bs-af-f');
        const validation = field?.querySelector<HTMLElement>('.bs-af-val');

        const filled = value.length > 0;

        input.classList.toggle('bs-af-i-ok', filled);
        input.classList.toggle('bs-af-i-bad', forceShow && !filled);

        if (validation === null || validation === undefined) {
            return;
        }

        if (!forceShow && !filled) {
            validation.classList.add('bs-af-val-h');
            return;
        }

        if (filled) {
            validation.classList.add('bs-af-val-h');
        } else {
            validation.classList.remove('bs-af-val-h');
            const rules = validation.querySelectorAll<HTMLElement>('.bs-af-r');
            const len = Math.min(rules.length, MAX_RULES);
            for (let i = 0; i < len; i++) {
                const r = rules[i];
                if (r !== undefined) {
                    r.classList.add('bs-af-rf');
                    r.classList.remove('bs-af-rp');
                }
            }
        }
    }

    private validateAgreeRules(input: HTMLInputElement): void {
        const checked = input.checked;
        const wrapper = input.closest<HTMLElement>('.bs-af-ag');
        const validation = wrapper?.querySelector<HTMLElement>('.bs-af-val');

        if (validation === null || validation === undefined) {
            return;
        }

        if (checked) {
            validation.classList.add('bs-af-val-h');
        } else {
            validation.classList.remove('bs-af-val-h');
            const rules = validation.querySelectorAll<HTMLElement>('.bs-af-r');
            const len = Math.min(rules.length, MAX_RULES);
            for (let i = 0; i < len; i++) {
                const r = rules[i];
                if (r !== undefined) {
                    r.classList.add('bs-af-rf');
                    r.classList.remove('bs-af-rp');
                }
            }
        }
    }

    private updateMatchUI(input: HTMLInputElement, container: HTMLElement): void {
        const matchName = input.getAttribute('data-bs-validate-match') ?? '';
        const matchInput = container.querySelector<HTMLInputElement>(`input[name="${matchName}"]`);
        if (matchInput === null) {
            return;
        }

        const value = input.value;
        const matches = value === matchInput.value && value.length > 0;
        input.classList.toggle('bs-af-i-ok', matches);
        input.classList.toggle('bs-af-i-bad', value.length > 0 && !matches);

        const field = input.closest<HTMLElement>('.bs-af-f');
        const hint = field?.querySelector<HTMLElement>('.bs-af-mh');
        if (hint !== null && hint !== undefined) {
            hint.classList.toggle('bs-af-mh-p', matches);
            hint.classList.toggle('bs-af-mh-f', value.length > 0 && !matches);
            hint.classList.toggle('bs-af-mh-h', value.length === 0);
        }
    }

    private validatePasswordRules(input: HTMLInputElement, container: HTMLElement): void {
        const value = input.value;
        const field = input.closest<HTMLElement>('.bs-af-f');
        const validation = field?.querySelector<HTMLElement>('.bs-af-val');
        if (validation === null || validation === undefined) {
            return;
        }

        validation.classList.toggle('bs-af-val-h', value.length === 0);

        const rules = validation.querySelectorAll<HTMLElement>('.bs-af-r');
        const len = Math.min(rules.length, MAX_RULES);

        for (let i = 0; i < len; i++) {
            const ruleEl = rules[i];
            if (ruleEl === undefined) {
                continue;
            }
            const ruleName = ruleEl.getAttribute('data-rule') ?? '';

            if (ruleName === 'different') {
                const compareName = ruleEl.getAttribute('data-rule-compare');
                if (compareName !== null && compareName !== '') {
                    const compareInput = container.querySelector<HTMLInputElement>(`input[name="${compareName}"]`);
                    const compareVal = compareInput?.value ?? '';
                    const bothFilled = value.length > 0 && compareVal.length > 0;
                    const isDifferent = bothFilled && value !== compareVal;
                    const isSame = bothFilled && value === compareVal;
                    ruleEl.classList.toggle('bs-af-rp', isDifferent);
                    ruleEl.classList.toggle('bs-af-ri', isSame);
                    ruleEl.classList.remove('bs-af-rf');
                }
                continue;
            }

            if (ruleName === '' || VALIDATION.PASSWORD_RULES[ruleName] === undefined) {
                continue;
            }

            const passes = VALIDATION.PASSWORD_RULES[ruleName](value);
            ruleEl.classList.toggle('bs-af-rp', passes);
            ruleEl.classList.toggle('bs-af-rf', value.length > 0 && !passes);
        }
    }

    private validateUsernameRules(input: HTMLInputElement): void {
        const value = input.value;
        const field = input.closest<HTMLElement>('.bs-af-f');
        const validation = field?.querySelector<HTMLElement>('.bs-af-val');
        if (validation === null || validation === undefined) {
            return;
        }

        validation.classList.toggle('bs-af-val-h', value.length === 0);

        const rules = validation.querySelectorAll<HTMLElement>('.bs-af-r');
        const len = Math.min(rules.length, MAX_RULES);

        for (let i = 0; i < len; i++) {
            const ruleEl = rules[i];
            if (ruleEl === undefined) {
                continue;
            }
            const ruleName = ruleEl.getAttribute('data-rule') ?? '';

            if (ruleName === '' || VALIDATION.USERNAME_RULES[ruleName] === undefined) {
                continue;
            }

            const passes = VALIDATION.USERNAME_RULES[ruleName](value);
            ruleEl.classList.toggle('bs-af-rp', passes);
            ruleEl.classList.toggle('bs-af-rf', value.length > 0 && !passes);
        }
    }

    public _isFieldValid(input: HTMLInputElement, container: HTMLElement): boolean {
        if (input.hasAttribute('data-bs-validate-agree')) {
            return input.checked;
        }

        const value = input.value.trim();

        if (input.hasAttribute('data-bs-validate-required') && value.length === 0) {
            return false;
        }

        if (input.hasAttribute('data-bs-validate-min')) {
            const min = parseInt(input.getAttribute('data-bs-validate-min') ?? '0', 10);
            if (value.length < min) {
                return false;
            }
        }

        if (input.hasAttribute('data-bs-validate-email') && !VALIDATION.EMAIL_REGEX.test(value)) {
            return false;
        }

        if (input.hasAttribute('data-bs-validate-password')) {
            const rules = VALIDATION.PASSWORD_RULES;
            const ruleNames = Object.keys(rules);
            const len = Math.min(ruleNames.length, MAX_RULES);
            for (let i = 0; i < len; i++) {
                const name = ruleNames[i];
                if (name !== undefined && rules[name] !== undefined && !rules[name](value)) {
                    return false;
                }
            }

            const fieldEl = input.closest<HTMLElement>('.bs-af-f');
            const diffRule = fieldEl?.querySelector<HTMLElement>('.bs-af-r[data-rule="different"]');
            if (diffRule !== null && diffRule !== undefined) {
                const compareName = diffRule.getAttribute('data-rule-compare');
                if (compareName !== null && compareName !== '') {
                    const compareInput = container.querySelector<HTMLInputElement>(`input[name="${compareName}"]`);
                    if (compareInput !== null && compareInput.value.length > 0 && value === compareInput.value) {
                        return false;
                    }
                }
            }
        }

        if (input.hasAttribute('data-bs-validate-username')) {
            const rules = VALIDATION.USERNAME_RULES;
            const ruleNames = Object.keys(rules);
            const len = Math.min(ruleNames.length, MAX_RULES);
            for (let i = 0; i < len; i++) {
                const name = ruleNames[i];
                if (name !== undefined && rules[name] !== undefined && !rules[name](value)) {
                    return false;
                }
            }
        }

        if (input.hasAttribute('data-bs-validate-match')) {
            const matchName = input.getAttribute('data-bs-validate-match') ?? '';
            const matchInput = container.querySelector<HTMLInputElement>(`input[name="${matchName}"]`);
            if (matchInput !== null && value !== matchInput.value) {
                return false;
            }
        }

        if (input.hasAttribute('data-bs-validate-code') && !VALIDATION.CODE_REGEX.test(value)) {
            return false;
        }

        return true;
    }
}
