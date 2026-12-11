# Recast Onboarding Portal

A Typeform-style onboarding form for Recast creators, plus an admin dashboard for the team.
Built with plain **PHP 8 + MySQL**: no frameworks, no build step, no Node. It runs on any
Hostinger plan, and you edit it in VS Code like normal files.

---

## What's inside

| Path | What it is |
|---|---|
| `index.php` | Dashboard entry point |
| `onboard.php` | The creator onboarding form (one question at a time) |
| `thank-you.php` | The "You're in" screen with the **Back to Discord** button |
| `sign.php` | The contract signing page creators open from their signing link |
| `terms.php` | The Terms & Conditions page. **Replace the placeholder with Recast's real T&Cs + NDA clause** |
| `admin/` | The team dashboard: creators, invites, **contracts**, **forms (form builder)**, team & access, CSV export |
| `config.example.php` | Default settings. Copy to the Git-ignored `config.php` to customize your installation |
| `includes/questions.php` | The starter form's questions (used once, at setup). After that, edit forms in **Admin → Forms** |
| `includes/forms.php` | Form helpers (question types, who-can-see rules, saving answers) |
| `includes/contracts.php` | Contract helpers (placeholders, formatting, signed copy) |
| `assets/js/sign.js` | The signature pad (draw with finger/mouse, or type) |
| `assets/css/document.css` | The white, printable contract page (Print → Save as PDF) |
| `assets/js/form-builder.js` | The drag-free form builder used in Admin → Forms |
| `assets/css/app.css` | All styling (Recast colours + glass UI) |
| `assets/img/logo.webp` | The Recast logo (replace it with a higher-res file if you have one) |
| `storage/uploads/` | Creators' uploaded screenshots (private, not publicly accessible) |

---

## Deploy on Hostinger (about 10 minutes)

1. **Create a database**
   hPanel → **Databases → MySQL Databases** → create a database + user.
   Copy the database name, username and password.

