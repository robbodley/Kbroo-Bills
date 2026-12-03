# Kbroo Bills: handoff summary

Last updated: 3 December 2026. Plugin version: **1.1.1**.

This is everything needed to pick up the plugin from a new account or a new
Claude session. Install and usage instructions for the owner are in `README.md`.

## Where the code is

- **Repository:** `robbodley/Kbroo-Bills` on GitHub
- **Branch:** `claude/focused-cannon-7an5gx`. All work is pushed here. No pull request
  has been opened and nothing has been merged to the default branch yet.
- **To get going on a new account:** clone the repo, check out that branch, and give
  the new Claude session access to the repository.

```bash
git clone https://github.com/robbodley/Kbroo-Bills.git
```

```bash
git checkout claude/focused-cannon-7an5gx
```

## What it does

A small WordPress plugin that replaced the owner's "Kbroo Year Bills Tracking"
spreadsheet. The business is a small internet business with a handful of clients
(the owner is one of them), all paying through Stripe.

The plugin's job is to make the yearly figures balance. The spreadsheet struggled with:

- clients paying monthly **and** one client paying yearly
- bills that are monthly **and** some that are yearly
- Stripe paying into the bank a few days after the charge, **less a fee**

What the plugin does:

1. **Stores** clients (money in), bills (money out) and one-off entries (anything else).
2. **Works out yearly totals:**
   - income charged, Stripe fees, and income after fees
   - monthly bills × 12 plus yearly bills
   - profit or loss
   - how much to put aside each month to cover yearly bills (yearly bills ÷ 12)
3. **Forecasts the bank balance day by day** from a start date and start balance
   (12 months by default). Each client charge turns into a Stripe payout N days later,
   minus the fee.
4. **Shows a dashboard:**
   - four summary cards and a plain-English "What this means" box
   - a month-by-month table: start, Stripe in, fees, bills out, one-offs, change, end,
     lowest
   - the next 30 days, and a full statement you can expand
   - minus figures in red throughout
5. **Front-end page:**
   - the `[kbroo_bills]` shortcode shows the dashboard (view only), with a "Logged in
     as … / Log out" bar at the top
   - logged-out visitors get a login form instead
6. **View-only access:**
   - a **Kbroo Bills Viewer** role can view the front-end page but can't edit anything
     or reach the admin screens, and doesn't see the admin bar
   - `[kbroo_bills_login]` is a standalone login box with an optional `redirect` setting

### Admin screens (menu: Kbroo Bills)

| Screen | Purpose |
| --- | --- |
| Dashboard | Same dashboard as the shortcode. On an empty install it offers a "Load my spreadsheet figures" button |
| Clients | Name, amount charged (before fees), monthly or yearly, day of month, month (if yearly), active, notes |
| Bills | Same fields as Clients |
| One-off entries | Date, description, in or out, amount |
| Settings | Start date and balance, months to forecast (1–36), currency symbol, Stripe % fee, Stripe fixed fee, payout delay in days |

## File structure

```
kbroo-bills/                          the plugin itself (zip this folder to install)
  kbroo-bills.php                     plugin header, constants, loads classes, hooks
  uninstall.php                       drops tables, options, the viewer role and its capability
  assets/kbroo-bills.css              all styling (admin and front end)
  includes/
    class-kbroo-bills-calculator.php  ALL the maths, pure PHP with no WordPress calls
    class-kbroo-bills-db.php          tables, settings, saving and loading, roles, example data import
    class-kbroo-bills-dashboard.php   dashboard HTML (shared by admin and shortcode), money()
    class-kbroo-bills-admin.php       admin menu, the 5 screens, form handlers (admin-post.php)
    class-kbroo-bills-shortcode.php   [kbroo_bills], [kbroo_bills_login], viewer role and capability, login handling
tests/calculator-test.php             standalone checks for the calculator (no WordPress needed)
README.md                             owner-facing install and usage guide
HANDOFF.md                            this file
.gitignore                            ignores built zips and the local preview HTML
```

