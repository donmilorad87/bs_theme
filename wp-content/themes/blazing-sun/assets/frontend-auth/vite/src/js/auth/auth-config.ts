/**
 * Auth Config — shared constants + validation rules.
 *
 * Standalone copy for the frontend-auth bundle; mirrors the shape in
 * frontend/vite/src/js/auth/auth-config.ts. Types come from the neutral
 * _shared/types/auth tree so consumers can rely on one contract.
 */

import type { AuthFormKey, ValidationConfig } from '@shared-types/auth.ts';

export const STORAGE_TOKEN_KEY = 'bs_auth_token';

export const MAX_FIELDS = 20;

export const AUTH_FORMS: readonly AuthFormKey[] = [
    'login',
    'register',
    'forgot-password',
    'activation-code',
    'reset-code',
    'reset-password',
];

export const TAB_FORMS: readonly AuthFormKey[] = ['login', 'register'];

export const FLOW_FORMS: readonly AuthFormKey[] = [
    'forgot-password',
    'activation-code',
    'reset-code',
    'reset-password',
];

export const VALIDATION: ValidationConfig = {
    EMAIL_REGEX: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
    MIN_USERNAME: 4,
    MIN_PASSWORD: 8,
    PASSWORD_RULES: {
        'min-length': (v) => v.length >= 8,
        lowercase: (v) => /[a-z]/.test(v),
        uppercase: (v) => /[A-Z]/.test(v),
        digit: (v) => /\d/.test(v),
        special: (v) => /[^a-zA-Z0-9]/.test(v),
    },
    USERNAME_RULES: {
        'username-min': (v) => v.length >= 4,
        'username-chars': (v) => v.length === 0 || /^[a-zA-Z0-9._-]+$/.test(v),
        'username-special': (v) => (v.match(/[._-]/g) ?? []).length <= 2,
    },
    CODE_REGEX: /^\d{6}$/,
};