2. **Fill in `config.php`**
   - Copy `config.example.php` to `config.php` on the server. Keep this file and any `includes/config.local.php` credentials override on the server.
   - `db.name`, `db.user`, `db.pass`: from step 1 (`host` stays `localhost`)
   - `discord_url`: Recast's Discord invite/server link (used by the "Back to Discord" button)
   - `notify_email`: who gets an email when a creator finishes (optional)
   - `discord_webhook`: posts "new creator" in a Discord channel (optional, it's a webhook, not a bot)

3. **Upload the files**
   hPanel → **Files → File Manager** → open `public_html` (or a subdomain folder, e.g.
   `public_html/onboard`) → upload the zip → right-click → **Extract**.
   Make sure the files sit directly in that folder (you should see `index.php` there).

4. **Run setup**
   Open `https://your-domain/admin/setup.php`. It creates the tables, the starter form and your
   first **Owner** login. The setup page locks itself after that.
   (Already running an older version? Just upload the new files. The database updates itself
   on the next page load, and existing creators keep their answers.)

5. **Turn on SSL**
   hPanel → **Security → SSL**. Then uncomment the 3 "force HTTPS" lines in `.htaccess`.

6. **Check PHP version**
   hPanel → **Advanced → PHP Configuration** → PHP **8.1 or newer**.

**Tip:** a subdomain such as `join.recast.gg` or `onboard.recast.gg` works well.
hPanel → **Domains → Subdomains** → create it, then upload into its folder.

### Updating later
Edit the files in VS Code → upload the changed files to the same place in File Manager
(or connect Hostinger **Git** under hPanel → Advanced → Git). Nothing needs rebuilding.
If your Hostinger Git checkout previously tracked `config.php`, back it up before the first
deployment that removes it from Git. Restore your server copy afterward.

---

## Run it on your own computer (optional)

1. Install PHP 8.1+ (`brew install php` on Mac, or XAMPP on Windows).
2. Copy `config.example.php` to `config.php`, then set `'driver' => 'sqlite'` and `'debug' => true` (no MySQL needed).
3. In VS Code open the folder → Terminal → `php -S localhost:8000`
4. Open `http://localhost:8000/admin/setup.php`

Set the driver back to `mysql` (and `debug` back to `false`) before uploading to Hostinger.

---

## How the team uses it

**Two ways to onboard a creator**
- **Open link**: share `https://your-domain/onboard.php` in Discord to open the default form.
  The `allow_open_onboarding` setting controls this default entry point.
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

**Creators page**: search, filter by status / vertical / form / contract / tag / manager, and
**Export CSV** (opens in Excel, or Google Sheets → File → Import).

---

## Forms (Admin → Forms, Owners only)

You can run several onboarding forms at once, e.g. one for gambling streamers and one for
OnlyFans / Telegram talent.

- **Create form**: type a name, then add questions in the builder.
- **Question types**: Short answer, Email, Long answer, Single choice, Multiple choice, File upload.
- For each question you set: the question text, help text, placeholder, options (for choices),
  **Required** on/off, and **who in the team can see the answer**:
  - *Everyone on the team*
  - *Owners & managers* (audience stats, hidden from Finance)
  - *Owners & finance* (contract details, hidden from Managers)
- **Also use it as**: links an answer to the creator's Name / Email / Discord / Country /
  Vertical / Followers, so it shows in the creators list and filters.
- Reorder with the up/down arrows, duplicate or delete a question, then **Save form**.
- **Preview** opens the form exactly as creators see it. Nothing is saved in preview.
- In **Admin → Terms & Conditions**, create a reusable template. In each form editor,
  choose it under **Terms & Conditions** to show it on the final step. Forms without a
  template use their existing text or the portal terms page. Template edits apply to
  future submissions. Owners and Finance can see the exact accepted text on the creator profile.

**Which form does a creator get?**
| Link | Form |
|---|---|
| Main link `https://your-domain/onboard.php` | The **default** form (Forms → *Make default*) |
| Form link `https://your-domain/onboard.php?f=form-name` | That form. Copy it from the Forms page |
| Personal invite `https://your-domain/onboard.php?t=…` | The form you pick when creating the invite |

- **Switch off** a form to close its link. The default form always stays on.
- A form can be deleted only if no creator has used it (otherwise switch it off).
- Editing a form never changes answers creators already gave: each answer keeps the
  question text it was asked with.

## Contracts (Admin → Contracts, Owners & Finance)

Write a contract, send a link, the creator signs on their phone or computer.

1. **New contract**: pick the creator (or type the name/email of someone else), then load a
   **template** or write the text yourself.
2. Click **Insert a detail** to add placeholders such as `{{legal_name}}`, `{{email}}` or
   `{{date}}`. They fill in automatically from the creator's onboarding answers. The preview
   on the right shows exactly what the signer will see (yellow = no value yet).
3. **Save draft** to finish later, or **Create signing link**. The text is then locked.
4. Send the link. Use **Copy**, **Copy message** (a ready-made Discord message) or **Email it**.
5. The creator opens the link, reads the contract, and signs by **drawing** (finger, mouse
   or pen) or **typing** their name. Then they tick "I agree" and press **Sign contract**.
6. You see it as **Signed** with the signature, a timeline (created / opened / signed), the
   signer's IP and a document fingerprint. **Signed copy / PDF** opens a clean white page to
   print or save as PDF. The creator can download the same copy.

- Contract statuses: Draft → Sent → Opened → Signed, or **Cancelled** (the link stops working).
- The creator's contract status on their profile updates on its own (Sent / Signed).
- **Templates** tab: save reusable contract texts. A starter template is included with
  `[bracketed]` parts. **Recast must replace those with its own legal wording.**
- Formatting in contract text: `# Heading`, `## Sub-heading`, `- bullet`, `**bold**`,
  and a blank line for a new paragraph.
- Managers can't see contracts. Owners and Finance can.
- You get an email / Discord webhook notification when a contract is signed (if set in `config.php`).

**Good to know:** this records an electronic signature with a clear audit trail (time, IP,
device, document fingerprint). For high-value or regulated deals, Recast may still prefer
DocuSign. Both can be used side by side, since a creator's contract status can also be set
by hand.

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


## Creator analytics, Discord and invoicing

- **Forms → Edit questions → Collect social profiles and deal preferences** enables
  repeatable platform handles, contact and niche questions, deal preferences, and conditional
  gambling questions. The default form is enabled on upgrade. Existing submissions and other
  forms keep their original answers and configuration.
- **Settings → Apify integration** stores the API key in private server storage. Paste the key,
  save, and use **Test saved key**. Enable public follower-count sync to permit paid Actor runs.
  Override an Actor only if it accepts the same input and returns a compatible profile record.
  The production GitHub Actions workflow calls the restricted Hostinger worker every 15 minutes.
  For other installations, schedule `php /path/to/public_html/includes/sync-social.php` every 15 minutes.
  The worker polls in-progress runs, processes up to five profiles per run, and refreshes
  successful follower counts weekly. Instagram and X are the initial supported platforms.
- **Creators → Shortlist filters** filters on collected creator details, public followers, and
  manually recorded audience evidence. Update 30- and 90-day account views, audience data,
  and 30-day average concurrent viewers from a creator export or supplied evidence.
- **Settings → Discord onboarding** controls the creator return link and provides a link to
  paste into a Discord welcome channel or Server Guide. Discord-side setup requires server access.
- **Deals & invoicing** is available to Owners and Finance. Keep deal dates, invoice due dates,
  invoice status, and approved external agreement links here. External signing links are tracked
  manually. The built-in Recast signing flow is available under **Contracts**.
