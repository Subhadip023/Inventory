# Codebase & Developer Rules

This document defines the architectural conventions, state management rules, backend patterns, and coding standards for this repository.

---

## 1. Technology Stack Overview

- **Backend**: Laravel 11 (PHP 8.2+)
- **Frontend**: React 18 + Inertia.js
- **Styling**: Tailwind CSS + Flowbite React
- **Build Tool**: Vite

---

## 2. Directory Structure & Organization

```
resources/js/
├── Components/       # Reusable UI components (Form, Modal, Buttons, UI)
├── Layouts/          # Page wrappers (GuestLayout, DashboardLayout)
├── Pages/            # Inertia views (Auth, Welcome, Dashboard, Users, etc.)
└── utils/            # Helper functions and constants
```

---

## 3. Core Software Engineering Principles

### DRY (Don't Repeat Yourself)
- **Component Reusability**: Extract repeated UI markup (inputs, buttons, modal dialogs, status badges) into modular components located in `@/Components/`. Do not copy-paste component JSX blocks across pages.
- **Utility Functions**: Extract repeated helper functions (date formatting, currency formatting, URL parameter parsers) into `@/utils/`.
- **Backend Services & Scopes**: Abstract redundant database queries or multi-step business logic into Eloquent model scopes, traits, or dedicated Service classes instead of repeating raw queries across controllers.

### SOLID Principles
- **Single Responsibility Principle (SRP)**:
  - **Backend**: Controllers should solely handle request orchestration and Inertia responses. Move validation into Form Request classes (`StoreUserRequest`), and business logic into models or services.
  - **Frontend**: React components should serve a single clear purpose (e.g., `PasswordInput` manages visibility toggle, `GuestLayout` manages split-screen wrapping).
- **Open/Closed Principle (OCP)**:
  - Design components and layout wrappers to be extendable via props and `children` slots without modifying core internal structure.
- **Liskov Substitution Principle (LSP)**:
  - Maintain consistent prop signatures across related components (e.g. button variants, input fields) so they can be substituted predictably.
- **Interface Segregation Principle (ISP)**:
  - Pass only the specific props required by a component rather than dumping large unparsed objects.
- **Dependency Inversion Principle (DIP)**:
  - Rely on abstractions and Laravel's Dependency Injection container rather than hardcoding concrete dependencies inside controllers.

---

## 4. Frontend Development Rules

### Inertia.js & React Conventions
- **Form Handling**:
  - Always use Inertia's `useForm` hook for handling user inputs and submission state (`data`, `setData`, `post`, `put`, `delete`, `processing`, `errors`, `reset`).
  - Implement `onFinish` callbacks to clean up sensitive fields (e.g. password fields).
- **Page Props**:
  - Access global auth state via `usePage().props.auth.user`.
  - Access flash notifications via `usePage().props.flash`.
- **Iconography**:
  - Import icons exclusively from `react-icons/hi` (Heroicons).
- **Dark Mode Support**:
  - Include responsive dark mode utility classes (`dark:bg-slate-900`, `dark:text-white`, `dark:border-slate-800`).

---

## 5. Backend Development Rules

### Laravel Standards
- **Controllers & Inertia Response**:
  - Return Inertia render calls: `return Inertia::render('Path/To/Page', [ 'prop' => $data ]);`.
- **Validation**:
  - Use dedicated Form Request classes (`StoreUserRequest`, `UpdateUserRequest`) for request validation.
- **Database & Models**:
  - Table and column names must be `snake_case`.
  - Models must define `$fillable` attributes and clear Eloquent relationships.

---

## 6. Build & Quality Assurance Workflow

- **Production Asset Compilation**:
  - Use Bun, not npm (`bun install`, `bun add`); commit `bun.lock`. `package-lock.json` is an unused leftover: delete it once the server has been deployed with the Bun version of `deploy.sh`, not before (the old script fails without it).
  - Always run `bun run build` after making modifications to React components or CSS files to ensure build integrity and verify zero bundling errors.
- **Code Consistency**:
  - Preserve existing comments and docstrings.
  - Do not introduce breaking changes to component prop signatures without updating dependent pages.
