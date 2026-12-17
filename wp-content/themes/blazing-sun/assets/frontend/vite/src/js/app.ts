import AuthHeader from './auth-header.ts';
import BackToTop from './back-to-top.ts';
import ContactForm from './contact-form.ts';
import CookieConsent from './cookie-consent.ts';
import LanguageSwitcher from './language-switcher.ts';
import Navigation from './navigation.ts';
import PolicyNotice from './policy-notice.ts';
import Popup from './popup.ts';
import PrivacyRequest from './privacy-request.ts';
import Search from './search.ts';
import ThemeSwitcher from './theme-switcher.ts';
import './translator.ts';

function bootstrap(): void {
    const themeToggleEnabled = document.body.getAttribute('data-bs-tt') !== 'off';
    if (themeToggleEnabled) {
        new ThemeSwitcher();
    }
    new Navigation();
    new BackToTop();
    new AuthHeader();
    new ContactForm();
    new LanguageSwitcher();
    new Search();
    new CookieConsent();
    new PrivacyRequest();
    new PolicyNotice();
    new Popup();
    // Scripts outside this bundle (blocks, inline code) open and close popups through this.
    (window as Window & { bsPopup?: typeof Popup }).bsPopup = Popup;
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootstrap);
} else {
    bootstrap();
}
