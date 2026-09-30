# Hotel PMS — Laravel application

- **Project rules (authoritative):** `../CLAUDE.md` (the parent folder's CLAUDE.md, loaded automatically). Where anything
  below or in AGENTS.md conflicts with it, `../CLAUDE.md` wins.
- **Laravel Boost guidelines for this app:** @AGENTS.md (regenerate with `php artisan boost:update`; Boost is limited to
  Claude Code in `boost.json`).

## UI conventions (override Boost's Tailwind guidance)

- The admin UI uses the **plain-CSS design system** in `resources/css/admin.css` (classes such as `.card`, `.data`,
  `.form-grid`, `.field`, `.btn`, `.cell-tag`, `.row-act`) and the shared React components in `resources/js/Components`.
- Tailwind is imported **only for its preflight reset**. Do not write Tailwind utility classes and ignore the
  `tailwindcss-development` skill for UI work.
- All user-facing text goes through `lang/en/*.php` (`__()` in PHP, `useT()` in React).
