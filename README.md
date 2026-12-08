# Youth Council Initiative & Consultation Portal

A lightweight civic-technology web application that lets young citizens propose initiatives, support ideas with a single click, and follow the official responses of a youth council. It is **multilingual** (English, Polish, Japanese, Chinese) and uses **role-based access control** with four account types. Built as an MVP with **no frameworks**: only vanilla HTML5, CSS3, JavaScript (ES6+), procedural PHP 8+ with PDO, and MySQL.

> Portfolio project by a technical high school student (INF.02, Cisco CCNA / Network Defense / Ethical Hacker) who serves as a Youth Councilor at district, city and parliamentary levels.

---

## Features

**Public board (`index.php`)**
- Live summary counters calculated in SQL: total initiatives, approved/completed, community votes.
- Instant filtering by category, status, **initiative language** and keyword (JavaScript), with a server-side GET fallback when JavaScript is disabled.
- Cards show category, a **Project** marker, a **language label** (e.g. 🌐 日本語), a colour-coded status badge, author, date, description and the official council comment.
- One-click support via `fetch()` without a page reload. **Click again to withdraw** your support.
- Supporting requires an account (guests see the count and a "log in to support" button). Votes are stored per account in the `votes` table, so the state follows the user to any device and never leaks between accounts that share a browser.
- **Coordinators, board members and admins** see *who supported* each initiative (expandable list with username, role and time).

**Accounts and roles**
- Public registration (`register.php`) always creates a *Member*; nobody can pick a higher role themselves.
- Administrators create accounts, change roles and delete users in `users.php`.

**Multilingual interface**
- Language switcher in the header: English, Polski, 日本語, 中文. The choice is remembered (session + cookie); the first visit follows the browser's language.
- JavaScript messages (validation, voting errors, result counts) follow the chosen language too.

**Initiative language**
- Independent from the interface language: the author chooses the language the initiative is *written in*. It is stored in the database and shown as a label on the card, so a Polish visitor browsing in Polish still sees that an initiative is in Japanese.

---

## Roles and permissions

Each higher role inherits everything from the lower ones.

| Capability | Guest | Member | Coordinator | Board | Admin |
|---|:--:|:--:|:--:|:--:|:--:|
| View board, filter | ✔ | ✔ | ✔ | ✔ | ✔ |
| Support / withdraw support | | ✔ | ✔ | ✔ | ✔ |
| See who supported an initiative | | | ✔ | ✔ | ✔ |
| Submit an idea (`submit.php`) | | ✔ | ✔ | ✔ | ✔ |
| Add a project (`project_new.php`) | | | ✔ | ✔ | ✔ |
| Change status, write council comment, delete initiatives (`admin.php`) | | | | ✔ | ✔ |
| Create accounts, change roles, delete users (`users.php`) | | | | | ✔ |

Polish names: Członek = Member, Koordynator = Coordinator, Zarząd = Board, Administrator = Admin.

**Idea vs. project.** An *idea* (from a member) starts as `submitted` and waits for review. A *project* (from a coordinator) is published immediately with a status the coordinator picks (`under_review`, `approved` or `completed`).

---

## How to create accounts

1. **First administrator:** open `public/setup_admin.php` once, create the account, then **delete the file**. It refuses to run if any user already exists.
2. **Members:** anyone can register at `register.php` (they always get the *Member* role). To close public sign-up, set `ALLOW_REGISTRATION` to `false` in `includes/helpers.php`.
3. **Coordinator / Board / extra admins:** sign in as an administrator, open **Accounts** (`users.php`) and either create an account with the desired role or raise the role of an existing member.

---

## Tech Stack

| Layer     | Technology                                   |
|-----------|----------------------------------------------|
| Front end | HTML5, CSS3 (variables, Grid, Flexbox), Vanilla JS (ES6+) |
| Back end  | PHP 8+ (procedural style), PDO                |
| Database  | MySQL / MariaDB (utf8mb4), 3 tables (`users`, `initiatives`, `votes`) |
| Local env | XAMPP (Apache, MySQL, phpMyAdmin)             |

---

## Project Structure

```
youth-council-portal/
├── config/
│   └── db.php                # PDO connection
├── database/
│   ├── schema.sql            # Fresh install: database, 3 tables, seed data (4 languages)
│   ├── migration_v2.sql      # Upgrade v1 -> v2 (roles, languages)
│   ├── migration_v3.sql      # Upgrade v2 -> v3 (per-account votes table)
│   └── clear_sample_data.sql # How to remove the demo initiatives
├── includes/
│   ├── helpers.php           # Session, e(), CSRF, role system (require_role), flash messages
│   ├── i18n.php              # Language detection, t() / tr() translation helpers
│   ├── lang/                 # en.php, pl.php, ja.php, zh.php (150 keys each)
│   ├── header.php            # Role-aware navigation + language switcher
│   └── footer.php            # Footer + translated strings handed to JavaScript
├── public/
│   ├── css/style.css
│   ├── js/app.js             # Filtering, AJAX voting, validation, confirmations
│   ├── index.php             # Public board
│   ├── submit.php            # Submit an idea           (member+)
│   ├── project_new.php       # Add a project            (coordinator+)
│   ├── admin.php             # Council panel            (board+)
│   ├── users.php             # Account management       (admin)
│   ├── register.php          # Public registration (always "member")
│   ├── login.php / logout.php
│   ├── lang.php              # Language switcher endpoint
│   ├── vote.php              # JSON API (POST): support / withdraw (login required)
│   ├── voters.php            # JSON API (GET): who supported (coordinator+)
│   └── setup_admin.php       # One-time first-admin helper (delete after use!)
└── README.md
```

