# CLAUDE.md

## Project
- Backend API for a computer hardware e-commerce site, similar to JIB (Thailand).
- Product Types are categories such as CPU, GPU, and RAM.
- Each Product Type has one blueprint: a template of common spec fields for pre-filling product forms. Users edit the values afterwards.
- Products keep their own copy of spec data as plain text in JSONB, independent of the blueprint.

## Stack & Conventions
- Laravel backend API; follow existing Request, Resource, Service, and Controller patterns.
- Preserve the existing JSON response envelope (`success`, `message`, `data`, `meta` where applicable).
- Use `SoftDeletes` where models already use it, and keep foreign-key/lifecycle behavior intact.

## Scope Discipline
- Make the smallest change needed for the requested task.
- Do not modify seeders, unrelated tests, migrations, or routes unless explicitly requested.
- State assumptions briefly instead of guessing missing domain rules.

## Tests & Verification
- Do not run tests, `php artisan test`, `migrate`, `seed`, `tinker`, or verification scripts automatically.
- Do not attempt to test or work around missing test environments (such as SQLite `:memory:` or scratch DB files) unless explicitly instructed.
- Only run tests or verification commands when explicitly requested in the prompt.