# Changelog

All notable changes to the Blazing Sun WordPress theme and its bs-* plugins. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versions: [SemVer](https://semver.org/). Newest first.

## [Unreleased]
### Changed
- CI runs only the test groups named in a `[test: …]` flag in the commit message or pull request title; without a flag, and on release tags, every group runs.

## [1.0.2] - 2026-12-18
### Security
- The contact form accepts 5 messages per address per hour, and the type of an uploaded file is checked on the server.
- A password-reset link works only once.
- A/B test visitor cookies are signed, so test results cannot be faked.
### Fixed
- Deploys no longer fail when the WordPress core update has already lifted maintenance mode, so the smoke test runs again.
- A failing code editor start in the admin is logged instead of hidden.
### Changed
- Faster pages: no large cache write on every page view and fewer database queries per request.
- One coding standard for the repo: `.editorconfig`, ESLint, Stylelint (BEM), PHPCS and PHPStan through `npm run lint` and a CI lint job.
### Removed
- Unused classes and helper functions.

## [1.0.1] - 2026-12-18
### Added
- GDPR: privacy requests (with guest verification and due dates), data export, versioned policies with re-acceptance, processing register, breach log, retention, signed consent cookie and a script blocker until consent.
- Privacy and account details in the user profile, and GDPR records screens in the admin.
- Tests are split into feature groups that can run alone, locally and in CI.
### Changed
- The theme switcher saves its choice only after preferences consent.
### Fixed
- Language flags no longer point at a local address, which made browsers ask for local-network access on the live site.
- Deploys retry the SSH connection when the host drops it.

## [1.0.0] - 2026-12-16
### Added
- First release of the Blazing Sun block theme, developed since February 2026: translations and a language switcher, user accounts with login and profile, and the theme's own data layer.
- The bs-* plugins: store (with booking, marketplace and cart recovery), mega menu, authors, related pages, read-page, AI summary, exit popup, A/B testing, media cleanup, theme cleaner and a blackjack calculator.
- Release tags deploy to wordpress.blazingsun.space after the tests and a release check, followed by a smoke test of the live site.
- Licensed under PolyForm Noncommercial 1.0.0.

[Unreleased]: https://github.com/donmilorad87/bs_theme/compare/v1.0.2...HEAD
[1.0.2]: https://github.com/donmilorad87/bs_theme/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/donmilorad87/bs_theme/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/donmilorad87/bs_theme/releases/tag/v1.0.0
