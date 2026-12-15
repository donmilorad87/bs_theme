/**
 * AuthProfile — avatar upload, profile save, password change, user messages.
 *
 * Standalone copy for the frontend-profile bundle; mirrors the shape in
 * frontend/vite/src/js/auth/auth-profile.ts.
 */

import type AuthApi from './auth-api.ts';

const MAX_MESSAGES = 100;
const MAX_REPLIES = 100;

type ShowMessage = (container: HTMLElement, type: 'error' | 'success', text: string) => void;
type SetLoading = (container: HTMLElement, loading: boolean) => void;
type DisplayNameCallback = (displayName: string) => void;

interface ProfileResponse {
    readonly success: boolean;
    readonly message?: string;
    readonly data?: {
        readonly avatar_url?: string;
        readonly display_name?: string;
        readonly messages?: readonly Message[];
    };
}

interface Message {
    readonly date: string;
    readonly body: string;
    readonly form_label?: string;
    readonly pointer?: string;
    readonly replies?: readonly Reply[];
}

interface Reply {
    readonly date: string;
    readonly author_name: string;
    readonly body: string;
}

export default class AuthProfile {
    private readonly api: AuthApi;
    private readonly showMessage: ShowMessage;
    private readonly setLoading: SetLoading;

    constructor(api: AuthApi, showMessage: ShowMessage, setLoading: SetLoading) {
        this.api = api;
        this.showMessage = showMessage;
        this.setLoading = setLoading;
    }

    public handleAvatarUpload(container: HTMLElement): void {
        const fileInput = container.querySelector<HTMLInputElement>('.bs-af-av-i');
        if (fileInput === null) {
            return;
        }

        fileInput.onchange = (): void => {
            const file = fileInput.files?.[0];
            if (file === undefined) {
                return;
            }

            const formData = new FormData();
            formData.append('avatar', file);

            this.setLoading(container, true);

            this.api
                .uploadAuth('profile/upload-avatar', formData)
                .then((rawData) => {
                    const data = rawData as ProfileResponse;
                    this.setLoading(container, false);
                    if (data.success && data.data !== undefined) {
                        const avatarImg = container.querySelector<HTMLElement>('.bs-af-av');
                        if (avatarImg !== null && data.data.avatar_url !== undefined && data.data.avatar_url !== '') {
                            avatarImg.style.backgroundImage = `url(${data.data.avatar_url})`;
                            avatarImg.innerHTML = '';
                        }
                        this.showMessage(container, 'success', data.message ?? 'Avatar uploaded.');
                    } else {
                        this.showMessage(container, 'error', data.message ?? 'Upload failed.');
                    }
                })
                .catch(() => {
                    this.setLoading(container, false);
                    this.showMessage(container, 'error', 'An error occurred. Please try again.');
                });

            fileInput.value = '';
        };

        fileInput.click();
    }

    public saveProfile(container: HTMLElement, onSuccess: DisplayNameCallback | null): void {
        const firstName = container.querySelector<HTMLInputElement>('input[name="first_name"]');
        const lastName = container.querySelector<HTMLInputElement>('input[name="last_name"]');
        if (firstName === null || lastName === null) {
            return;
        }

        const firstVal = firstName.value.trim();
        const lastVal = lastName.value.trim();

        if (firstVal === '' || lastVal === '') {
            this.showMessage(container, 'error', 'Please fill in both name fields.');
            return;
        }

        this.setLoading(container, true);

        this.api
            .postAuth('profile/update', {
                first_name: firstVal,
                last_name: lastVal,
            })
            .then((rawData) => {
                const data = rawData as ProfileResponse;
                this.setLoading(container, false);
                if (data.success) {
                    this.showMessage(container, 'success', data.message ?? 'Profile updated.');
                    if (onSuccess !== null && data.data?.display_name !== undefined) {
                        onSuccess(data.data.display_name);
                    }
                } else {
                    this.showMessage(container, 'error', data.message ?? 'Update failed.');
                }
            })
            .catch(() => {
                this.setLoading(container, false);
                this.showMessage(container, 'error', 'An error occurred. Please try again.');
            });
    }

