# Putting the admin on its own subdomain

The admin lives in the `admin/` folder of the Resources repository and runs on its own subdomain,
**`https://resources.tzivoshashem.com`**. The Resources site itself stays where it is, on its current PHP.
Nothing here is live yet.

**Where it sits on the server:** wherever the Resources repository is checked out (today the site is
served from `mashpia.com/public/resources/site/`), the admin is the `admin/` folder inside it.
The subdomain's **document root is that `admin/public` folder** (for example
`.../public/resources/site/admin/public`, or `resources/admin/public` if it is checked out on its own).
`admin/.htaccess` blocks the admin folder from being opened through mashpia.com, so its settings,
database and uploads can't be downloaded; `admin/public/.htaccess` opens only the public folder again,
and only for the subdomain (it refuses any visit whose document root isn't `admin/public`).

## 1. Server

- **PHP 8.3 or newer** (Laravel 13). The lockfile is resolved for PHP 8.3, so 8.3 is enough; PHP 8.4 is not required. Mashpia's main server (PHP 7.2 / 8.1) is not enough.
- PHP extensions: `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`,
  `pcre`, `pdo`, `pdo_sqlite`, `session`, `tokenizer`, `xml`, `zip` (Composer, and the language sheets).
- [Composer](https://getcomposer.org) 2.
- HTTPS certificate for the subdomain (Cloudflare is fine).
- The web server's **document root must be the `admin/public/` folder**, not the admin folder.
  Apache: `public/.htaccess` is included (needs `mod_rewrite`, and `AllowOverride All` so the
  `.htaccess` files work). Nginx: send everything to `public/index.php`, and never serve `admin/` itself.

## 2. Install

```bash
# in the admin/ folder of the Resources checkout on the server:
composer install --no-dev --optimize-autoloader
cp .env.example .env        # then fill it in (section 3)
php artisan key:generate     # only on a fresh install; keep the old APP_KEY if moving the PC copy
```

Data is **not** in git (the database, uploads and `.env` are private). Copy `database/database.sqlite`
and `storage/app/public/` (the uploads; still private, see below) from the PC to the same places on the server (pages, people, uploads).
Or start fresh with `touch database/database.sqlite`, `php artisan migrate --force` and the import
commands (`resources:import-pages`, `resources:import-files`).
**Don't run `php artisan db:seed` on the server**: it makes test accounts with the password "password".

```bash
php artisan migrate --force          # safe to run every update
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Permissions: the web server user must be able to write `storage/`, `bootstrap/cache/` and
`database/` (the folder, for SQLite's journal file) and `database/database.sqlite`.
Run the `php artisan` commands as that same user (or fix ownership afterwards), so the web server
can still write the files they create.

**Do not run `php artisan storage:link` and do not create `public/storage`.** Uploaded files are
private and are only served through `/files/{id}/{name}`, which checks sign-in and visibility dates.

No cron job and no queue worker are needed.

## 3. `.env` on the server

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://resources.tzivoshashem.com
APP_FORCE_HTTPS=true
# Who forwards visits to this server (Cloudflare etc.). "*" only if the server can't be reached directly.
TRUSTED_PROXIES=*

SESSION_SECURE_COOKIE=true
SESSION_DOMAIN=null           # admin's own cookie stays on the admin subdomain

ADMIN_OWNER_EMAILS=you@your-email   # real Owner emails only (not admin@example.com). Always HQ admin; no other admin can lower or remove them

# Long random secret for the live Resources site to read /api/pages (e.g. `openssl rand -hex 32`).
# Never share it or put it in the code.
RESOURCES_API_TOKEN=

MASHPIA_AUTH_MODE=real
MASHPIA_AUTH_METHOD=handoff
MASHPIA_HANDOFF_URL=https://tzivoshashem.com/resources/adminHandoff.php
MASHPIA_SHARED_SECRET=        # same long random secret Mashpia's adminHandoff.php uses (openssl rand -hex 32)
```

After changing `.env`, run `php artisan config:cache` again.

## 4. Mashpia sign-in

The Resources site checks sign-in by calling `/resources/checkAuth.php` from the browser, with
Mashpia's login cookie (`PHPSESSID`). It answers `{"success":false}` when not signed in, or
`{"success":true,"name":...,"role":...,"initials":...}` when signed in.

That can't be used as-is from a subdomain: Mashpia's cookie is set only for the exact site people
signed in on (no `domain=`), so the browser never sends it to `resources.tzivoshashem.com`; checkAuth.php doesn't check
passwords; and it doesn't return the person's email, which the admin needs to know who it is.

### Recommended: `handoff` (one small new file on Mashpia, nothing else changes)

1. The admin's login page shows **Sign in with Mashpia**, which goes to `MASHPIA_HANDOFF_URL`.
2. That Mashpia page (new, next to checkAuth.php, works on PHP 7.2) uses the same session check as
   checkAuth.php. If the person isn't signed in, it sends them to Mashpia's login. If they are, it
   sends them back to the admin with a short signed note:

```php
<?php
// adminHandoff.php: next to checkAuth.php. Sends a signed-in Mashpia user to the Resources admin.
// 1) Do exactly what checkAuth.php does to find the signed-in user, and set:
//    $email, $name, $role   (leave $email empty if nobody is signed in)
$secret = 'SAME-SECRET-AS-THE-ADMIN';          // keep it out of git (config file / env var)
$admin  = 'https://resources.tzivoshashem.com/login/mashpia/return';  // fixed address only
if (empty($email)) { header('Location: /'); exit; }          // not signed in: Mashpia login
$p = rtrim(strtr(base64_encode(json_encode(array(
    'email' => $email, 'name' => $name, 'role' => $role,
    'exp' => time() + 120, 'nonce' => bin2hex(random_bytes(16)),
))), '+/', '-_'), '=');
header('Location: ' . $admin . '?p=' . $p . '&s=' . hash_hmac('sha256', $p, $secret));
exit;
```

3. The admin checks the signature, that the note is under 2 minutes old and used only once, then signs
   the person in by email. Their admin level is taken from their Mashpia role (see the Mashpia roles
   screen). Nobody becomes HQ admin automatically; an existing HQ admin can grant that level, or the
   person can request it if their Mashpia role allows. A level an HQ admin sets by hand is not overwritten
   at the next Mashpia login.

### Alternative: `session`

People sign in on tzivoshashem.com and Mashpia sets its login cookie for the whole domain
(`session.cookie_domain = .tzivoshashem.com`, which signs everyone out once) and adds `"email"` to checkAuth.php's answer. Then set
`MASHPIA_AUTH_METHOD=session` and `MASHPIA_CHECK_URL=https://tzivoshashem.com/resources/checkAuth.php`;
the admin asks checkAuth.php, server to server, with the person's cookie.
Only works if the admin is on a subdomain of the same domain people sign in on.

### Email and password

People can also sign in with an email and a password (the Owner, or anyone an HQ admin created an account for), even if they have no Mashpia login. The login page still shows this form when **Sign in with Mashpia** is on.

Create the first Owner (this does not set a password):

    php artisan resources:make-owner --email=you@example.com --first=Sholom --last=Chaskind --org="TH HQ" --org-role=Programmer

Then set the password. It is typed hidden, and does not appear on the screen:

    php artisan resources:set-password you@example.com

An Owner always stays HQ admin. No other admin can lower or delete them. Only an Owner can grant or remove the Owner flag.

## 5. Check

- `https://resources.tzivoshashem.com/login` shows **Sign in with Mashpia** (or "not set up yet" if a setting is missing;
  `/admin/login-settings` lists what's missing).
- `https://resources.tzivoshashem.com/storage/anything` gives 404.
- `https://resources.tzivoshashem.com/api/pages/home` gives 401 without sign-in.
- `https://tzivoshashem.com/resources/site/admin/.env` (and any other path into `admin/`) gives 403,
  including `https://tzivoshashem.com/resources/site/admin/public/login`.

## 6. The public Resources site

The site people already use (the built files in `dist/`, served at `mashpia.com/public/resources/site/dist`)
does not change its address or its look. It still has every page it was built with. Those built-in pages
stay on the site as a spare copy. If the steps below are not done yet, or the admin is down, people keep
seeing that spare copy. Nothing on the live site breaks.

When the steps below are done, the site reads pages from the admin instead. A word you change in the admin
shows on the site. A file link is shown only when that person's level may open it, and only inside the
dates you set. The search box also finds file names they may open. Each time they open a page or a file,
the admin writes down their email, their level, what they opened, and when. It does not write their name,
their computer, or where they are.

Do these things on the Mashpia server, in the same folder as `checkAuth.php`
(the public site calls `/resources/siteApi.php`):

1. Copy `admin/deploy/siteApi.php` to that folder.
2. Copy `admin/deploy/siteApi.config.example.php` to `siteApi.config.php` in that same folder.
   Put the real values in `siteApi.config.php` only. Do not commit that file and do not put it in `dist/`.
   - `token` is a long random string (`openssl rand -hex 32`). The same string goes in the admin `.env`
     as `RESOURCES_API_TOKEN`.
   - `admin` is `https://resources.tzivoshashem.com`.
3. Open `siteApi.php` and replace the sign-in block with the same lines `checkAuth.php` uses to find
   who is signed in. Set `$email`, `$name`, and `$role` (`$role` is the Mashpia words, such as `Teacher`
   or `Base Commander`). Leave `$email` empty when nobody is signed in.
4. On the admin, run `php artisan migrate --force`. That adds the language tables and any earlier tables that are not there yet.
5. Copy the new public site build into `site/dist/` (the folder served at `/resources/site/dist/`). The language button is part of that build. It asks this `siteApi.php` for the languages, so the copied `siteApi.php` has to be this version.
6. The admin must already have the pages and the files (`resources:import-pages` and `resources:import-files`,
   or the copy of the database and `storage/app/public/` from the computer where they were imported).

The secret stays on the two servers. The browser never sees it. The site asks `siteApi.php`. That file
checks the Mashpia sign-in, then asks the admin and sends the email and the Mashpia role. The admin uses
the level saved for that email when the person already has an admin account. Otherwise it uses the Mashpia
role list (Teachers, Base commanders, and so on).

HQ admin opens **Stats** for the most opened pages, the most opened files, each person, a date range,
and a CSV download. Other levels cannot open that screen.

## 7. Rally checklist and the sichos

Everyone can read the rallies on the public site, including a signed-out visitor. A signed-in person of any role can also check a rally off as learnt. The PDFs are on the admin, not on Google Drive.
Do these after the steps in section 6:

1. Copy `admin/deploy/siteApi.php` over the live copy again. It now lets anyone read the rally list, a
   sicha PDF, and an English article, even when nobody is signed in. Saving a learnt check still needs
   a signed-in email. Put the sign-in lines from `checkAuth.php` back into the new file
   (`$email`, `$name`, `$role`). If that block is left empty, pages and files still ask people to sign in,
   but the rallies can still be read.
2. On the admin, run `php artisan migrate --force`. That adds the rally tables and fills them from
   `database/data/rallies.json`. Each sicha becomes its own rally, in Hebrew-date order. Existing
   teacher check-offs on a grouped week are copied onto every sicha from that week. The same migrate
   also puts a Rallies card on Campaign and on Hiskashrus when those pages are already in the
   database. It does not choose a Rally of the Week. After migrate, rebuild the public site
   (`npm run build`) and copy the new `dist/` folder, including `assets/build/pdfjs/` and `pdfjs/`.
3. The admin deploy must include the folder `admin/rally-files/` (the sicha PDFs) and
   `database/data/rally-articles/` (the English articles, and `rally-articles.json`).
   Copy both folders again when articles are added. The PDFs in `rally-files/` are not in `public/`.
   The site's viewer asks for them. A plain link cannot download them.
   **English** opens a PDF of the article from `public/rally-english/`, at
   `/resources/site/public/rally-english/`, next to `public/sichos/`. Update the checkout before
   copying a new `dist/`, so those PDFs are on the server. After adding or correcting an article, run
   `node scripts/buildRallyEnglishPdfs.mjs` in the top folder and commit the PDFs.
4. Copy the new public site build into `site/dist/`. Copy the whole `dist/` folder, including
   `assets/build/` and the PDF decoder files in `assets/build/pdfjs/` and `pdfjs/`.
   Rally sicha PDFs are scanned JBIG2 images. The viewer draws a blank white page if
   `jbig2.wasm` is missing. After the copy, open
   `https://tzivoshashem.com/resources/site/dist/assets/build/pdfjs/jbig2.wasm`
   (or `.../dist/pdfjs/jbig2.wasm`) and confirm it downloads instead of giving 404.
5. An HQ admin or a Rally manager (section 16) opens **Rallies**, picks one unused rally as the Rally of the Week, and can review each person's Learned / This week / Missed / Not scheduled yet progress. Everyone then sees that one rally on the homepage, including a signed-out visitor. Opening **Rallies** also flattens the old grouped weeks if `php artisan migrate --force` has not run yet, so that screen does not give a 500.

## 8. Empty Yoma Depagra cards, file previews, and Date / Campaign sharing

On the admin, run `php artisan migrate --force`. That drops the empty "Awaiting issue" placeholder cards (including the blank boxes on 10 Shevat) and puts Date Yoma Depagra and Campaign Yoma Depagra on the same file cards. Files are not copied: both sides point at the same picture, PDF, or upload. Then rebuild the public site (`npm run build`) and copy the new `dist/` folder.

## 9. Existing file-card previews, and Date / Campaign boxes such as Hachana

PR 61 added previews only for newly saved cards, and shared files only on the top Date / Campaign Yoma Depagra pages. Cards already stored as `boxfile` (for example Date → 10 Shevat → Hachana) still had no picture, and a box added under Date did not show under Campaign.

On the admin, run `php artisan migrate --force`. That puts a preview on every stored box file card. Then rebuild the public site (`npm run build`) and copy the new `dist/` folder. Copy `admin/deploy/siteApi.php` only if that file on the live site is older than this repo.

After that, Date and Campaign pages for the same Yoma Depagra date show the same files and the same boxes (Hachana and any nested box). The box page is stored once; both sides open that same page. Files are not copied.

## 10. After the December 23 audit

Do all of these, in this order. They can be repeated safely.

1. Update the checkout, including the `.htaccess` in the top folder. The old one only found the sicha PDFs when `/resources/site/` was directly under the web server's document root. Under `public/resources/site/` the addresses `/resources/site/sichos/...` and `/resources/site/dist/sichos/...` gave 404.
2. In `admin/`, run `php artisan migrate --force`. It takes repeated files off the Date and Campaign pages and puts a file-type tile on cards that have no picture to draw (Word, audio). No file is copied or deleted.
3. Compare the live `siteApi.php` with `admin/deploy/siteApi.php` and copy the changes, keeping the sign-in block and the config on the server. Without this, PDF pictures on cards still show, but each one counts as an opened file in **Stats**.
4. Run `npm ci && npm run build`, and copy the whole new `dist/` folder. **The build empties `dist/` first.** The Hachayol and Yoma Depagra PDFs (`pdfs/...`, `yomadepagra/...`) are not in git. If they are inside `dist/` on the server, move them to `public/` before building there (each build copies `public/` into `dist/`), or build somewhere else and copy the new files over without deleting the old ones.
5. In `admin/`, run `php artisan sichos:check`. It lists every sicha PDF the site links to that is not in `public/sichos/`. If the PDFs are somewhere else, give that folder: `php artisan sichos:check /path/to/public/sichos`. The PDFs in `admin/database/data/sichosServerOnly.json` are linked but are not in git, so they must already be on the server. Do not delete `public/sichos/` when updating.

## 11. Promotions ladder with 14 ranks

In `admin/`, run `php artisan migrate --force`. It takes the five rows above the children's ladder off the stored Promotions page and adds 5★ General. Other edits to that page stay. Then rebuild the public site and copy the new `dist/` folder as in section 10, step 4.

## 12. Hiskashrus categories

On the admin, run `php artisan migrate --force`. If the Hiskashrus page is stored there, that copy is what the site shows, so without this step the new categories do not appear. It moves the cards already on the page into Sicha - Parsha and adds Sicha - Yom Tov. No card is removed, and the Yom Tov page is not changed. The Yom Tov cards open the pages in section 14, so follow the order there.

## 13. Search on Der Rebbe Ret Tzu Kinder

Nothing to run on the admin. Update the checkout, including the `.htaccess` in the top folder (it now sends JSON compressed). Rebuild the public site and copy the new `dist/` folder as in section 10, step 4. The search text is one file in it, `assets/build/drrtkSearchIndex-….json`, so copy all of `assets/build/`.

The search finds the text of the PDFs as they were when `src/data/drrtkSearchIndex.json` was made. After adding or replacing a `DRRTK` or `TRSTC` PDF in `public/sichos/`, run `pip install -r scripts/requirements-drrtk-search.txt` once, then `npm run build:drrtk-search`, commit the new JSON file, and rebuild.

## 14. Yom Tov series on Hiskashrus

Fly With Me, Living with the Yom Tov, Sender's Adventures, and Esty's Entries have their own pages under Hiskashrus, with their own copy of each issue. The Yom Tov page is not changed. **Copy the new `dist/` first:** the old one does not know these pages, so a card would open "Page not found".

1. Rebuild the public site and copy the new `dist/` folder as in section 10, step 4. Until step 2, the cards keep opening the tabs of the Yom Tov page.
2. In `admin/`, run `php artisan migrate --force`. It points the four cards at the new pages and copies the stored Yom Tov issues, with the changes staff made to them and any file that was hidden or limited to some levels. A card staff renamed keeps its name, and one staff removed stays off. It can be repeated safely.

After that, a change to the text or the file settings of an issue counts only for the page it was made on, so make it on both when both should have it. An uploaded file that is limited on either page does not open from the other. Files uploaded to a Yom Tov issue also show on its Hiskashrus copy. Pictures and PDFs are not stored twice.

## 15. The Parshafier 1 and 2 on Hiskashrus

The Parshafier 1 (38 issues) and The Parshafier 2 (40 issues) are the first two cards under Sicha - Parsha. Their pages and pictures are in git. **Their 78 Print PDFs are not (391 MB):** they go into the server's `hisk/` folder, next to the Hiskashrus PDFs that are already there. Do these in this order. They can be repeated safely.

1. Update the checkout, run `npm ci && npm run build`, and copy the new `dist/` folder as in section 10, step 4. Copy the new files over the old ones without deleting: if `hisk/` is inside `dist/` on the server, it must stay.
2. Put the PDFs in `hisk/`. In the top folder of the checkout, with Node 18 or newer, give the script the folder that already has the other Hiskashrus PDFs (such as `06 578 Shoftim.pdf`):

   ```
   node scripts/download-parshafier-pdfs.mjs /path/to/site/hisk
   node scripts/download-parshafier-pdfs.mjs /path/to/site/hisk --check
   ```

   It downloads each PDF from the Dropbox link in the team's spreadsheet and saves it under the exact name the site links to (`scripts/parshafier-pdfs.json` has the list). It skips the ones already there, never touches any other file, and lists a file that has another size instead of replacing it. `--check` downloads nothing; it should end with `78 already there` and `0 to look at`. If the server cannot run Node, run the script on another computer with an empty folder and upload the 78 files into `hisk/` without renaming them.
3. In `admin/`, run `php artisan migrate --force`. It adds the two cards at the start of Sicha - Parsha on the stored Hiskashrus page, and adds the two series pages and the 78 issues. Everything staff changed on Hiskashrus stays as it is. **Do this after step 1:** the old `dist/` does not know these pages, so a card would open "Page not found".
4. Open Campaign › Hiskashrus › The Parshafier 1, open an issue, and click **Print PDF**.

## 16. Rally manager level

A new admin level, **Rally manager** (saved as `rally_manager`), for people who only handle rallies. They sign in, land on **Rallies**, and can use that screen, **Teacher progress**, each teacher's page, and **Sign out**. Every other admin address answers 403, and nothing else is in their menu.

1. Update the checkout. **No migration is needed for this:** `users.role` is plain text, so it already accepts the new level, and nobody's level changes. Running `php artisan migrate --force` as on every update is safe.
2. In `admin/`, run `php artisan config:cache`, `php artisan route:cache` and `php artisan view:cache`. Don't skip `route:cache`: with the old saved routes a Rally manager cannot open Rallies.
3. An HQ admin opens **User roles** and picks **Rally manager** when creating an account, or in **Change role** for someone already listed. For someone who only uses the Resources site, change the level on **Resources logins**.

It is only ever set by hand: no Mashpia role can be mapped to it, and a Mashpia sign-in does not change it. They have no account page, so an HQ admin sets or changes their password on User roles (**Edit**). The public Resources site is not rebuilt, and it does not use this level: there, the person keeps the level of their Mashpia role.

To take the update back out, first give every Rally manager another level. The older code does not know this one and turns them away at sign-in.

## 17. File type and who can see it, for files in a page's box

When staff add a file inside a box (Site pages › open the box › **Inside this box**), the form now has the same **File type** and **Who can see it** as Upload files. Each file already in the box shows both, and **Edit** changes them there. The change counts on the Resources site right away.

1. Update the checkout. **No migration is needed for this:** nothing stored changes, so files added before this update stay "Feature" and open to everyone until someone edits them.
2. In `admin/`, run `php artisan route:cache` and `php artisan view:cache`. Don't skip `route:cache`: with the old saved routes the box screen does not open once a box has a file in it.

A new file in a box now starts with only HQ admin checked, the same as on Upload files. Before, every level could see it. The public Resources site is not rebuilt.

## 18. Schedule Rally of the Week

Section 19 replaces the dates described here with weeks. When both updates go live together, follow section 19 only: its `migrate` also does this one.

On **Rallies**, each unused rally now has **Schedule Rally of the Week** next to **Pick as Rally of the Week**. An HQ admin or a Rally manager picks a date for it, and can do this for as many weeks ahead as they like. **Scheduled rallies** lists what is coming, with **Change date** and **Remove**.

1. Update the checkout.
2. In `admin/`, run `php artisan migrate --force`. It adds one empty column, `goes_live_on`, to the `rallies` table. The Rally of the Week does not change.
3. In `admin/`, run `php artisan route:cache` and `php artisan view:cache`. Don't skip `route:cache`: with the old saved routes the Rallies screen does not open.

The public Resources site is not rebuilt, and `siteApi.php` is not copied again. **No cron job is needed:** the first person to open the site's homepage, a rallies page, or the admin's Rallies screens on that date makes the switch.

- A rally takes over when its date starts (12:00 AM), New York time (`ADMIN_TIMEZONE`, which is `America/New_York` unless `.env` changes it). A page that was already open shows the new rally after it is opened again.
- **Pick as Rally of the Week** still works right away. That rally stays until the next scheduled date.
- There is one rally per date, starting from tomorrow.

To take the update back out, put the older code back and run the two cache commands. The column can stay. The older code does not switch rallies by itself, so pick each one by hand.

## 19. Rallies by week

On **Rallies**, **Schedule Rally of the Week** now asks for a week instead of a date. Weeks run Sunday to Shabbos, New York time, and have the same Parsha names as the Resources site. This replaces the dates in section 18. An HQ admin or a Rally manager can pick a past week, this week, or an upcoming week.

1. Update the checkout. The admin deploy must include the new file `admin/database/data/parshaWeeks.json`.
2. In `admin/`, run `php artisan migrate --force`. It adds the column `week_of` to the `rallies` table, fills it from what is already saved, and drops `goes_live_on`. It can be repeated safely.
3. In `admin/`, run `php artisan route:cache` and `php artisan view:cache`. Don't skip `route:cache` if section 18 was not done yet: with the old saved routes the Rallies screen does not open.
4. Open **Rallies** and look over **Upcoming weeks** and **Past weeks**. There is one rally per week, so:
   - A rally scheduled for a date in the middle of a week now has that whole week, and starts on its Sunday.
   - If two rallies were scheduled in the same week, the first one keeps it. The other is back under **Available rallies**.
   - If two rallies were picked in the same week, the last one keeps it. The other says **No week set** and still counts in Teacher progress. Use **Change week** to give it one, or **Remove**.

The public Resources site is not rebuilt, and `siteApi.php` is not copied again. **No cron job is needed:** the first person to open the site's homepage, a rallies page, or the admin's Rallies screens in the new week makes the switch.

- **This week:** the rally becomes the Rally of the Week right away. **Pick as Rally of the Week** does the same. If this week already has a rally, it asks first, and that rally goes back to **Available rallies**.
- **Upcoming week:** the rally takes over on Sunday at 12:00 AM New York time. Until then it is never counted as Missed, and a signed-out visitor to the public site is not told that it is scheduled (section 23 is about signed-in people).
- **Past week:** the rally counts as Learned or Missed in Teacher progress. The Rally of the Week does not change.
- If a new week has no rally, the last Rally of the Week stays up until another one takes over.

The week names come from the site's own Parsha calendar, which goes from Eikev 5786 (July 2026) to September 2028. After changing `src/data/static/DATETBL.json`, run `node scripts/buildParshaWeeks.mjs` in the top folder and commit `parshaWeeks.json`. A later week without a name still works and shows only its dates.

To take the update back out, first run `php artisan migrate:rollback --step=1` with this code still in place. It turns upcoming weeks back into dates. Put the older code back right after that, because a visit with this code in between makes the change again. Then run the two cache commands. The rallies already used stay used, but the older screen has no week number for the ones added since.

## 20. Missing Hebrew Parsha names

**Do this before Sunday, January 3, 2027.** From that day the homepage would say "Parshas Va'eira" with the Hebrew of Nitzavim–Vayeilech over it. The site's calendar had no Hebrew name for Va'eira, Beha'aloscha, Mattos–Masei, Va'eschanan, Re'eh and Haazinu. Full Year and the month pages had no name on the same Shabbosos.

1. Update the checkout, run `npm ci && npm run build`, and copy the new `dist/` folder as in section 10, step 4. This fixes the homepage.
2. In `admin/`, run `php artisan migrate --force`. It adds the names to the stored Full Year and month pages, which are the copies the site shows, and makes the days of those weeks open their Parsha like every other week. Everything else on those pages stays as it is. It can be repeated safely.

`admin/database/data/parshaWeeks.json` already had these names and did not change, so the weeks on **Rallies** stay the same. `siteApi.php` is not copied again. The two steps can be done in either order.

To check it before January 3, open Date › Full Year: Shabbos, January 9 says וָאֵרָא. To see the homepage as it will be, set a computer's date to January 3, 2027 and open the site.

The Parsha calendar ends in September 2028. After that the homepage says "This week" with no Hebrew name until `src/data/static/DATETBL.json` is extended.

## 21. Daily Chitas shows today, and the days before it

Daily Chitas used to show the newest post in Mashpia's news feed. Each day's Chitas goes up the evening before, and Friday and Shabbos go up together on Thursday evening, so from then on the page showed Shabbos. The date under the title was the date it was posted. The page now goes by the day in the title and shows today's, New York time. **Previous day**, **Today**, **Next day** and **Choose a day** open the others.

1. Update the checkout, run `npm ci && npm run build`, and copy the new `dist/` folder as in section 10, step 4. This is the whole fix.
2. The admin has the page's new words for the language sheets, such as "Previous day". They come with the updated checkout. **No migration is needed,** and no cache command. People who uploaded a language sheet are told that English on the site changed; until those words are filled in, they show in English.

`siteApi.php` is not copied again. Nothing is stored: the page reads `/mobile/news/ajax/getPosts.php`, the same address as before, which already keeps the daily Chitas back to September 9, 2019. A day nobody posted for says so.

**For whoever writes the posts:** keep the weekday in the title, as in "Chitas for Sunday, Yud-Zayin Teves". That is how the page knows which day it is for. If today's is not up yet, the page says that instead of showing another day's.

To check it, open Daily Chitas on a Thursday night or a Friday: it shows that day, not Shabbos, and **Next day** goes on to Shabbos.

## 22. Scheduled button for rallies

A teacher's page (Rallies › **Teacher progress** › the teacher's name) has buttons that filter the rallies: Learned, Missed, This week, Not scheduled yet, All. There is now a **Scheduled** button too. It shows the rallies that have an upcoming week, the nearest week first, with the Parsha and dates. An HQ admin and a Rally manager both have it.

1. Update the checkout. **No migration is needed.**
2. In `admin/`, run `php artisan view:cache`.

The public Resources site is not rebuilt, and `siteApi.php` is not copied again.

- Rallies with an upcoming week used to be under **Not scheduled yet**. They moved to **Scheduled**, so that number goes down, on the teacher's page and in Teacher progress.
- When a rally's week starts, it moves to **This week**. A rally the teacher already learned is under **Learned**, also when its week is still ahead.

To check it, give a rally an upcoming week on **Rallies**, then open a teacher and press **Scheduled**.

## 23. Scheduled button on the Resources site

On the Resources site's **Rallies** page, signed-in people have a **Scheduled** button before **Not scheduled yet**. It shows every rally that has a week: this week's first, then upcoming weeks from the nearest, then past weeks from the most recent. Each card shows its Parsha and dates, and an upcoming one is tagged **Upcoming**. The cards show this under the other buttons too.

1. Update the checkout. **No migration is needed,** and no cache command. The admin now sends the week of each rally.
2. In the top folder, run `npm ci && npm run build`, and copy the new `dist/` folder as in section 10, step 4.

`siteApi.php` did not change and is not copied again. The two steps can be done in either order: until both are done, the site works as before, or **Scheduled** shows only the rallies already used, without their weeks.

- **What people can now see:** any signed-in person, of any role, sees which rallies are planned for upcoming weeks. The filter buttons are only for signed-in people, so a signed-out visitor still gets no weeks.
- An upcoming rally is no longer under **Not scheduled yet**. It is not under **Missed** and not in "scheduled weeks learned" until its week starts.
- Under **Scheduled**, **Sort by Date** goes by week. **By Year** and **By Yom Tov** group the same rallies, in week order inside each group.
- A rally used before rallies had weeks, which says **No week set** in the admin, comes last and shows no week.

To check it, sign in to the site, open Rallies, and press **Scheduled**.

## 24. Full screen button on rally videos

The full screen button of the JEM player did nothing on the Resources site. A browser lets a player from another site go full screen only if our page allows it, and our page did not. Now it does, for the **Video** and **Audio** players on **Rallies** and **Rally of the Week**, and for a player from another site that is put into a page's code or a Daily Chitas post.

1. Update the checkout. **No migration is needed,** and no cache command.
2. In the top folder, run `npm ci && npm run build`, and copy the new `dist/` folder as in section 10, step 4. This is the whole fix.

`siteApi.php` and the `.htaccess` files did not change. None of them blocks full screen. If a `Permissions-Policy` header is ever added on the server or in Cloudflare, it must not contain `fullscreen=()` or `fullscreen=(self)`, or the button stops working again.

- JEM's player is also built to go full screen by itself when a phone is turned sideways, and to leave full screen when it is turned back. The browser used to refuse that too, so this may start to happen.
- The previews in the admin do not run players from other sites, on purpose, so a player there stays blank. Check it on the site.

To check it, open **Rally of the Week** on a phone, press **Video**, tap the picture, and tap the full screen button at the bottom right of the player. If the button is below the edge of the player, swipe up inside the player first (section 25 fixes that). Reload the page once if it was already open before the update.

## 25. Taller JEM player

JEM's page has its own header above the video, so on **Rally of the Week**, and on **Rallies** with a phone held sideways or on a computer, the control bar with the full screen button was below the edge of the player. The player is now tall enough to show the whole video and its controls.

1. Update the checkout. **No migration is needed,** and no cache command.
2. In the top folder, run `npm ci && npm run build`, and copy the new `dist/` folder as in section 10, step 4. If section 24 was not done yet, this does both.

- On a phone held sideways the player is taller than the screen, so scroll the page a little to reach the controls.
- On a computer the player is narrower than before, so that all of it fits in the window.
- The **Audio** player keeps its size.
- The height goes by how JEM's page looks today. If JEM changes its header, change the two numbers in `jemFrameRoom` in `src/lib/embeds.ts`.

To check it, open **Rally of the Week** on a phone, press **Video**, and tap the picture: the full screen button shows without swiping inside the player.
