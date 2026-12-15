/**
 * Profile Page Flow Integration Tests
 *
 * Simulates complete user interaction sequences on the profile page:
 * tab switching, save profile, change password, logout, and messages loading.
 *
 * @package BlazingSun
 */

import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

/* ------------------------------------------------------------------ */
/*  Global mocks (before any imports that use them)                    */
/* ------------------------------------------------------------------ */

vi.stubGlobal('fetch', vi.fn());

/* jsdom workaround: scrollIntoView is not implemented */
Element.prototype.scrollIntoView = vi.fn();

import ProfilePage from './profile-page.ts';

/* ------------------------------------------------------------------ */
/*  Shared test utilities                                              */
/* ------------------------------------------------------------------ */

function mockFetchResponses(responseMap) {
    fetch.mockImplementation((url) => {
        const keys = Object.keys(responseMap);
        for (let i = 0; i < keys.length; i++) {
            if (url.indexOf(keys[i]) !== -1) {
                const entry = responseMap[keys[i]];
                return Promise.resolve({
                    status: entry.status || 200,
                    json: () => Promise.resolve(entry.body),
                });
            }
        }
        return Promise.resolve({
            status: 200,
            json: () => Promise.resolve({ success: true }),
        });
    });
}

function fillInput(container, name, value) {
    const input = container.querySelector('input[name="' + name + '"]');
    if (!input) {
        return;
    }
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
}

function getMessages(container) {
    const msgs = container.querySelectorAll('.bs-af-msg');
    const result = [];
    for (let i = 0; i < msgs.length; i++) {
        result.push(msgs[i].textContent);
    }
    return result;
}

function pressEnter(form) {
    const event = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true });
    const firstInput = form.querySelector('input:not([type="hidden"]):not([readonly])');
    if (firstInput) {
        firstInput.dispatchEvent(event);
    }
}

function clickAction(card, action) {
    const btn = card.querySelector('[data-blazing-sun-auth-action="' + action + '"]');
    if (btn) {
        btn.click();
    }
}

async function flushPromises() {
    for (let i = 0; i < 10; i++) {
        await Promise.resolve();
    }
}

const STRONG_PASS = 'Test1234!';
const STRONG_PASS_ALT = 'Other5678@';

/* ------------------------------------------------------------------ */
/*  DOM fixture                                                        */
/* ------------------------------------------------------------------ */

