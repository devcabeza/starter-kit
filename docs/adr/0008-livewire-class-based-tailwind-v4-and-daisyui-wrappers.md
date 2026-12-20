# ADR-0008: Class-Based Livewire 4, Tailwind v4 CSS-First, and daisyUI Wrappers

- **Status:** Accepted *(retroactively documented on 2026-12-20)*
- **Date:** 2026-09-18
- **Scope:** Frontend UI, styling & component architecture

## Decision

Standardize the presentation stack around three strict rules:

1. **Class-based Livewire 4 components only:** Components live in `app/Livewire/...` + `resources/views/livewire/...` (created with `--class`), validating inline with `#[Validate]` / `$this->validate()`; single-file components (SFCs) and Laravel Form Requests are avoided.
2. **Tailwind CSS v4 CSS-first + `vite-plus`:** Configuration (`@import 'tailwindcss'`, `@plugin 'daisyui'`, `@theme`, safe-area utilities `pt-safe`/`pb-safe`/`p-safe`/`min-h-screen-safe`) lives in `resources/css/app.css` with no `tailwind.config.js`. `vite.config.js` builds to `dist/` and copies output to `public/build/` for both web and NativePHP asset bundling.
3. **Mandatory daisyUI 5 Blade wrappers:** Views never inline raw daisyUI classes (`btn btn-primary`, `card ...`, `input ...`); all UI primitives go through `resources/views/components/` (`<x-button>`, `<x-input>`, `<x-card>`, etc.) enforcing `@props`, `$attributes->class(...)`, and `min-h-[44px]` mobile touch targets verified by `DaisyUiWrappersTest`.

## Context

In a dual web + mobile UI, inconsistent button heights, missing safe-area insets, and duplicated raw daisyUI class strings quickly degrade mobile ergonomics and make design updates error-prone. Likewise, Livewire v4 defaults to SFCs, which splits conventions when paired with an explicit `app/Livewire` layer.

## Alternatives Considered

| Option | Pros | Cons / Why Rejected |
| :--- | :--- | :--- |
| **Class-based Livewire + CSS-first Tailwind v4 + mandatory daisyUI wrappers** | Uniform PHP structure; single source of truth for 44px touch targets and variants; zero Tailwind v3 config drift | Requires creating a Blade wrapper whenever a new daisyUI primitive is introduced |
| Livewire v4 Single-File Components (SFCs) | Fewer files per component | Mixes PHP logic into `resources/views/components/` and diverges from class-based `app/Livewire` structure |
| Raw daisyUI utility classes in views | Faster one-off markup | Duplicates styling, bypasses `min-h-[44px]` touch targets, and cannot be centrally regression-tested |

## Consequences

- **Positive:** `DaisyUiWrappersTest` guarantees touch targets, loading states, error rendering, and Livewire/Alpine attribute passthrough; `npm run build` produces synced `public/build/` assets ready for NativePHP packaging.
- **Negative / Trade-offs:** Developers and AI tools must pass `--class` to `make:livewire`, author wrappers before using new daisyUI components, and run `npm run build` before mobile packaging or browser tests.
- **Derived rules:** Enforced by `.ai/rules/components/daisyui-wrappers.md` and [`AGENTS.md`](../../AGENTS.md). User-facing UI copy stays in Spanish while code/identifiers stay in English.

## Evidence in Code

- [`resources/css/app.css`](../../resources/css/app.css) — Tailwind v4 CSS-first entry, `@plugin 'daisyui'`, `@theme`, and `*-safe` mobile utilities.
- [`vite.config.js`](../../vite.config.js) — `vite-plus` build to `dist/` synced into `public/build/`.
- [`.ai/rules/components/daisyui-wrappers.md`](../../.ai/rules/components/daisyui-wrappers.md) — wrapper anatomy and anti-patterns.
- [`tests/Feature/Components/DaisyUiWrappersTest.php`](../../tests/Feature/Components/DaisyUiWrappersTest.php) — automated contract tests for `<x-button>`, `<x-input>`, `<x-card>`, `<x-badge>`, and sibling wrappers.
- [`app/Livewire/Auth/MagicLogin.php`](../../app/Livewire/Auth/MagicLogin.php) — example of class-based Livewire component with `#[Validate]`.
