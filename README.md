# Kbroo Bills

A small WordPress plugin for keeping the Kbroo accounts in balance. It replaces the
yearly bills tracking spreadsheet.

You enter your **clients** (who pay through Stripe), your **bills**, and any
**one-off** money in or out. The plugin then works out:

- yearly income after Stripe fees, yearly bills (monthly and yearly), and profit or loss
- how much to put aside each month so yearly bills (domains, Elementor…) never catch you short
- a day-by-day forecast of the bank balance, with Stripe payouts arriving a few days
  after each client is charged, less Stripe's fee
- a month-by-month table, the lowest balance in the year, and a warning if the account
  would go overdrawn

## Install

1. Zip the `kbroo-bills` folder (or download `kbroo-bills.zip` if one was provided).
2. In WordPress go to **Plugins → Add New → Upload Plugin**, choose the zip and activate it.
3. Open **Kbroo Bills** in the admin menu. On a fresh install you can click
   **Load my spreadsheet figures** to start from the existing spreadsheet.

To build the zip from this repository:

```bash
zip -r kbroo-bills.zip kbroo-bills
```

## Updates

From version 1.3.0 the plugin updates itself from this repository's GitHub Releases.
When a new version is released, **Plugins** shows "There is a new version of Kbroo Bills
available" with an **update now** link.
- **How often it checks:** WordPress checks about twice a day. Click **Check for
  updates** under the plugin's name to check straight away.
- **Automatic updates:** you can also click **Enable auto-updates** to have WordPress
  install new versions by itself.

### Releasing a new version

1. Bump the version in both places in `kbroo-bills/kbroo-bills.php` (the `Version:`
   header and `KBROO_BILLS_VERSION`), commit and push.
2. Publish a release on GitHub:
   1. Go to **Releases → Draft a new release**.
   2. Under **Choose a tag**, type the version with a `v` in front (for example
      `v1.3.1`) and pick **Create new tag on publish**.
   3. Set **Target** to the branch with the new version.
   4. Click **Publish release**.

   Alternatively, tag the commit from the command line instead of using the website:

```bash
git tag v1.3.1
```

```bash
git push origin v1.3.1
```

Either way, the **Release** workflow (`.github/workflows/release.yml`) then:
- checks that the tag matches the plugin version
- runs the tests
- builds `kbroo-bills.zip` and attaches it to the release, usually within a minute or two

Sites see the update once the zip is attached.

## Using it

| Screen | What it's for |
| --- | --- |
| Dashboard | Totals, advice, month-by-month table, next 30 days and the full statement |
| Clients | Who pays you, how much (before Stripe fees), monthly or yearly, and on which day |
| Bills | What you pay, monthly or yearly, and on which day |
| Domains | Domain names: which client they belong to, renewal date, what you pay and what you charge. Can import the list from 20i |
| One-off entries | Transfers, refunds, one-off purchases or corrections to match the bank |
| Settings | Start date and bank balance, Stripe fee (default 1.5% + 20p), payout delay in days |

When the forecast drifts away from what your bank shows, go to **Settings**,
set the start date to today and the start balance to your real balance.

## Domains

Each domain has a renewal date, how often it renews (every 1–10 years), what you
pay for it, and optionally a client and what you charge them.

- **Your cost:** goes out on the renewal date, repeating every 1, 2 or more years.
- **The client's charge:** treated as charged on the renewal date. It reaches the bank
  after the Stripe payout delay, minus Stripe's fee.
- **Your own domains:** leave the client as "None". They only cost money.
- **Lapsed domains:** untick **Renewing** for a domain you're letting lapse.
- **Yearly totals:** domains that renew every few years are spread evenly over those
  years.

**Price list:** the Domains screen has a price list with one row per extension
(`.co.uk`, `.com`, `.uk`…): what 20i charges you, and what you charge.
- Leave "I charge" empty to use the markup (25% by default).
- New and imported domains use the price list for their extension, so changing a
  price updates every domain with that extension, its client charges and the
  forecast.
- To give one domain its own prices, edit it and untick **Use the price list**.
- Any extension your domains use that has no price yet is listed with "Needs a price".
- The list starts with 20i's public prices for `.co.uk`, `.com` and `.me` (December
  2026). Replace them with your reseller prices from My20i.

**Import from 20i:** in My20i go to **Manage Domains**, click **Download as .csv** at the
bottom of the list, and upload the file on the Domains screen.
- New domains are added with no prices, ready for you to fill in.
- Domains already in the list only get their renewal date updated.
- Domains with auto-renew off are imported as not renewing.

If you previously added domains as Bills (for example "Kbroo domain"), delete those
bills once the domains are set up, or they'll be counted twice.

## Viewing it on the website

Put the shortcode `[kbroo_bills]` on a page. Visitors who aren't logged in see a
login form, and once logged in they see the dashboard (view only).

Who can see it:

- **Administrators** can always see it, and are the only ones who can change anything.
- **Kbroo Bills Viewer** is a role added by the plugin. Create a user with
  **Users → Add New** and pick this role. They can log in and view the page, but can't
  get into the Kbroo Bills admin screens or edit anything, and don't see the admin bar.

There's also a separate `[kbroo_bills_login]` shortcode if you want a login box
somewhere else, for example in a sidebar or on another page. When logged in it shows
"Logged in as …" with a log out link. Add `redirect` to send people to the accounts page
after logging in:

```
[kbroo_bills_login redirect="https://example.com/accounts/"]
```

## Tests

The calculations live in `kbroo-bills/includes/class-kbroo-bills-calculator.php` and
don't need WordPress. Run the checks with:

```bash
php tests/calculator-test.php
```