---

## Security Measures

| Threat | Countermeasure |
|--------|----------------|
| SQL injection | 100% PDO prepared statements, `ATTR_EMULATE_PREPARES = false`. Dynamic WHERE clauses contain only fixed SQL text; all values are bound. `LIKE` wildcards typed by users are escaped. |
| XSS | All output goes through `e()`. `t()` escapes the whole translated string, so user data inside placeholders is safe. Translations for JavaScript are embedded as JSON with `JSON_HEX_*` flags. |
| CSRF | Per-session random token verified with `hash_equals()` on every POST, including voting (via the `X-CSRF-Token` header). |
| Privilege escalation | The role on registration is hard-coded to `member` in SQL, never read from the form. Every protected page calls `require_role()`; role names are validated against a whitelist. |
| Stale permissions | `require_role()` re-reads the role from the database on each protected request, so a demotion or account deletion takes effect immediately. |
| Admin lock-out | An administrator cannot change or delete their own account in `users.php`. |
| Passwords | `password_hash()` / `password_verify()`, transparent rehashing, minimum 10 characters. |
| Sessions | `session_regenerate_id(true)` on login, `HttpOnly` + `SameSite=Lax` cookies, full teardown on logout. |
| Brute force / enumeration | 5 failed logins trigger a 60 s lockout (per session); identical error for unknown user and wrong password; hash computed even for unknown users. |
| Open redirect | `lang.php` whitelists the language code and rebuilds the return URL from the Referer (same host, known file pattern). |
| Author spoofing | The author of an idea is the signed-in username, not a form field. |
| Duplicate / fake voting | One vote per account: `UNIQUE (initiative_id, user_id)` in the database. Requests are idempotent (explicit `support` / `withdraw`), and the counter and vote row change in one transaction. |
| Privacy of supporters | `voters.php` checks the role in the database (coordinator+) and returns data as JSON that the browser renders with `textContent` only. |

### Known limitations (honest MVP scope)

- Votes are tied to accounts, but registration has no e-mail verification, so someone could register many accounts. Production options: e-mail verification, CAPTCHA, rate limiting.
- Votes counted before v3 (and the sample data) have no account attached; they stay in the total and are shown as "earlier votes without an account".
- The login throttle is per session, so it does not stop a bot that discards cookies.
- Initiative texts are **not machine-translated**: they stay in the language chosen by the author (that is the intended design; the label tells readers which language it is).
- Public registration has no e-mail verification or CAPTCHA. Disable it with `ALLOW_REGISTRATION` if spam appears.
- No HTTPS enforcement or CSP/HSTS headers in the local setup; add them on a real server.

---

## XAMPP Setup Guide

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy the project to `htdocs/youth-council-portal/` (e.g. `C:\xampp\htdocs\`).
3. **New install:** in phpMyAdmin choose **Import** and select `database/schema.sql`.
   **Upgrading from v1:** open the `youth_council_portal` database, go to the **SQL** tab and run `database/migration_v2.sql` once (old `councilor` accounts become `board`), then `database/migration_v3.sql` once.
   **Upgrading from v2:** run only `database/migration_v3.sql`.
4. Check `config/db.php` (defaults: `localhost`, `root`, empty password).
5. Open `http://localhost/youth-council-portal/public/setup_admin.php`, create the first admin, then **delete that file**.
6. Use the portal at `http://localhost/youth-council-portal/public/index.php`.

### Troubleshooting

- *"Service temporarily unavailable"*: MySQL is not running or `config/db.php` is wrong.
- *"Unknown column 'language'"*: the database is still v1; run `migration_v2.sql`.
- *Japanese/Chinese text shows as `???`*: re-import using `schema.sql` (it sets `utf8mb4`) and make sure files are saved as UTF-8.
- *Voting does nothing / "Table votes doesn't exist"*: run `migration_v3.sql`. Otherwise reload the page (the CSRF token may have expired).

---

## Removing the sample data

`schema.sql` inserts 9 example initiatives (in English, Polish, Japanese and Chinese) so the board is not empty. Remove them before real use:

| Situation | What to do |
|---|---|
| **Before the first import** | Open `database/schema.sql`, delete the whole `INSERT INTO initiatives ... );` block, then import. Tables are created empty. |
| **Already imported, want to keep your own entries** | phpMyAdmin → database `youth_council_portal` → **SQL** tab → paste *Option A* from `database/clear_sample_data.sql` (deletes only the 9 sample rows, matched by title + author). |
| **Already imported, want a completely empty board** | Back up (**Export**), then paste *Option B* from the same file (deletes all initiatives and votes and resets numbering). |
| **Only a few entries** | Log in as board/admin → **Council Panel** → **Delete**. |

User accounts are never touched. Votes of deleted initiatives are removed automatically (`ON DELETE CASCADE`).

---

## What This Project Demonstrates

- Layered architecture without a framework: config, shared includes, pages, one JSON endpoint.
- Role-based access control with a simple numeric hierarchy and database-verified permissions.
- Internationalisation done from scratch, including CJK-safe length validation and per-element `lang` attributes.
- Defence-in-depth security and an honest account of its limits.

## License

Released for educational and portfolio purposes.

**Author:** Mateusz Kostrzeński ("Wykonano przez Mateusz Kostrzeński")
