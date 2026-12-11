# Marketeka website

The public site: Next.js 16 (App Router, Cache Components) over the Laravel API in `../api`. Every page exists under `/en`, `/si` and `/ta`.

```bash
npm install
cp .env.example .env.local
npm run dev        # http://localhost:3000; the API must run on :8000 (see ../../README.md)
npm run check      # API contract, TypeScript, Vitest, production build
npm run api:types  # after an API change: regenerate src/lib/api/schema.d.ts from ../api/openapi.json
```

| Path | What it is |
|---|---|
| `src/app/[lang]/` | Pages. `layout.tsx` is the shell: top bar, site notice, bottom bar |
| `src/components/ui/` | The design system (09 §2). The gallery is at `/en/design` under `next dev` |
| `src/components/shell/` | Top bar, bottom bar, site notice |
| `src/components/auth/`, `account/` | Sign-in by a one-time code; the account page |
| `src/i18n/` | Languages, paths, hreflang, formatting, and the dictionaries (en, si, ta) |
| `src/lib/api/` | Typed API clients: `publicApi` (cacheable), `serverApi` (one visitor), `browserApi` (in the browser) |
| `src/lib/auth/` | Phone numbers, the safe return path after sign-in, countdowns |

Working rules are in `AGENTS.md`, and the project's rules are in `../../CLAUDE.md`.
