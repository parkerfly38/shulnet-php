# Modules (`App\Services\Modules`)

Admins choose which modules appear in the menus, at `/admin/modules` (Settings permission). Everything is on at first.

| File | Does |
|---|---|
| `app/Enums/Module.php` | Every module: its name, description and group on the page |
| `ModulePolicy` | Which are off (one setting, `disabled_modules`) |
| `resources/js/hooks/use-modules.ts` | `isModuleOn(module)` for menus and dashboard cards, from the shared `disabledModules` prop |
| `resources/js/components/app-sidebar.tsx` | Each menu item's `module` |

- It only hides menu items and dashboard cards. Links inside pages stay, and pages, APIs, scheduled jobs and data of a module that is off all keep working.
- It is separate from permissions: a menu item needs both its module on and the user's permission.
- Dashboards, Users, Members, My Information, settings, API tokens, the audit log and the role report are not modules and always show.

To add a module: a case in `Module`, `module` on its menu items, and `isModuleOn()` around its cards in
`resources/js/pages/admin/dashboard.tsx` and `resources/js/pages/member/dashboard.tsx`. `ModulesTest` checks that the two agree.