function getProfileCardHTML() {
    return `
    <div class="bs-al">
        <span class="bs-al-gr">John Doe</span>
    </div>
    <div class="bs-pr-c"
         data-rest-url="http://test.local/wp-json/ct/v1/"
         data-nonce="test-nonce-456"
         data-cache-version="1"
         data-auth-url="/login-register/">

        <div class="bs-af bs-af-pro" role="form">
            <div class="bs-af-msgs" role="alert" aria-live="polite"></div>

            <!-- Tab navigation -->
            <div class="bs-af-tabs bs-df" role="tablist">
                <button type="button" class="bs-af-tab bs-af-tab-a bs-fs14" data-bs-profile-tab="profile" role="tab" aria-selected="true">Profile</button>
                <button type="button" class="bs-af-tab bs-fs14" data-bs-profile-tab="messages" role="tab" aria-selected="false">Messages</button>
            </div>

            <!-- Profile tab panel -->
            <div class="bs-af-pan bs-af-pan-a" data-bs-profile-panel="profile" role="tabpanel">
                <div class="bs-af-fs">
                    <div class="bs-af-f">
                        <input type="email" class="bs-af-i bs-af-i-ro bs-fs14" value="user@test.com" readonly>
                    </div>
                    <div class="bs-af-f">
                        <input type="text" class="bs-af-i bs-af-i-ro bs-fs14" value="testuser" readonly>
                    </div>
                    <div class="bs-af-f">
                        <input type="text" class="bs-af-i bs-fs14" name="first_name" value="John"
                               data-bs-validate-required="true">
                    </div>
                    <div class="bs-af-f">
                        <input type="text" class="bs-af-i bs-fs14" name="last_name" value="Doe"
                               data-bs-validate-required="true">
                    </div>
                </div>
                <button type="button" class="bs-af-sub" data-blazing-sun-auth-action="save-profile">Save Profile</button>

                <hr class="bs-af-div">
                <div class="bs-af-cps" data-bs-password-section>
                    <h4 class="bs-af-st">Change Password</h4>
                    <div class="bs-af-msgs" role="alert" aria-live="polite"></div>
                    <div class="bs-af-fs">
                        <div class="bs-af-f">
                            <div class="bs-af-pw">
                                <input type="password" class="bs-af-i bs-fs14" name="current_password"
                                       data-bs-validate-password="true">
                                <button type="button" class="bs-af-pt"></button>
                            </div>
                            <div class="bs-af-val bs-af-val-h" aria-live="polite">
                                <div class="bs-af-r bs-df bs-aic" data-rule="min-length">At least 8 characters</div>
                                <div class="bs-af-r bs-df bs-aic" data-rule="lowercase">One lowercase letter</div>
                                <div class="bs-af-r bs-df bs-aic" data-rule="uppercase">One uppercase letter</div>
                                <div class="bs-af-r bs-df bs-aic" data-rule="digit">One digit</div>
                                <div class="bs-af-r bs-df bs-aic" data-rule="special">One special character</div>
                            </div>
                        </div>
                        <div class="bs-af-f">
                            <div class="bs-af-pw">
                                <input type="password" class="bs-af-i bs-fs14" name="new_password"
                                       data-bs-validate-password="true">
                                <button type="button" class="bs-af-pt"></button>
                            </div>
                            <div class="bs-af-val bs-af-val-h" aria-live="polite">
                                <div class="bs-af-r bs-df bs-aic" data-rule="min-length">At least 8 characters</div>
                                <div class="bs-af-r bs-df bs-aic" data-rule="lowercase">One lowercase letter</div>
                                <div class="bs-af-r bs-df bs-aic" data-rule="uppercase">One uppercase letter</div>
                                <div class="bs-af-r bs-df bs-aic" data-rule="digit">One digit</div>
                                <div class="bs-af-r bs-df bs-aic" data-rule="special">One special character</div>
                                <div class="bs-af-r bs-df bs-aic" data-rule="different" data-rule-compare="current_password">
                                    <span class="bs-af-rd">Must be different from current password</span>
                                    <span class="bs-af-rn">This is your current password</span>
                                </div>
                            </div>
                        </div>
                        <div class="bs-af-f">
                            <div class="bs-af-pw">
                                <input type="password" class="bs-af-i bs-fs14" name="new_password_confirm"
                                       data-bs-validate-match="new_password">
                                <button type="button" class="bs-af-pt"></button>
                            </div>
                            <div class="bs-af-mh bs-af-mh-h" aria-live="polite">
                                <div class="bs-af-r bs-af-mh-pi bs-df bs-aic">Passwords match</div>
                                <div class="bs-af-r bs-af-mh-fi bs-df bs-aic">Passwords do not match</div>
                            </div>
                        </div>
                    </div>
                    <button type="button" class="bs-af-sub bs-af-sub-s bs-af-sub-d" data-blazing-sun-auth-action="change-password" disabled>Change Password</button>
                </div>
            </div>

            <!-- Messages tab panel -->
            <div class="bs-af-pan" data-bs-profile-panel="messages" role="tabpanel" style="display:none;">
                <div class="bs-af-msg-h" id="bs_profile_messages">
                    <p class="bs-af-load bs-fs14">Loading messages...</p>
                </div>
            </div>

            <!-- Logout action (outside tabs, always visible) -->
            <button type="button" data-blazing-sun-auth-action="logout">Logout</button>
        </div>
    </div>`;
}

/* ------------------------------------------------------------------ */
/*  Setup / Teardown                                                   */
/* ------------------------------------------------------------------ */

let locationMock;

beforeEach(() => {
    fetch.mockReset();
    localStorage.clear();
    localStorage.setItem('bs_auth_token', 'existing-jwt-token');

    locationMock = {
        href: 'http://test.local/profile/',
        search: '',
        hash: '',
        pathname: '/profile/',
        reload: vi.fn(),
    };
    delete window.location;
    window.location = locationMock;
});

afterEach(() => {
    vi.useRealTimers();
    document.body.innerHTML = '';
    vi.restoreAllMocks();
});

/* ================================================================== */
/*  Group F: Profile Tab Switching                                     */
/* ================================================================== */