### Data storage

| What | Where |
| --- | --- |
| Clients and bills | Table `{prefix}kbroo_items`, a single table with `kind` = `client` or `bill`. Columns: `name`, `amount`, `frequency`, `day_of_month`, `month`, `active`, `notes` |
| One-off entries | Table `{prefix}kbroo_oneoffs`. Columns: `entry_date`, `description`, `amount` (signed: + in, − out) |
| Settings | Option `kbroo_bills_settings` |
| Schema version | Option `kbroo_bills_db_version` (currently `'2'`). `maybe_upgrade()` re-runs `install()` on `plugins_loaded` when it changes. Bump `DB_VERSION` whenever the tables or roles change |
| Viewer access | Role `kbroo_bills_viewer`. Capability `view_kbroo_bills`, also given to administrators |

### Build, test, release

```bash
php tests/calculator-test.php
```

```bash
zip -r kbroo-bills-1.1.1.zip kbroo-bills
```

- **Version number:** bump it in **both** places in `kbroo-bills.php` (the
  `Version:` header and `KBROO_BILLS_VERSION`) for every release. Otherwise the
  owner can't tell which version is installed, and the CSS cache isn't refreshed.
- **Installing an update:** upload via Plugins → Add New → Upload Plugin, then
  **Replace current with uploaded**.

## Key decisions

1. **A plugin, not a page builder or spreadsheet embed.** Custom tables, admin
   screens and a shortcode, so the owner can use it from WordPress.
2. **The calculator is kept free of WordPress.** All maths is in
   `Kbroo_Bills_Calculator`, which takes plain arrays. That makes it testable with
   plain `php`. Keep it that way.
3. **Forecast from schedules, not a transaction ledger.** Regular items are
   generated from the client and bill lists. Anything irregular, including
   corrections to match the bank, is a one-off entry. To get back in line with the
   bank, set Settings → start date = today and start balance = the real balance.
4. **Clients and bills share one table** (`kind` column), because they have exactly
   the same fields.
5. **How the Stripe maths works:**
   - Fee = `round(amount × % ÷ 100 + fixed, 2)`, charged on every payment. The
     default is 1.5% + 20p (standard UK cards).
   - Payout = charge date + N **calendar** days (default 3).
   - Charges from the month before the start date are included, so a late-month
     payout still lands inside the window.
6. **Cautious same-day ordering.** On the same day, money out is applied before
   money in, so the "lowest balance" figure is never better than reality.
7. **Day 29–31 in short months** falls on the last day of the month.
8. **Inactive or £0 items** are skipped in every calculation.
9. **View-only users get a custom capability and role** rather than reusing
   Subscriber. Admins (`manage_options`) can always view. Only admins can edit.
10. **Login goes through WordPress's `wp_login_form()`.** A hidden
    `kb_login_form` field lets `wp_login_failed` send a failed login back to the
    page with `?kb_login=failed`, instead of WordPress's own login screen.
11. **Red and green beat the WordPress admin colours.** The CSS colour rules are
    deliberately more specific (`.kb-table td.kb-neg`) because admin table styles
    were overriding them. The colour variables live on `:root` so the Clients and
    One-off pages get them too.
12. **Example data import.** It loads the original spreadsheet figures, and only
    runs when there are no clients or bills yet. Its contents:
    - Clients: J Kilburn £30, Morgan £12, Arctic Smart £12, Mphigh Class £12,
      Julia Tolley £12 and Rob £45, all monthly. Paul & Helen £144 yearly on
      5 March.
    - Monthly bills: Anthropic £18 on the 2nd, 1Password £4.50 on the 4th, Adobe
      £20 on the 14th, account charges £10 on the 19th, 20i £18 on the 26th and
      20i £48 on the 29th.
    - Yearly bills: Kbroo domain £16 on 18 May, Elementor £110 on 14 Aug, Kbroo
      domain £16 on 20 Sep.
    - One-off: −£100 adjustment on 30 Oct.
    - Start balance: £50 on 1 Jan.