    public loadUserMessages(container: HTMLElement): void {
        const messagesEl = container.querySelector<HTMLElement>('#bs_profile_messages');
        if (messagesEl === null) {
            return;
        }

        this.api
            .getAuth('contact/user-messages')
            .then((rawData) => {
                const data = rawData as ProfileResponse;
                const messages = data.data?.messages;
                if (!data.success || messages === undefined || messages.length === 0) {
                    messagesEl.innerHTML = '<p class="bs-af-msg-none bs-fs14">No messages yet.</p>';
                    return;
                }
                messagesEl.innerHTML = this.renderMessages(messages);
            })
            .catch(() => {
                messagesEl.innerHTML = '<p class="bs-af-msg-none bs-fs14">Could not load messages.</p>';
            });
    }

    public changePassword(container: HTMLElement, onSuccess: (() => void) | null): void {
        const section = container.querySelector<HTMLElement>('[data-bs-password-section]') ?? container;

        const currentPass = container.querySelector<HTMLInputElement>('input[name="current_password"]');
        const newPass = container.querySelector<HTMLInputElement>('input[name="new_password"]');
        const confirmPass = container.querySelector<HTMLInputElement>('input[name="new_password_confirm"]');

        if (currentPass === null || newPass === null || confirmPass === null) {
            return;
        }

        const currentVal = currentPass.value;
        const newVal = newPass.value;
        const confirmVal = confirmPass.value;

        if (currentVal === '' || newVal === '' || confirmVal === '') {
            this.showMessage(section, 'error', 'Please fill in all password fields.');
            return;
        }
        if (currentVal === newVal) {
            this.showMessage(section, 'error', 'New password must be different from your current password.');
            return;
        }
        if (newVal !== confirmVal) {
            this.showMessage(section, 'error', 'New passwords do not match.');
            return;
        }
        if (newVal.length < 8) {
            this.showMessage(section, 'error', 'Password must be at least 8 characters.');
            return;
        }

        this.setLoading(section, true);

        this.api
            .postAuth('profile/change-password', {
                current_password: currentVal,
                new_password: newVal,
                new_password_confirm: confirmVal,
            })
            .then((rawData) => {
                const data = rawData as ProfileResponse;
                this.setLoading(section, false);
                if (data.success) {
                    this.showMessage(section, 'success', data.message ?? 'Password changed.');
                    currentPass.value = '';
                    newPass.value = '';
                    confirmPass.value = '';
                    onSuccess?.();
                } else {
                    this.showMessage(section, 'error', data.message ?? 'Password change failed.');
                }
            })
            .catch(() => {
                this.setLoading(section, false);
                this.showMessage(section, 'error', 'An error occurred. Please try again.');
            });
    }

    private renderMessages(messages: readonly Message[]): string {
        let html = '';
        const limit = Math.min(messages.length, MAX_MESSAGES);

        for (let i = 0; i < limit; i++) {
            const msg = messages[i];
            if (msg === undefined) {
                continue;
            }
            const date = new Date(msg.date).toLocaleDateString();

            html += '<div class="bs-af-msgc">';
            html += '<div class="bs-af-msgc-h">';
            html += `<span class="bs-af-msgc-d">${this.escapeHtml(date)}</span>`;
            html += `<span class="bs-af-msgc-p">${this.escapeHtml(msg.form_label ?? msg.pointer ?? '')}</span>`;
            html += '</div>';
            html += `<p class="bs-af-msgc-b bs-fs14">${this.escapeHtml(msg.body)}</p>`;

            if (msg.replies !== undefined && msg.replies.length > 0) {
                html += this.renderReplies(msg.replies);
            }

            html += '</div>';
        }
        return html;
    }

    private renderReplies(replies: readonly Reply[]): string {
        let html = '';
        const replyLimit = Math.min(replies.length, MAX_REPLIES);
        for (let r = 0; r < replyLimit; r++) {
            const reply = replies[r];
            if (reply === undefined) {
                continue;
            }
            const replyDate = new Date(reply.date).toLocaleDateString();

            html += '<div class="bs-af-msgr">';
            html += '<div class="bs-af-msgr-h">';
            html += `<strong>${this.escapeHtml(reply.author_name)}</strong>`;
            html += `<span>${this.escapeHtml(replyDate)}</span>`;
            html += '</div>';
            html += `<p class="bs-m0">${this.escapeHtml(reply.body)}</p>`;
            html += '</div>';
        }
        return html;
    }

    private escapeHtml(str: string): string {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }
}