describe('Profile Page Flows — Tab Switching', () => {
    it('31. Profile tab active by default, messages panel hidden', () => {
        document.body.innerHTML = getProfileCardHTML();
        const page = new ProfilePage();

        const profilePanel = document.querySelector('[data-bs-profile-panel="profile"]');
        const messagesPanel = document.querySelector('[data-bs-profile-panel="messages"]');

        expect(profilePanel.classList.contains('bs-af-pan-a')).toBe(true);
        expect(messagesPanel.style.display).toBe('none');
    });

    it('32. Clicking messages tab shows messages panel, hides profile', () => {
        document.body.innerHTML = getProfileCardHTML();
        mockFetchResponses({
            'user-messages': { status: 200, body: { success: true, data: { messages: [] } } },
        });
        const page = new ProfilePage();

        const messagesTab = document.querySelector('[data-bs-profile-tab="messages"]');
        messagesTab.click();

        const profilePanel = document.querySelector('[data-bs-profile-panel="profile"]');
        const messagesPanel = document.querySelector('[data-bs-profile-panel="messages"]');

        expect(profilePanel.classList.contains('bs-af-pan-a')).toBe(false);
        expect(profilePanel.style.display).toBe('none');
        expect(messagesPanel.classList.contains('bs-af-pan-a')).toBe(true);
        expect(messagesPanel.style.display).toBe('');
    });

    it('33. Messages tab lazy-loads on first activation only (single fetch call)', async () => {
        document.body.innerHTML = getProfileCardHTML();
        mockFetchResponses({
            'user-messages': { status: 200, body: { success: true, data: { messages: [] } } },
        });
        const page = new ProfilePage();

        const messagesTab = document.querySelector('[data-bs-profile-tab="messages"]');
        const profileTab = document.querySelector('[data-bs-profile-tab="profile"]');

        /* First click loads messages */
        messagesTab.click();
        await flushPromises();

        const fetchCount1 = fetch.mock.calls.filter((c) => c[0].indexOf('user-messages') !== -1).length;
        expect(fetchCount1).toBe(1);

        /* Switch away and back */
        profileTab.click();
        messagesTab.click();
        await flushPromises();

        const fetchCount2 = fetch.mock.calls.filter((c) => c[0].indexOf('user-messages') !== -1).length;
        expect(fetchCount2).toBe(1);
    });
});

/* ================================================================== */
/*  Group G: Save Profile                                              */
/* ================================================================== */

describe('Profile Page Flows — Save Profile', () => {
    it('34. Save sends first_name/last_name to API with JWT auth', async () => {
        document.body.innerHTML = getProfileCardHTML();
        mockFetchResponses({
            'profile/update': {
                status: 200,
                body: { success: true, message: 'Profile updated.', data: { display_name: 'Jane Smith' } },
            },
        });
        const page = new ProfilePage();
        const card = document.querySelector('.bs-pr-c');

        fillInput(card, 'first_name', 'Jane');
        fillInput(card, 'last_name', 'Smith');
        clickAction(card, 'save-profile');

        await flushPromises();

        expect(fetch).toHaveBeenCalledTimes(1);

        const callOpts = fetch.mock.calls[0][1];
        expect(callOpts.headers['Authorization']).toBe('Bearer existing-jwt-token');

        const body = JSON.parse(callOpts.body);
        expect(body.first_name).toBe('Jane');
        expect(body.last_name).toBe('Smith');
    });

    it('35. Success updates header greeting display name', async () => {
        document.body.innerHTML = getProfileCardHTML();
        mockFetchResponses({
            'profile/update': { status: 200, body: { success: true, data: { display_name: 'Updated Name' } } },
        });
        const page = new ProfilePage();
        const card = document.querySelector('.bs-pr-c');

        fillInput(card, 'first_name', 'Updated');
        fillInput(card, 'last_name', 'Name');
        clickAction(card, 'save-profile');

        await flushPromises();

        const greeting = document.querySelector('.bs-al-gr');
        expect(greeting.textContent).toBe('Updated Name');
    });

    it('36. Shows error when name fields empty', async () => {
        document.body.innerHTML = getProfileCardHTML();
        const page = new ProfilePage();
        const card = document.querySelector('.bs-pr-c');

        fillInput(card, 'first_name', '');
        fillInput(card, 'last_name', '');
        clickAction(card, 'save-profile');

        await flushPromises();

        /* Should NOT have called fetch */
        expect(fetch).not.toHaveBeenCalled();

        const msgs = getMessages(card);
        expect(msgs.length).toBe(1);
        expect(msgs[0]).toContain('name fields');
    });
});

