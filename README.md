# Recast Onboarding Portal

A Typeform-style onboarding form for Recast creators, plus an admin dashboard for the team.
Built with plain **PHP 8 + MySQL**: no frameworks, no build step, no Node. It runs on any
Hostinger plan, and you edit it in VS Code like normal files.

---

## What's inside

| Path | What it is |
|---|---|
| `index.php` | The creator onboarding form (one question at a time) |
| `thank-you.php` | The "You're in" screen with the **Back to Discord** button |
| `terms.php` | The Terms & Conditions page. **Replace the placeholder with Recast's real T&Cs + NDA clause** |
| `admin/` | The team dashboard: creators, invites, team & access, CSV export |
| `config.php` | **The only settings file**: database, Discord link, notifications |
| `includes/questions.php` | **The onboarding questions.** Edit, add or reorder them here |
| `assets/css/app.css` | All styling (Recast colours + glass UI) |
| `assets/img/logo.webp` | The Recast logo (replace it with a higher-res file if you have one) |
| `storage/uploads/` | Creators' uploaded screenshots (private, not publicly accessible) |

---

## Deploy on Hostinger (about 10 minutes)

1. **Create a database**
   hPanel → **Databases → MySQL Databases** → create a database + user.
   Copy the database name, username and password.

2. **Fill in `config.php`**
   - `db.name`, `db.user`, `db.pass`: from step 1 (`host` stays `localhost`)
   - `discord_url`: Recast's Discord invite/server link (used by the "Back to Discord" button)
   - `notify_email`: who gets an email when a creator finishes (optional)
   - `discord_webhook`: posts "new creator" in a Discord channel (optional, it's a webhook, not a bot)

3. **Upload the files**
   hPanel → **Files → File Manager** → open `public_html` (or a subdomain folder, e.g.
   `public_html/onboard`) → upload the zip → right-click → **Extract**.
   Make sure the files sit directly in that folder (you should see `index.php` there).

4. **Run setup**
   Open `https://your-domain/admin/setup.php`. It creates the tables and your first **Owner**
   login. The setup page locks itself after that.

5. **Turn on SSL**
   hPanel → **Security → SSL**. Then uncomment the 3 "force HTTPS" lines in `.htaccess`.

6. **Check PHP version**
   hPanel → **Advanced → PHP Configuration** → PHP **8.1 or newer**.

**Tip:** a subdomain such as `join.recast.gg` or `onboard.recast.gg` works well.
hPanel → **Domains → Subdomains** → create it, then upload into its folder.

### Updating later
Edit the files in VS Code → upload the changed files to the same place in File Manager
(or connect Hostinger **Git** under hPanel → Advanced → Git). Nothing needs rebuilding.

---

## Run it on your own computer (optional)

1. Install PHP 8.1+ (`brew install php` on Mac, or XAMPP on Windows).
2. In `config.php` set `'driver' => 'sqlite'` and `'debug' => true` (no MySQL needed).
3. In VS Code open the folder → Terminal → `php -S localhost:8000`
4. Open `http://localhost:8000/admin/setup.php`

Set the driver back to `mysql` (and `debug` back to `false`) before uploading to Hostinger.

---

## How the team uses it

**Two ways to onboard a creator**
- **Open link**: share `https://your-domain/` in Discord. Anyone can fill it in.
  (Turn this off with `allow_open_onboarding => false` if you only want personal links.)
- **Personal invite link**: Admin → **Invite links**. Pre-fills the creator's name and
  automatically assigns their manager and tags. Each link works once.

**Roles** (Admin → Team & access)
| Role | Sees |
|---|---|
| Owner (Bruno, Garvan, Frazier) | Everything: all creators, stats, contract details, team, exports |
| Manager (Max, Harry, Daniel) | Only creators assigned to them. Profile + audience stats, **no contract/finance details** |
| Finance (Shelby) | All creators' contract details and contract status, **no audience stats** |

**On each creator profile**: assign a manager, add tags, set contract status
(Not sent / Sent / Signed, since DocuSign stays as it is now), and keep internal notes.

**Creators page**: search, filter by status / vertical / contract / tag / manager, and
**Export CSV** (opens in Excel, or Google Sheets → File → Import).

---

## Changing the questions

Open `includes/questions.php`. Each question is one block:

```php
[
    'key' => 'country',        // unique id, don't rename after going live
    'type' => 'text',          // text | email | textarea | choice | multi | file
    'required' => true,
    'group' => 'basic',        // basic = everyone, audience = owners+managers, contract = owners+finance
    'label' => 'Which country are you based in?',
    'help' => 'Optional small text under the question',
    'placeholder' => 'e.g. United Kingdom',
    // 'options' => ['A', 'B'], // for choice / multi
],
```

Add, remove or reorder blocks and save. The form, the admin profile and the CSV all update on their own.

## Changing the look
All colours are at the top of `assets/css/app.css` (`--blue`, `--glass`, etc.).
Fonts are **Unbounded** (headings) and **Inter** (text), the same as recast.gg.

---

## Security notes
- Passwords are hashed. Every form is protected against CSRF. Login is rate-limited.
- Uploaded screenshots are stored outside public access and only shown to signed-in team
  members who are allowed to see audience stats.
- `config.php`, `includes/`, `database/` and `storage/` are blocked from the web by `.htaccess`.
- Keep `debug => false` on the live site.
