# RE DECOR & MORE website

The company website in English (`/`) and Arabic (`/ar`), with an Arabic staff panel (`/admin`).
**The current version is in [`laravel/`](laravel)**: Laravel 13, PHP 8.3+, MySQL 8 or MariaDB 10.6+, made for cPanel hosting. The server needs no Node, Python or Docker.

الموقع الحالي هو فولدر `laravel`، والرفع على cPanel من فولدر `deploy/cpanel`. فولدرات `frontend` و`backend` و`tools` نسخة قديمة محفوظة للرجوع ليها بس.

## Start here

| Read | For |
| --- | --- |
| [laravel/README.md](laravel/README.md) | Running it locally, tests, where things are, commands |
| [docs/v2/AUDIT-AND-MAPPING.md](docs/v2/AUDIT-AND-MAPPING.md) (Arabic) | What moved from the previous version, and how the design brief maps to the pages |
| [deploy/cpanel/ENGINEER-GUIDE-AR.md](deploy/cpanel/ENGINEER-GUIDE-AR.md) (Arabic) | Uploading, updating and rolling back on cPanel |

## What is in the repository

| Folder | What | Status |
| --- | --- | --- |
| `laravel/` | The website and its staff panel | Current |
| `deploy/cpanel/` | Package builder, installer and the hosting guide | Current |
| `docs/v2/` | Documents of the current version | Current |
| `frontend/`, `backend/`, `tools/`, the Docker files, `DEPLOY.md`, the other files in `docs/` | The previous React + FastAPI website: [docs/PREVIOUS_SITE.md](docs/PREVIOUS_SITE.md) | Reference only. Don't build on it |

`laravel/` and `deploy/cpanel/` don't read or run anything from the previous website.

## Rules for any change

- Work on a branch and open a pull request. Merging to `main`, going live, and any change to DNS or mail each need the owner's explicit approval.
- This repository is public. Keep photos, client logos, database contents, `.env` files and passwords out of it.
- Don't invent projects, clients, numbers or testimonials. What is missing stays hidden from visitors.
- A project or a client logo appears to visitors only after its approval is recorded in the panel and it is published.
- The website and the company's other systems stay separate: no shared database, secrets, users or upload folders.

## Design decisions already made

- Dark is the default look. Light is the visitor's choice.
- Projects and clients have their own pages. The home page also carries a selected-projects section and a client-logo strip, each shown only when approved, published content exists, so the home page never shows an empty proof section.
- Projects are in four groups: Commercial & Retail, Interior Design, Administrative, Hospitality. Each project shows its design images and its execution photos separately.
- Staff can edit every sentence, photo, project and office from the panel, without a new release.
- Effects stay light: the site has to feel fast on an ordinary laptop.

## Status

2026-12-23: the Laravel version is merged ([PR 2](https://github.com/mafiia12/redecor-web/pull/2)) and is not live yet. The `test` check in GitHub Actions belongs to the previous website and fails on its old Python packages. The checks of the current version are `PHP 8.3 on …` and `cPanel package`.