/* ================================================================== */
/*  Group H: Change Password                                           */
/* ================================================================== */

describe('Profile Page Flows — Change Password', () => {
    it('37. Change password button starts disabled', () => {
        document.body.innerHTML = getProfileCardHTML();
        const page = new ProfilePage();
        const btn = document.querySelector('[data-blazing-sun-auth-action="change-password"]');

        expect(btn.disabled).toBe(true);
        expect(btn.classList.contains('bs-af-sub-d')).toBe(true);
    });

    it('38. Button enables when all 3 password fields valid + new differs from current', () => {
        document.body.innerHTML = getProfileCardHTML();
        const page = new ProfilePage();
        const card = document.querySelector('.bs-pr-c');
        const btn = card.querySelector('[data-blazing-sun-auth-action="change-password"]');

        fillInput(card, 'current_password', STRONG_PASS);
        fillInput(card, 'new_password', STRONG_PASS_ALT);
        fillInput(card, 'new_password_confirm', STRONG_PASS_ALT);

        expect(btn.disabled).toBe(false);
    });

    it('39. Same current/new password shows error', async () => {
        document.body.innerHTML = getProfileCardHTML();
        const page = new ProfilePage();
        const card = document.querySelector('.bs-pr-c');

        fillInput(card, 'current_password', STRONG_PASS);
        fillInput(card, 'new_password', STRONG_PASS);
        fillInput(card, 'new_password_confirm', STRONG_PASS);

        /* Button stays disabled because "different" rule fails.
           Enable it to simulate the defense-in-depth check in changePassword(). */
        const btn = card.querySelector('[data-blazing-sun-auth-action="change-password"]');
        btn.disabled = false;
        btn.click();

        await flushPromises();

        expect(fetch).not.toHaveBeenCalled();

        const section = card.querySelector('[data-bs-password-section]');
        const msgs = getMessages(section);
        expect(msgs.length).toBe(1);
        expect(msgs[0]).toContain('different');
    });

    it('40. Successful change clears token + redirects to auth URL after 1500ms', async () => {
        vi.useFakeTimers();
        document.body.innerHTML = getProfileCardHTML();
        mockFetchResponses({
            'profile/change-password': { status: 200, body: { success: true, message: 'Password changed.' } },
        });
        const page = new ProfilePage();
        const card = document.querySelector('.bs-pr-c');

        fillInput(card, 'current_password', STRONG_PASS);
        fillInput(card, 'new_password', STRONG_PASS_ALT);
        fillInput(card, 'new_password_confirm', STRONG_PASS_ALT);
        clickAction(card, 'change-password');

        await flushPromises();

        expect(localStorage.getItem('bs_auth_token')).toBeNull();

        vi.advanceTimersByTime(1500);

        expect(locationMock.href).toBe('/login-register/');

        vi.useRealTimers();
    });

    it('41. Enter keypress submits when enabled, prevented when disabled', async () => {
        document.body.innerHTML = getProfileCardHTML();
        mockFetchResponses({
            'profile/change-password': { status: 200, body: { success: true, message: 'Password changed.' } },
        });
        const page = new ProfilePage();
        const card = document.querySelector('.bs-pr-c');
        const section = card.querySelector('[data-bs-password-section]');

        /* Disabled state — Enter should NOT trigger submit */
        pressEnter(section);
        await flushPromises();
        expect(fetch).not.toHaveBeenCalled();

        /* Fill valid fields — Enter should submit */
        fillInput(card, 'current_password', STRONG_PASS);
        fillInput(card, 'new_password', STRONG_PASS_ALT);
        fillInput(card, 'new_password_confirm', STRONG_PASS_ALT);
        pressEnter(section);
        await flushPromises();

        expect(fetch).toHaveBeenCalledTimes(1);
        expect(fetch.mock.calls[0][0]).toContain('change-password');
    });
});

/* ================================================================== */
/*  Group I: Profile Logout                                            */
/* ================================================================== */