## Known bugs and limitations

### Not yet tested

1. **Never run on a real WordPress site by Claude.** The calculator has tests, and
   the dashboard HTML was rendered with stand-in WordPress functions and checked in
   a browser. The following have **never been run**: the admin forms (add, edit,
   delete), settings saving, table creation and upgrade, role creation, uninstall.
   The owner has confirmed on their live site that the dashboard, the shortcode
   page and login all work.

### Bugs and gaps

2. **The forecast window doesn't roll forward.** The default start date is
   1 January of the install year, for 12 months. Once that year ends:
   - the "next 30 days" list will be empty
   - the forecast stops at 31 December

   Until the owner updates the start date and balance in Settings. **This will hit
   in January 2027.** Likely fix: a "roll forward to today" button, or forecast
   from today automatically.
3. **The payout delay counts calendar days.** Stripe UK pays out on business days,
   so weekends and bank holidays aren't allowed for and some payouts will show a
   day or two early.
4. **Stripe fees are a flat rate.** International or premium cards and Stripe
   pricing changes aren't modelled. The real income will differ slightly from the
   forecast.
5. **Empty login fields leave the page.** Submitting the `[kbroo_bills]` login
   form with an empty username or password goes to `wp-login.php`, because
   WordPress doesn't fire `wp_login_failed` for empty fields.
6. **Viewers who log in via `wp-login.php` land on the admin profile page.** There
   is no `login_redirect` filter sending them to the accounts page. Using the
   plugin's own login form avoids this.
7. **`handle_save_item()` reads `$data['kind']` without `isset()`.** It only
   matters for a hand-crafted POST: PHP shows a warning and the redirect goes to
   the Bills screen.
8. **Light colours only.** The styling uses fixed light colours, so a dark theme
   may make the front-end cards look out of place.
9. **Uninstalling deletes all data permanently** (tables, settings, role). There
   is no export or backup yet.

### Data questions for the owner

10. **The client charge days are guesses.** The example import sets every monthly
    client to the 1st.
11. **The spreadsheet may count Paul & Helen twice.** It listed them at £12/month
    *and* as a £144 yearly payment, and its £128/month of Stripe deposits doesn't
    match the listed client amounts (£123/month). Not confirmed yet.
12. **The figures are tight.** With the imported data the profit is only about £17
    a year, and the balance dips to about −£58 in early November because of the
    £100 October adjustment. That's not a bug, but it's the main thing the owner
    was trying to see.

## What's left to do

Roughly in priority order:

1. **Fix the rollover problem** (known bug 2) before January 2027. Options:
   - a "Start from today" button in Settings that asks for the current bank
     balance
   - or always forecast 12 months from today, using the last known balance plus
     the one-off entries
2. **Test properly on a staging WordPress:**
   - add, edit and delete for clients, bills and one-offs
   - settings saving
   - upgrading from 1.0.x (the `DB_VERSION` 1 → 2 role creation)
   - viewer login and logout
   - uninstall
3. **Use business days for payouts** (skip weekends, optionally UK bank holidays).
4. **Small login fixes:** handle empty login fields on the front-end form (bug 5),
   and add a `login_redirect` for viewers (bug 6).
5. **Record what actually happened:** tick off a forecast item as paid or received
   with the real amount and date, so the plugin can show forecast versus actual and
   flag differences.
6. **Optional Stripe API integration** to pull real payouts and fees automatically.
   This needs a restricted read-only Stripe key stored safely (not in code).
7. **CSV export** of the statement and month table, and an export before uninstall
   (bug 9).
8. **Dark-mode friendly styling** for the front-end page (bug 8).
9. **Open a pull request** from `claude/focused-cannon-7an5gx` into the default
   branch once the owner is happy, so the code is on the main branch.
