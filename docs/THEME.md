# Theme

Do not restyle the admin; extend it with the same tokens and components.

- Tokens: `packages/tokens/base.css` (shared), `packages/tokens/admin.css` (Tailwind 4 `@theme`, light and dark via CSS variables).
- Components in `web/admin/src/components`: `CrudPage`, `DataTable`, `FormField`, `ConfirmDialog`, `Toast`, `Icon`, `IconButton`, `ThemeToggle`, `Brand`, `Splash`, `ImagePanel`, `ToggleCell`, `BilingualField` (unused; English only).
- Layout: `web/admin/src/layout/AppShell.tsx`.