describe('Profile Page Flows — Logout', () => {
    it('42. Logout clears token from localStorage', async () => {
        document.body.innerHTML = getProfileCardHTML();
        const page = new ProfilePage();
        const card = document.querySelector('.bs-pr-c');

        expect(localStorage.getItem('bs_auth_token')).toBe('existing-jwt-token');

        mockFetchResponses({
            logout: { status: 200, body: { success: true } },
        });

        clickAction(card, 'logout');

        expect(localStorage.getItem('bs_auth_token')).toBeNull();
    });

    it('43. Logout calls POST to logout endpoint', async () => {
        document.body.innerHTML = getProfileCardHTML();
        mockFetchResponses({
            logout: { status: 200, body: { success: true } },
        });
        const page = new ProfilePage();
        const card = document.querySelector('.bs-pr-c');

        clickAction(card, 'logout');
        await flushPromises();

        expect(fetch).toHaveBeenCalledTimes(1);
        const callUrl = fetch.mock.calls[0][0];
        expect(callUrl).toContain('logout');
        expect(fetch.mock.calls[0][1].method).toBe('POST');
    });

    it('44. Logout reloads page (success or failure)', async () => {
        document.body.innerHTML = getProfileCardHTML();
        mockFetchResponses({
            logout: { status: 200, body: { success: true } },
        });
        const page = new ProfilePage();
        const card = document.querySelector('.bs-pr-c');

        clickAction(card, 'logout');
        await flushPromises();

        expect(locationMock.reload).toHaveBeenCalled();
    });
});

/* ================================================================== */
/*  Group J: Messages Loading                                          */
/* ================================================================== */

describe('Profile Page Flows — Messages Loading', () => {
    it('45. Messages with data renders message cards', async () => {
        document.body.innerHTML = getProfileCardHTML();
        mockFetchResponses({
            'user-messages': {
                status: 200,
                body: {
                    success: true,
                    data: {
                        messages: [
                            {
                                date: '2025-01-15T12:00:00Z',
                                pointer: 'Support Ticket #42',
                                body: 'Hello, I need help with my order.',
                                replies: [
                                    {
                                        author_name: 'Admin',
                                        date: '2025-01-16T08:00:00Z',
                                        body: 'We will look into this.',
                                    },
                                ],
                            },
                        ],
                    },
                },
            },
        });
        const page = new ProfilePage();
        const messagesTab = document.querySelector('[data-bs-profile-tab="messages"]');
        messagesTab.click();

        await flushPromises();

        const messagesEl = document.querySelector('#bs_profile_messages');
        const cards = messagesEl.querySelectorAll('.bs-af-msgc');
        expect(cards.length).toBe(1);

        const bodyText = cards[0].querySelector('.bs-af-msgc-b').textContent;
        expect(bodyText).toContain('help with my order');

        const replies = cards[0].querySelectorAll('.bs-af-msgr');
        expect(replies.length).toBe(1);
    });

    it('46. API error shows fallback message', async () => {
        document.body.innerHTML = getProfileCardHTML();
        fetch.mockImplementation(() => Promise.reject(new Error('Server down')));

        const page = new ProfilePage();
        const messagesTab = document.querySelector('[data-bs-profile-tab="messages"]');
        messagesTab.click();

        await flushPromises();

        const messagesEl = document.querySelector('#bs_profile_messages');
        expect(messagesEl.textContent).toContain('Could not load messages');
    });

    it('47. Message HTML is escaped (XSS prevention)', async () => {
        document.body.innerHTML = getProfileCardHTML();
        mockFetchResponses({
            'user-messages': {
                status: 200,
                body: {
                    success: true,
                    data: {
                        messages: [
                            {
                                date: '2025-01-15T12:00:00Z',
                                pointer: '<script>alert("xss")</script>',
                                body: '<img onerror="alert(1)" src="x">',
                                replies: [],
                            },
                        ],
                    },
                },
            },
        });
        const page = new ProfilePage();
        const messagesTab = document.querySelector('[data-bs-profile-tab="messages"]');
        messagesTab.click();

        await flushPromises();

        const messagesEl = document.querySelector('#bs_profile_messages');
        const html = messagesEl.innerHTML;

        /* Script/img tags must be escaped, not rendered as real elements */
        expect(html).not.toContain('<script>');
        expect(html).not.toContain('<img');
        expect(html).toContain('&lt;script&gt;');
    });
});
